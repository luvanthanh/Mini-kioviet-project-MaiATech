<?php
if (!defined('ABSPATH')) exit;

/** Public storefront uses server prices and a signed, browser-specific shopping cart. */
class MKV_Storefront {
    const COOKIE = 'mkv_shop';
    private static $session;

    public static function register() {
        add_action('init', [self::class, 'session'], 20);
        add_action('admin_init', [self::class, 'install']);
        add_action('admin_post_mkv_shop', [self::class, 'handle']);
        add_action('admin_post_nopriv_mkv_shop', [self::class, 'handle']);
        add_action('pre_get_posts', [self::class, 'catalog_query']);
        add_action('send_headers', function () {
            if (get_stylesheet() === 'vanthanh-minikiotviet') nocache_headers();
        });
    }

    public static function install() {
        if (get_option('mkv_web_schema') === '1') return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = MKV_Database::table('mkv_web_orders');
        $collate = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            warehouse_id bigint(20) unsigned NOT NULL,
            checkout_key varchar(64) NOT NULL,
            customer_name varchar(190) NOT NULL,
            phone varchar(30) NOT NULL,
            email varchar(190) NOT NULL DEFAULT '',
            address text NOT NULL,
            note text NULL,
            payment_method varchar(20) NOT NULL DEFAULT 'cod',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY checkout_key (checkout_key),
            KEY order_id (order_id)
        ) $collate;");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
            update_option('mkv_web_schema', '1');
            flush_rewrite_rules(false);
        }
    }

    public static function pack($data) {
        $payload = rtrim(strtr(base64_encode(wp_json_encode($data)), '+/', '-_'), '=');
        return $payload . '.' . hash_hmac('sha256', 'shop:' . $payload, wp_salt('auth'));
    }

    public static function unpack($cookie) {
        if (!is_string($cookie) || strlen($cookie) > 4096) return null;
        $parts = explode('.', $cookie);
        if (count($parts) !== 2 || !hash_equals(hash_hmac('sha256', 'shop:' . $parts[0], wp_salt('auth')), $parts[1])) return null;
        $data = json_decode(base64_decode(strtr($parts[0], '-_', '+/'), true), true);
        return is_array($data) ? $data : null;
    }

    public static function session() {
        if (self::$session !== null) return self::$session;
        $data = self::unpack(wp_unslash($_COOKIE[self::COOKIE] ?? ''));
        $fresh = !$data || !is_string($data['id'] ?? null) || !preg_match('/^[a-f0-9]{32}$/', $data['id']) || !is_array($data['cart'] ?? null) || ($data['expires'] ?? 0) < time();
        if ($fresh) {
            $data = ['id' => bin2hex(random_bytes(16)), 'cart' => [], 'expires' => time() + 7 * DAY_IN_SECONDS];
        }
        $original_cart = $data['cart'];
        foreach ($data['cart'] as $id => $quantity) {
            if (!MKV_Order_Service::positive_int($id) || !MKV_Order_Service::positive_int($quantity) || $quantity > 999 || get_post_type($id) !== 'mkv_product' || get_post_status($id) !== 'publish') unset($data['cart'][$id]);
        }
        self::$session = $data;
        if (!is_admin() && !wp_doing_ajax() && !wp_is_json_request() && !defined('WP_CLI') && PHP_SAPI !== 'cli' && ($fresh || $original_cart !== $data['cart'])) self::write($data['cart']);
        return self::$session;
    }

    private static function write($cart) {
        $data = self::session();
        $data['cart'] = $cart;
        $data['expires'] = time() + 7 * DAY_IN_SECONDS;
        self::$session = $data;
        $cookie = self::pack($data);
        setcookie(self::COOKIE, $cookie, ['expires' => $data['expires'], 'path' => wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
        $_COOKIE[self::COOKIE] = $cookie;
    }

    public static function nonce_action() { return 'mkv_shop_' . self::session()['id']; }

    public static function url($page = 'shop') {
        if ($page === 'shop') return get_post_type_archive_link('mkv_product') ?: home_url('/?post_type=mkv_product');
        $pages = get_option('mkv_shop_pages', []);
        return !empty($pages[$page]) ? get_permalink($pages[$page]) : home_url('/');
    }

    public static function cart() { return self::session()['cart']; }
    public static function count() { return array_sum(array_map('intval', self::cart())); }

    public static function items($cart = null) {
        $items = [];
        foreach ($cart ?? self::cart() as $id => $qty) {
            $product = get_post((int) $id);
            if (!$product || $product->post_type !== 'mkv_product' || $product->post_status !== 'publish') continue;
            $price = get_post_meta($id, '_mkv_sale_price', true);
            if (!is_numeric($price) || !is_finite((float) $price) || round((float) $price, 2) <= 0) continue;
            $items[] = ['product' => $product, 'quantity' => (int) $qty, 'price' => round((float) $price, 2), 'stock' => MKV_Product_Repository::stock($id)];
        }
        return $items;
    }

    public static function totals($items = null) {
        $subtotal = 0;
        foreach ($items ?? self::items() as $item) $subtotal += $item['quantity'] * $item['price'];
        $rate = min(100, max(0, (float) get_option('mkv_store_vat', 0)));
        $tax = round($subtotal * $rate / 100, 2);
        return ['subtotal' => $subtotal, 'tax' => $tax, 'rate' => $rate, 'total' => round($subtotal + $tax, 2)];
    }

    public static function intent() {
        return self::pack(['session' => self::session()['id'], 'cart' => hash('sha256', wp_json_encode(self::cart())), 'token' => bin2hex(random_bytes(16)), 'expires' => time() + HOUR_IN_SECONDS]);
    }

    public static function web_order($id) {
        if (get_option('mkv_web_schema') !== '1') return null;
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . MKV_Database::table('mkv_web_orders') . ' WHERE order_id=%d', $id));
    }

    public static function receipt_token($id) { return hash_hmac('sha256', 'receipt:' . $id . ':' . self::session()['id'], wp_salt('auth')); }

    /** Atomic guest checkout. No anonymous caller receives an admin capability. */
    public static function checkout($input, $intent) {
        global $wpdb;
        $ticket = self::unpack($intent);
        if (!$ticket || ($ticket['session'] ?? '') !== self::session()['id'] || ($ticket['expires'] ?? 0) < time() || !is_string($ticket['token'] ?? null)) return new WP_Error('expired', 'Phiên đặt hàng đã hết hạn. Vui lòng tải lại trang.');
        $key = hash('sha256', self::session()['id'] . ':' . $ticket['token']);
        $web = MKV_Database::table('mkv_web_orders');
        $existing = $wpdb->get_var($wpdb->prepare("SELECT order_id FROM $web WHERE checkout_key=%s", $key));
        if ($existing) return (int) $existing;
        if (($ticket['cart'] ?? '') !== hash('sha256', wp_json_encode(self::cart()))) return new WP_Error('cart', 'Giỏ hàng đã thay đổi. Vui lòng kiểm tra lại.');
        $name = sanitize_text_field($input['name'] ?? '');
        $phone = sanitize_text_field($input['phone'] ?? '');
        $email = sanitize_text_field($input['email'] ?? '');
        $address = sanitize_textarea_field($input['address'] ?? '');
        $note = sanitize_textarea_field($input['note'] ?? '');
        if ($name === '' || strlen($name) > 190 || !preg_match('/^[0-9+().\s-]{8,30}$/', $phone) || strlen(preg_replace('/\D/', '', $phone)) < 8 || ($email !== '' && (!is_email($email) || strlen($email) > 190)) || strlen(trim($address)) < 8 || strlen($address) > 2000 || strlen($note) > 2000 || !empty($input['website'])) return new WP_Error('customer', 'Kiểm tra họ tên, số điện thoại, email và địa chỉ nhận hàng.');
        $cart = self::cart(); ksort($cart, SORT_NUMERIC);
        $items = self::items($cart);
        if (!$items || count($items) !== count($cart)) return new WP_Error('cart', 'Giỏ hàng có sản phẩm không còn bán. Vui lòng cập nhật lại.');
        $totals = self::totals($items);
        if (!is_finite($totals['total']) || $totals['total'] >= 1e16) return new WP_Error('total', 'Giá trị đơn hàng vượt giới hạn.');
        $warehouse = 0;
        $warehouses = $wpdb->get_col('SELECT id FROM ' . MKV_Database::table('mkv_warehouses') . ' ORDER BY id');
        foreach ($warehouses as $candidate) {
            $enough = true;
            foreach ($items as $item) {
                $available = (int) $wpdb->get_var($wpdb->prepare('SELECT quantity FROM ' . MKV_Database::table('mkv_inventory') . ' WHERE product_id=%d AND warehouse_id=%d', $item['product']->ID, $candidate));
                if ($item['quantity'] > $available) { $enough = false; break; }
            }
            if ($enough) { $warehouse = (int) $candidate; break; }
        }
        if (!$warehouse) return new WP_Error('stock', 'Chưa có kho đủ toàn bộ sản phẩm trong giỏ. Vui lòng giảm số lượng hoặc liên hệ cửa hàng.');
        if ($wpdb->query('START TRANSACTION') === false) return new WP_Error('database', 'Chưa thể tạo đơn. Vui lòng thử lại.');
        $previous = $wpdb->suppress_errors(true);
        $inserted = $wpdb->insert($web, ['warehouse_id' => $warehouse, 'checkout_key' => $key, 'customer_name' => $name, 'phone' => $phone, 'email' => $email, 'address' => $address, 'note' => $note, 'created_at' => current_time('mysql')]);
        $wpdb->suppress_errors($previous);
        if (!$inserted) {
            $wpdb->query('ROLLBACK');
            $existing = $wpdb->get_var($wpdb->prepare("SELECT order_id FROM $web WHERE checkout_key=%s", $key));
            return $existing ? (int) $existing : new WP_Error('database', 'Chưa thể tạo đơn. Vui lòng thử lại.');
        }
        $web_id = (int) $wpdb->insert_id;
        $ok = $wpdb->insert(MKV_Database::table('mkv_customers'), ['name' => $name, 'phone' => $phone, 'email' => $email, 'address' => $address, 'points' => 0, 'created_at' => current_time('mysql')]);
        $customer = (int) $wpdb->insert_id;
        if ($ok) $ok = $wpdb->insert(MKV_Database::table('mkv_orders'), ['customer_id' => $customer, 'status' => 'pending', 'total' => $totals['total'], 'created_at' => current_time('mysql')]);
        $order = (int) $wpdb->insert_id;
        foreach ($items as $item) {
            if (!$ok) break;
            $ok = $wpdb->insert(MKV_Database::table('mkv_order_items'), ['order_id' => $order, 'product_id' => $item['product']->ID, 'quantity' => $item['quantity'], 'unit_price' => $item['price']]);
        }
        if ($ok) $ok = $wpdb->update($web, ['order_id' => $order], ['id' => $web_id]);
        if (!$ok || $wpdb->query('COMMIT') === false) { $wpdb->query('ROLLBACK'); return new WP_Error('database', 'Chưa thể tạo đơn. Vui lòng thử lại.'); }
        return $order;
    }

    public static function handle() {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_shop_nonce'] ?? '')), self::nonce_action())) wp_die('Phiên thao tác hết hạn. Vui lòng quay lại và tải lại trang.', '', ['response' => 403, 'back_link' => true]);
        $action = sanitize_key($_POST['shop_action'] ?? '');
        $cart = self::cart();
        $error = '';
        if ($action === 'add') {
            $id = absint($_POST['product'] ?? 0);
            $quantity = $_POST['quantity'] ?? 1;
            if (!MKV_Order_Service::positive_int($quantity) || (int) $quantity > 999 || count($cart) >= 30 && !isset($cart[$id]) || get_post_type($id) !== 'mkv_product' || get_post_status($id) !== 'publish') $error = 'Sản phẩm hoặc số lượng không hợp lệ.';
            else {
                $new = ($cart[$id] ?? 0) + (int) $quantity;
                if ($new > min(999, MKV_Product_Repository::stock($id))) $error = 'Số lượng vượt quá tồn kho hiện có.';
                else { $cart[$id] = $new; self::write($cart); }
            }
        } elseif ($action === 'update') {
            $values = $_POST['quantities'] ?? [];
            if (!is_array($values)) $error = 'Số lượng không hợp lệ.';
            else foreach ($cart as $id => $old) {
                $qty = $values[$id] ?? $old;
                if (!is_scalar($qty)) { $error = 'Số lượng không hợp lệ.'; break; }
                if ((string) $qty === '0' || !empty($_POST['remove']) && (int) $_POST['remove'] === (int) $id) { unset($cart[$id]); continue; }
                if (!MKV_Order_Service::positive_int($qty) || (int) $qty > min(999, MKV_Product_Repository::stock($id))) { $error = 'Kiểm tra số lượng và tồn kho của từng sản phẩm.'; break; }
                $cart[$id] = (int) $qty;
            }
            if (!$error) self::write($cart);
        } elseif ($action === 'checkout') {
            $bucket = 'mkv_shop_rate_' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'local');
            $attempts = (int) get_transient($bucket);
            if ($attempts >= 15) $error = 'Bạn đã gửi nhiều yêu cầu. Vui lòng thử lại sau 10 phút.';
            else {
                set_transient($bucket, $attempts + 1, 10 * MINUTE_IN_SECONDS);
                $input = [];
                foreach (['name', 'phone', 'email', 'address', 'note', 'website'] as $field) $input[$field] = is_string($_POST[$field] ?? '') ? wp_unslash($_POST[$field] ?? '') : '';
                $result = self::checkout($input, is_string($_POST['checkout_intent'] ?? '') ? wp_unslash($_POST['checkout_intent']) : '');
                if (is_wp_error($result)) $error = $result->get_error_message();
                else {
                    self::write([]);
                    wp_safe_redirect(add_query_arg(['order' => $result, 'receipt' => self::receipt_token($result)], self::url('success')), 303); exit;
                }
            }
        } else $error = 'Thao tác không hợp lệ.';
        $destination = $action === 'checkout' ? self::url('checkout') : self::url('cart');
        wp_safe_redirect(add_query_arg($error ? ['shop_error' => $error] : ['cart_updated' => '1'], $destination), 303); exit;
    }

    public static function catalog_query($query) {
        if (is_admin() || !$query->is_main_query() || !($query->is_post_type_archive('mkv_product') || $query->is_tax('mkv_category') || $query->is_search() && $query->get('post_type') === 'mkv_product')) return;
        $query->set('posts_per_page', 12);
        if (!empty($_GET['mkv_cat']) && !$query->is_tax()) $query->set('tax_query', [['taxonomy' => 'mkv_category', 'field' => 'term_id', 'terms' => absint($_GET['mkv_cat'])]]);
        $sort = sanitize_key($_GET['shop_sort'] ?? 'latest');
        if (in_array($sort, ['price_asc', 'price_desc'], true)) { $query->set('meta_key', '_mkv_sale_price'); $query->set('orderby', 'meta_value_num'); $query->set('order', $sort === 'price_asc' ? 'ASC' : 'DESC'); }
        elseif ($sort === 'name') { $query->set('orderby', 'title'); $query->set('order', 'ASC'); }
    }
}
