<?php
if (!defined('ABSPATH')) exit;

function mkv_handle_post($scope) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
    mkv_require($scope);
    if (!mkv_action($scope)) wp_die('Phiên thao tác đã hết hạn. Tải lại trang và thử lại.', 'Không hợp lệ', ['response' => 403, 'back_link' => true]);
    ob_start();
    call_user_func('mkv_process_' . $scope);
    $notice = ob_get_clean();
    $token = strtolower(wp_generate_password(20, false));
    set_transient('mkv_notice_' . get_current_user_id() . '_' . $token, wp_kses_post($notice), 120);
    wp_safe_redirect(add_query_arg(['page' => 'mkv-' . $scope, 'mkv_notice' => $token], admin_url('admin.php')), 303);
    exit;
}

function mkv_flash_notice() {
    $token = sanitize_key($_GET['mkv_notice'] ?? '');
    if (!$token) return;
    $key = 'mkv_notice_' . get_current_user_id() . '_' . $token;
    $notice = get_transient($key);
    delete_transient($key);
    if ($notice) echo wp_kses_post($notice);
}

function mkv_money($value) {
    $currency = get_option('mkv_store_currency', 'VND') ?: 'VND';
    return number_format_i18n((float) $value, in_array($currency, ['VND', 'JPY'], true) ? 0 : 2) . ' ' . $currency;
}

function mkv_page_orders() {
    mkv_require('orders');
    global $wpdb;
    $orders = MKV_Database::table('mkv_orders');
    $items = MKV_Database::table('mkv_order_items');
    $customers = MKV_Database::table('mkv_customers');
    echo '<div class="wrap mkv-admin"><h1>Đơn hàng</h1>';
    mkv_flash_notice();
    $warehouses = $wpdb->get_results('SELECT id,name FROM ' . MKV_Database::table('mkv_warehouses') . ' ORDER BY id');
    $products = get_posts(['post_type' => 'mkv_product', 'post_status' => 'publish', 'numberposts' => -1]);
    echo '<section class="mkv-panel"><h2>Tạo đơn hàng</h2>';
    mkv_form_start('orders', 'create');
    echo '<div class="mkv-inline"><label>Khách hàng <select name="customer"><option value="0">Khách lẻ</option>';
    foreach ($wpdb->get_results("SELECT id,name FROM $customers ORDER BY name") as $customer) echo '<option value="' . esc_attr($customer->id) . '">' . esc_html($customer->name) . '</option>';
    echo '</select></label><label>Kho kiểm tra tồn <select name="warehouse" required><option value="">Chọn kho</option>';
    foreach ($warehouses as $warehouse) echo '<option value="' . esc_attr($warehouse->id) . '">' . esc_html($warehouse->name) . '</option>';
    echo '</select></label></div><div id="mkv-order-lines"><div class="mkv-order-line"><label>Sản phẩm <select name="products[]" required><option value="">Chọn sản phẩm</option>';
    foreach ($products as $product) echo '<option value="' . esc_attr($product->ID) . '">' . esc_html($product->post_title . ' — ' . mkv_money(get_post_meta($product->ID, '_mkv_sale_price', true))) . '</option>';
    echo '</select></label><label>Số lượng <input name="quantities[]" type="number" min="1" max="2147483647" step="1" value="1" required></label><button type="button" class="button mkv-remove-line">Bỏ dòng</button></div></div><p><button type="button" id="mkv-add-line" class="button">Thêm sản phẩm</button></p><p>VAT áp dụng cho đơn mới: ' . esc_html(get_option('mkv_store_vat', 0) ?: 0) . '%. Tồn kho được kiểm tra lại và trừ khi chuyển sang Paid.</p>';
    submit_button('Tạo đơn nháp');
    echo '</form></section>';
    $page = max(1, absint($_GET['paged'] ?? 1));
    $rows = $wpdb->get_results($wpdb->prepare("SELECT o.*,c.name AS customer FROM $orders o LEFT JOIN $customers c ON c.id=o.customer_id ORDER BY o.id DESC LIMIT 20 OFFSET %d", ($page - 1) * 20));
    $labels = ['draft' => 'Draft — Nháp', 'pending' => 'Pending — Chờ thanh toán', 'paid' => 'Paid — Đã thanh toán', 'shipping' => 'Shipping — Đang giao', 'completed' => 'Completed — Hoàn thành', 'cancelled' => 'Cancelled — Đã hủy'];
    echo '<section class="mkv-panel"><h2>Danh sách đơn hàng</h2><div class="mkv-table-wrap"><table class="widefat striped"><thead><tr><th>Đơn / Khách</th><th>Sản phẩm</th><th>Trạng thái</th><th>Tổng tiền</th><th>Ngày tạo</th><th>Cập nhật</th></tr></thead><tbody>';
    if (!$rows) echo '<tr><td colspan="6">Chưa có đơn hàng.</td></tr>';
    foreach ($rows as $row) {
        $web = MKV_Storefront::web_order($row->id);
        echo '<tr><td>#' . esc_html($row->id) . '<br>' . esc_html($row->customer ?: 'Khách lẻ');
        if ($web) echo '<br><strong>Website · COD</strong><br>' . esc_html($web->phone) . '<br>' . nl2br(esc_html($web->address)) . ($web->note ? '<br>Ghi chú: ' . esc_html($web->note) : '');
        echo '</td><td>';
        $lines = $wpdb->get_results($wpdb->prepare("SELECT i.*,p.post_title FROM $items i LEFT JOIN {$wpdb->posts} p ON p.ID=i.product_id WHERE i.order_id=%d", $row->id));
        $subtotal = 0;
        foreach ($lines as $line) {
            $subtotal += $line->unit_price * $line->quantity;
            echo esc_html(($line->post_title ?: 'Sản phẩm #' . $line->product_id) . ' × ' . $line->quantity . ' — ' . mkv_money($line->unit_price)) . '<br>';
        }
        echo '</td><td>' . esc_html($labels[$row->status] ?? $row->status) . '</td><td>' . esc_html(mkv_money($row->total));
        if ($row->total > $subtotal) echo '<br><small>VAT: ' . esc_html(mkv_money($row->total - $subtotal)) . '</small>';
        echo '</td><td>' . esc_html($row->created_at) . '</td><td>';
        $next = MKV_Order_Service::transitions($web && $web->payment_method === 'cod')[$row->status] ?? [];
        if ($next) {
            mkv_form_start('orders', 'status');
            echo '<input type="hidden" name="id" value="' . esc_attr($row->id) . '"><label>Trạng thái <select name="status">';
            foreach ($next as $status) echo '<option value="' . esc_attr($status) . '">' . esc_html($labels[$status]) . '</option>';
            echo '</select></label>';
            if ($row->status === 'pending') {
                echo '<label>Kho xuất hàng <select name="warehouse"><option value="">Chọn kho</option>';
                foreach ($warehouses as $warehouse) echo '<option value="' . esc_attr($warehouse->id) . '" ' . selected($web ? $web->warehouse_id : 0, $warehouse->id, false) . '>' . esc_html($warehouse->name) . '</option>';
                echo '</select></label>';
            }
            echo '<button class="button button-primary">Lưu</button></form>';
        } else echo 'Đã kết thúc';
        echo '</td></tr>';
    }
    echo '</tbody></table></div><p>' . paginate_links(['base' => add_query_arg('paged', '%#%'), 'current' => $page, 'total' => max(1, ceil((int) $wpdb->get_var("SELECT COUNT(*) FROM $orders") / 20))]) . '</p></section></div>';
}

function mkv_page_reports() {
    mkv_require('reports');
    global $wpdb;
    $orders = MKV_Database::table('mkv_orders');
    $period = sanitize_key($_GET['period'] ?? 'month');
    if (!in_array($period, ['day', 'week', 'month', 'year'], true)) $period = 'month';
    $date = sanitize_text_field(wp_unslash($_GET['date'] ?? current_time('Y-m-d')));
    $selected = DateTimeImmutable::createFromFormat('!Y-m-d', $date, wp_timezone());
    if (!$selected || $selected->format('Y-m-d') !== $date) { $selected = current_datetime()->setTime(0, 0); $date = $selected->format('Y-m-d'); }
    $start = $selected;
    if ($period === 'week') $start = $selected->modify('-' . ((int) $selected->format('N') - 1) . ' days');
    if ($period === 'month') $start = $selected->modify('first day of this month');
    if ($period === 'year') $start = $selected->setDate((int) $selected->format('Y'), 1, 1);
    $end = $start->modify(['day' => '+1 day', 'week' => '+1 week', 'month' => '+1 month', 'year' => '+1 year'][$period]);
    $from = $start->format('Y-m-d H:i:s'); $to = $end->format('Y-m-d H:i:s');
    $stats = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS orders,COALESCE(SUM(total),0) AS revenue FROM $orders WHERE status IN ('paid','shipping','completed') AND paid_at IS NOT NULL AND paid_at >= %s AND paid_at < %s", $from, $to));
    $customers = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . MKV_Database::table('mkv_customers') . ' WHERE created_at >= %s AND created_at < %s', $from, $to));
    $daily = $wpdb->get_results($wpdb->prepare("SELECT DATE(paid_at) AS day,SUM(total) AS revenue FROM $orders WHERE status IN ('paid','shipping','completed') AND paid_at IS NOT NULL AND paid_at >= %s AND paid_at < %s GROUP BY DATE(paid_at)", $from, $to), OBJECT_K);
    $points = [];
    for ($cursor = $start; $cursor < $end; $cursor = $cursor->modify('+1 day')) {
        $day = $cursor->format('Y-m-d');
        $points[] = ['label' => $day, 'revenue' => (float) ($daily[$day]->revenue ?? 0)];
    }
    echo '<div class="wrap mkv-admin"><h1>Báo cáo</h1><section class="mkv-panel"><form method="get" class="mkv-inline"><input type="hidden" name="page" value="mkv-reports"><label>Kỳ báo cáo <select name="period">';
    foreach (['day' => 'Ngày', 'week' => 'Tuần', 'month' => 'Tháng', 'year' => 'Năm'] as $key => $label) echo '<option value="' . esc_attr($key) . '" ' . selected($period, $key, false) . '>' . esc_html($label) . '</option>';
    echo '</select></label><label>Ngày trong kỳ <input type="date" name="date" required value="' . esc_attr($date) . '"></label><button class="button button-primary">Xem báo cáo</button></form><p>' . esc_html($start->format('d/m/Y') . ' – ' . $end->modify('-1 day')->format('d/m/Y')) . '</p><div class="mkv-summary"><p>Doanh thu<br><strong>' . esc_html(mkv_money($stats->revenue ?? 0)) . '</strong></p><p>Đơn đã thanh toán<br><strong>' . esc_html($stats->orders ?? 0) . '</strong></p><p>Khách hàng mới<br><strong>' . esc_html($customers) . '</strong></p></div></section><section class="mkv-panel"><h2>Doanh thu theo ngày</h2><div class="mkv-chart"><canvas id="mkv-report-chart"></canvas></div><p id="mkv-report-error" role="alert"></p></section>';
    wp_add_inline_script('mkv-reports', 'window.mkvReport=' . wp_json_encode(['points' => $points, 'currency' => get_option('mkv_store_currency', 'VND') ?: 'VND']) . ';', 'before');
    $top = $wpdb->get_results($wpdb->prepare('SELECT p.post_title,SUM(i.quantity) AS qty FROM ' . MKV_Database::table('mkv_order_items') . " i JOIN $orders o ON o.id=i.order_id LEFT JOIN {$wpdb->posts} p ON p.ID=i.product_id WHERE o.status IN ('paid','shipping','completed') AND o.paid_at IS NOT NULL AND o.paid_at >= %s AND o.paid_at < %s GROUP BY i.product_id,p.post_title ORDER BY qty DESC LIMIT 10", $from, $to));
    echo '<section class="mkv-panel"><h2>Sản phẩm bán chạy</h2><table class="widefat striped"><thead><tr><th>Sản phẩm</th><th>Số lượng bán</th></tr></thead><tbody>';
    if (!$top) echo '<tr><td colspan="2">Chưa có dữ liệu.</td></tr>';
    foreach ($top as $row) echo '<tr><td>' . esc_html($row->post_title ?: 'Sản phẩm đã xóa') . '</td><td>' . esc_html($row->qty) . '</td></tr>';
    echo '</tbody></table></section></div>';
}

function mkv_page_settings() {
    mkv_require('settings');
    $currencies = ['VND', 'USD', 'EUR', 'JPY', 'GBP'];
    echo '<div class="wrap mkv-admin"><h1>Cài đặt cửa hàng</h1>';
    mkv_flash_notice();
    echo '<section class="mkv-panel">'; mkv_form_start('settings', 'save');
    foreach (['name' => 'Tên cửa hàng', 'vat' => 'VAT (%)', 'address' => 'Địa chỉ', 'email' => 'Email'] as $key => $label) {
        $type = $key === 'vat' ? 'number' : ($key === 'email' ? 'email' : 'text');
        echo '<p><label>' . esc_html($label) . '<br><input class="regular-text" type="' . esc_attr($type) . '" name="' . esc_attr($key) . '" value="' . esc_attr(get_option('mkv_store_' . $key, $key === 'vat' ? '0' : '')) . '" ' . ($key === 'name' ? 'required' : '') . ($key === 'vat' ? ' min="0" max="100" step="0.01" required' : '') . '></label></p>';
    }
    echo '<p><label>Tiền tệ<br><select name="currency">';
    foreach ($currencies as $currency) echo '<option ' . selected(get_option('mkv_store_currency', 'VND'), $currency, false) . '>' . esc_html($currency) . '</option>';
    echo '</select></label></p>';
    $logo = get_option('mkv_store_logo', '');
    echo '<p><label>Logo<br><input type="url" id="mkv-store-logo" class="regular-text" name="logo" value="' . esc_attr($logo) . '"></label> <button type="button" class="button" id="mkv-pick-logo">Chọn từ Media</button></p><img id="mkv-logo-preview" src="' . esc_url($logo) . '" alt="Logo cửa hàng" style="max-width:160px;height:auto;' . ($logo ? '' : 'display:none') . '">';
    submit_button('Lưu cài đặt'); echo '</form></section></div>';
}

function mkv_page_notifications() {
    mkv_require('view'); global $wpdb;
    echo '<div class="wrap mkv-admin"><h1>Thông báo</h1>';
    if (mkv_cap('orders')) {
        $since = current_datetime()->modify('-24 hours')->format('Y-m-d H:i:s');
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id,status,created_at FROM ' . MKV_Database::table('mkv_orders') . ' WHERE created_at >= %s ORDER BY id DESC LIMIT 20', $since));
        echo '<section class="mkv-panel"><h2>Đơn mới (24 giờ)</h2>';
        if (!$rows) echo '<p>Không có đơn mới.</p>';
        foreach ($rows as $row) echo '<p><a href="' . esc_url(admin_url('admin.php?page=mkv-orders')) . '">Đơn #' . esc_html($row->id) . '</a> — ' . esc_html($row->status . ' — ' . $row->created_at) . '</p>';
        echo '</section>';
    }
    $alerts = mkv_stock_alert_rows();
    foreach (['out' => 'Hết hàng', 'low' => 'Tồn dưới mức tối thiểu'] as $key => $label) {
        echo '<section class="mkv-panel"><h2>' . esc_html($label) . '</h2><table class="widefat striped"><thead><tr><th>Sản phẩm</th><th>Tồn kho</th><th>Ngưỡng tối thiểu</th></tr></thead><tbody>';
        if (!$alerts[$key]) echo '<tr><td colspan="3">Không có cảnh báo.</td></tr>';
        foreach ($alerts[$key] as $row) echo '<tr><td>' . esc_html($row['name']) . '</td><td>' . esc_html($row['quantity']) . '</td><td>' . esc_html($row['min_stock']) . '</td></tr>';
        echo '</tbody></table></section>';
    }
    echo '</div>';
}

function mkv_process_orders() {
    if (mkv_action('orders')) {
        $action = mkv_post('mkv_action');
        if ($action === 'create') {
            $result = MKV_Order_Service::create($_POST['customer'] ?? 0, $_POST['warehouse'] ?? 0, $_POST['products'] ?? [], $_POST['quantities'] ?? []);
            mkv_notice(is_wp_error($result) ? $result->get_error_message() : 'Đã tạo đơn nháp #' . $result . '.', is_wp_error($result) ? 'error' : 'success');
        } elseif ($action === 'status') {
            $result = MKV_Order_Service::change_status($_POST['id'] ?? 0, mkv_post('status'), $_POST['warehouse'] ?? 0);
            mkv_notice(is_wp_error($result) ? $result->get_error_message() : 'Đã cập nhật đơn hàng và tồn kho.', is_wp_error($result) ? 'error' : 'success');
        }
    }
}

function mkv_process_settings() {
    $currencies = ['VND', 'USD', 'EUR', 'JPY', 'GBP'];
    if (mkv_action('settings')) {
        $values = [];
        foreach (['name', 'logo', 'vat', 'currency', 'address', 'email'] as $key) $values[$key] = mkv_post($key);
        if ($values['name'] === '' || ($values['email'] !== '' && !is_email($values['email'])) || !is_numeric($values['vat']) || $values['vat'] < 0 || $values['vat'] > 100 || !in_array($values['currency'], $currencies, true) || ($values['logo'] !== '' && (!filter_var($values['logo'], FILTER_VALIDATE_URL) || !in_array(wp_parse_url($values['logo'], PHP_URL_SCHEME), ['http', 'https'], true)))) {
            mkv_notice('Tên cửa hàng bắt buộc; kiểm tra email, URL logo, tiền tệ và VAT từ 0 đến 100%.', 'error');
        } else {
            $values['logo'] = esc_url_raw($values['logo']);
            $values['email'] = sanitize_email($values['email']);
            foreach ($values as $key => $value) update_option('mkv_store_' . $key, $value);
            mkv_notice('Đã lưu cài đặt. VAT áp dụng cho đơn mới.');
        }
    }
}
