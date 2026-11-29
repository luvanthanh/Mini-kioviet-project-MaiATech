<?php
if (!defined('ABSPATH')) exit;
function mkv_cap($area='view') { return current_user_can('manage_options') || current_user_can('mkv_'.$area); }
function mkv_require($area='view') { if(!mkv_cap($area)) wp_die('Không có quyền truy cập.'); }
add_action('admin_menu',function(){
  $menus=['customers'=>['Khách hàng','mkv_customers'],'inventory'=>['Quản lý kho','mkv_inventory'],'orders'=>['Đơn hàng','mkv_orders'],'reports'=>['Báo cáo','mkv_reports'],'settings'=>['Cài đặt cửa hàng','mkv_settings'],'notifications'=>['Thông báo','mkv_view']];
  foreach ($menus as $slug => $row) {
    $hook = add_submenu_page('mkv-dashboard', $row[0], $row[0], current_user_can('manage_options') ? 'manage_options' : $row[1], 'mkv-' . $slug, 'mkv_page_' . $slug);
    if ($hook && in_array($slug, ['customers', 'inventory', 'orders', 'settings'], true)) {
      add_action('load-' . $hook, function () use ($slug) { mkv_handle_post($slug); });
    }
  }
},20);

function mkv_notice($message,$type='success') { echo '<div class="notice notice-'.esc_attr($type).'"><p>'.esc_html($message).'</p></div>'; }
function mkv_post($key) {return sanitize_text_field(wp_unslash($_POST[$key]??''));}
function mkv_action($scope) {return ($_SERVER['REQUEST_METHOD'] ?? '')==='POST' && isset($_POST['mkv_action']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_mkv_nonce']??'')),'mkv_'.$scope);}
function mkv_form_start($scope,$action) {echo '<form method="post">';wp_nonce_field('mkv_'.$scope,'_mkv_nonce');echo '<input type="hidden" name="mkv_action" value="'.esc_attr($action).'">';}

function mkv_page_customers() {
    mkv_require('customers');

    global $wpdb;

    $t = $wpdb->prefix . 'mkv_customers';
    $orders = $wpdb->prefix . 'mkv_orders';

    echo '<div class="wrap mkv-customers">';

    // Tiêu đề trang
    echo '<div class="mkv-page-header">
        <div>
            <h1>Quản lý khách hàng</h1>
            <p>Quản lý thông tin và điểm tích lũy khách hàng</p>
        </div>
        <span class="dashicons dashicons-groups"></span>
    </div>';

    // Xử lý thêm, sửa, xóa khách hàng
    mkv_flash_notice();
    // Lấy thông tin khách hàng cần sửa
    $edit = absint($_GET['edit'] ?? 0);

    $c = $edit
        ? $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $t WHERE id=%d",
                $edit
            ),
            ARRAY_A
        )
        : [];

    // Card thêm hoặc sửa khách hàng
    echo '<section class="mkv-card">';

    echo '<div class="mkv-card-header">
        <span class="dashicons dashicons-admin-users"></span>
        <h2>' . ($edit ? 'Sửa' : 'Thêm') . ' khách hàng</h2>
    </div>';

    mkv_form_start('customers', 'save');

    echo '<input type="hidden" name="id" value="' .
        esc_attr($edit) . '">';

    echo '<div class="mkv-form-grid">';

    $fields = [
        'name' => [
            'label' => 'Họ và tên',
            'type' => 'text',
            'placeholder' => 'Nhập họ tên khách hàng'
        ],
        'phone' => [
            'label' => 'Số điện thoại',
            'type' => 'tel',
            'placeholder' => 'Nhập số điện thoại'
        ],
        'email' => [
            'label' => 'Email',
            'type' => 'email',
            'placeholder' => 'Nhập địa chỉ email'
        ],
        'points' => [
            'label' => 'Điểm tích lũy',
            'type' => 'number',
            'placeholder' => '0'
        ],
        'address' => [
            'label' => 'Địa chỉ',
            'type' => 'textarea',
            'placeholder' => 'Nhập địa chỉ khách hàng'
        ]
    ];

    foreach ($fields as $key => $field) {
        $value = $c[$key] ?? ($key === 'points' ? 0 : '');

        echo '<div class="mkv-field ' .
            ($key === 'address' ? 'mkv-field-full' : '') . '">';

        echo '<label for="mkv-' . esc_attr($key) . '">' .
            esc_html($field['label']);

        if ($key === 'name') {
            echo ' <span class="mkv-required">*</span>';
        }

        echo '</label>';

        if ($field['type'] === 'textarea') {
            echo '<textarea
                id="mkv-' . esc_attr($key) . '"
                name="' . esc_attr($key) . '"
                placeholder="' . esc_attr($field['placeholder']) . '"
                rows="3">' . esc_textarea($value) . '</textarea>';
        } else {
            echo '<input
                id="mkv-' . esc_attr($key) . '"
                type="' . esc_attr($field['type']) . '"
                name="' . esc_attr($key) . '"
                value="' . esc_attr($value) . '"
                placeholder="' . esc_attr($field['placeholder']) . '"
                ' . ($key === 'name' ? 'required' : '') . '
                ' . ($key === 'points' ? 'min="0" step="1"' : '') . '>';
        }

        echo '</div>';
    }

    echo '</div>';

    // Nút lưu và hủy
    echo '<div class="mkv-form-actions">';

    if ($edit) {
        echo '<a class="mkv-btn mkv-btn-secondary" href="' .
            esc_url(admin_url('admin.php?page=mkv-customers')) .
            '">Hủy chỉnh sửa</a>';
    }

    echo '<button type="submit" class="mkv-btn mkv-btn-primary">
        <span class="dashicons dashicons-saved"></span>
        Lưu khách hàng
    </button>';

    echo '</div></form></section>';

    // Lịch sử mua hàng
    if ($edit) {
        $history = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id,status,total,created_at
                 FROM $orders
                 WHERE customer_id=%d
                 ORDER BY id DESC LIMIT 20",
                $edit
            )
        );

        echo '<section class="mkv-card">';

        echo '<div class="mkv-card-header">
            <span class="dashicons dashicons-cart"></span>
            <h2>Lịch sử mua hàng</h2>
        </div>';

        if (!$history) {
            echo '<div class="mkv-empty">
                <span class="dashicons dashicons-cart"></span>
                <strong>Chưa có đơn hàng</strong>
            </div>';
        } else {
            echo '<div class="mkv-table-wrap">
                <table class="mkv-table">
                <thead>
                    <tr>
                        <th>Đơn hàng</th>
                        <th>Trạng thái</th>
                        <th>Tổng tiền</th>
                        <th>Ngày</th>
                    </tr>
                </thead>
                <tbody>';

            foreach ($history as $order) {
                echo '<tr>
                    <td>#' . esc_html($order->id) . '</td>
                    <td>' . esc_html($order->status) . '</td>
                    <td>' . esc_html(
                        mkv_money($order->total)
                    ) . '</td>
                    <td>' . esc_html($order->created_at) . '</td>
                </tr>';
            }

            echo '</tbody></table></div>';
        }

        echo '</section>';
    }

    // Xử lý tìm kiếm và lọc
    $search = sanitize_text_field(
        wp_unslash($_GET['s'] ?? '')
    );

    $filter = sanitize_key(
        wp_unslash($_GET['filter'] ?? '')
    );

    if (!in_array($filter, ['bought', 'new'], true)) {
        $filter = '';
    }

    $where = [];
    $args = [];

    if ($search !== '') {
        $like = '%' . $wpdb->esc_like($search) . '%';
        $where[] = '(name LIKE %s OR phone LIKE %s OR email LIKE %s)';
        array_push($args, $like, $like, $like);
    }

    if ($filter === 'bought') {
        $where[] = "EXISTS (
            SELECT 1 FROM $orders o
            WHERE o.customer_id=$t.id
            AND o.status IN ('paid','shipping','completed') AND o.paid_at IS NOT NULL
        )";
    }

    if ($filter === 'new') {
        $where[] = "NOT EXISTS (
            SELECT 1 FROM $orders o
            WHERE o.customer_id=$t.id
            AND o.status IN ('paid','shipping','completed') AND o.paid_at IS NOT NULL
        )";
    }

    $sql_where = $where
        ? ' WHERE ' . implode(' AND ', $where)
        : '';

    $page = max(1, absint($_GET['paged'] ?? 1));
    $offset = ($page - 1) * 20;

    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM $t $sql_where
             ORDER BY id DESC LIMIT 20 OFFSET %d",
            ...array_merge($args, [$offset])
        ),
        ARRAY_A
    );

    $total = (int) (
        $args
        ? $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM $t $sql_where",
                ...$args
            )
        )
        : $wpdb->get_var(
            "SELECT COUNT(*) FROM $t $sql_where"
        )
    );

    // Card danh sách khách hàng
    echo '<section class="mkv-card">';

    echo '<div class="mkv-card-header">
        <span class="dashicons dashicons-groups"></span>
        <h2>Danh sách khách hàng</h2>
        <span class="mkv-count">' .
            esc_html($total) . ' khách hàng
        </span>
    </div>';

    // Thanh tìm kiếm
    echo '<form method="get" class="mkv-toolbar">

        <input type="hidden" name="page" value="mkv-customers">

        <div class="mkv-search">
            <span class="dashicons dashicons-search"></span>
            <input type="search"
                name="s"
                value="' . esc_attr($search) . '"
                placeholder="Tìm tên, email, số điện thoại..."
                aria-label="Tìm khách hàng">
        </div>

        <select name="filter" aria-label="Lọc khách hàng">
            <option value="">Tất cả khách hàng</option>
            <option value="bought" ' .
                selected($filter, 'bought', false) . '>
                Đã mua hàng
            </option>
            <option value="new" ' .
                selected($filter, 'new', false) . '>
                Chưa mua hàng
            </option>
        </select>

        <button type="submit" class="mkv-btn mkv-btn-primary">
            <span class="dashicons dashicons-filter"></span>
            Lọc
        </button>

        <a class="mkv-btn mkv-btn-secondary" href="' .
            esc_url(admin_url('admin.php?page=mkv-customers')) .
            '">Đặt lại</a>

    </form>';

    // Bảng khách hàng
    echo '<div class="mkv-table-wrap">
        <table class="mkv-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Họ và tên</th>
                <th>Email</th>
                <th>Số điện thoại</th>
                <th>Điểm tích lũy</th>
                <th>Thao tác</th>
            </tr>
        </thead>
        <tbody>';

    if (!$rows) {
        echo '<tr>
            <td colspan="6">
                <div class="mkv-empty">
                    <span class="dashicons dashicons-groups"></span>
                    <strong>Không có khách hàng</strong>
                    <p>Thêm khách hàng mới hoặc thay đổi bộ lọc.</p>
                </div>
            </td>
        </tr>';
    }

    foreach ($rows as $r) {
        echo '<tr>
            <td>#' . esc_html($r['id']) . '</td>

            <td class="mkv-customer-name">' .
                esc_html($r['name']) . '
            </td>

            <td>' . esc_html($r['email'] ?: '—') . '</td>
            <td>' . esc_html($r['phone'] ?: '—') . '</td>

            <td>
                <span class="mkv-points">' .
                    esc_html($r['points']) . ' điểm
                </span>
            </td>

            <td>
                <div class="mkv-row-actions">

                    <a class="mkv-action-edit" href="' .
                        esc_url(admin_url(
                            'admin.php?page=mkv-customers&edit=' .
                            $r['id']
                        )) . '">
                        <span class="dashicons dashicons-edit"></span>
                        Sửa
                    </a>';

        mkv_form_start('customers', 'delete');

        echo '<input type="hidden" name="id" value="' .
            esc_attr($r['id']) . '">

            <button type="submit"
                class="mkv-action-delete"
                onclick="return confirm(\'Xóa khách hàng?\')">
                <span class="dashicons dashicons-trash"></span>
                Xóa
            </button>

            </form></div></td></tr>';
    }

    echo '</tbody></table></div>';

    // Phân trang
    echo '<div class="mkv-pagination">';

    echo paginate_links([
        'base' => add_query_arg('paged', '%#%'),
        'current' => $page,
        'total' => max(1, ceil($total / 20)),
        'prev_text' => '« Trước',
        'next_text' => 'Sau »'
    ]);

    echo '</div>';

    echo '</section></div>';
}

function mkv_stock_change($product, $warehouse, $delta, $type, $reference = 0) {
    return MKV_Database::change_stock($product, $warehouse, $delta, $type, $reference);
}

function mkv_page_inventory() {
    mkv_require('inventory');

    global $wpdb;
    $wh = $wpdb->prefix . 'mkv_warehouses';
    $inv = $wpdb->prefix . 'mkv_inventory';

    echo '<div class="wrap mkv-inventory">
        <div class="mkv-page-header">
            <div>
                <h1>Quản lý kho</h1>
                <p>Quản lý nhập, xuất, chuyển kho và theo dõi tồn kho</p>
            </div>
            <span class="dashicons dashicons-archive"></span>
        </div>';

    // Xử lý nghiệp vụ
    mkv_flash_notice();
    $warehouses = $wpdb->get_results(
        "SELECT * FROM $wh ORDER BY id",
        ARRAY_A
    );

    $products = get_posts([
        'post_type' => 'mkv_product',
        'post_status' => 'publish',
        'numberposts' => -1
    ]);

    $rows = $wpdb->get_results(
        "SELECT i.*, w.name AS warehouse, p.post_title AS product
         FROM $inv i
         JOIN $wh w ON w.id = i.warehouse_id
         JOIN {$wpdb->posts} p ON p.ID = i.product_id
         ORDER BY w.name, p.post_title",
        ARRAY_A
    );

    $total_stock = array_sum(
        array_column($rows ?: [], 'quantity')
    );

    // Thống kê tổng quan
    echo '<div class="mkv-stats">

        <div class="mkv-stat">
            <span class="dashicons dashicons-admin-home"></span>
            <div>
                <p>Tổng số kho</p>
                <strong>' . count($warehouses ?: []) . '</strong>
            </div>
        </div>

        <div class="mkv-stat">
            <span class="dashicons dashicons-products"></span>
            <div>
                <p>Sản phẩm đang kinh doanh</p>
                <strong>' . count($products) . '</strong>
            </div>
        </div>

        <div class="mkv-stat">
            <span class="dashicons dashicons-archive"></span>
            <div>
                <p>Tổng số lượng tồn kho</p>
                <strong>' . esc_html(number_format($total_stock)) . '</strong>
            </div>
        </div>

    </div>';

    // Form thêm kho
    echo '<section class="mkv-card">
        <div class="mkv-card-header">
            <span class="dashicons dashicons-plus-alt"></span>
            <h2>Thêm kho mới</h2>
        </div>';

    mkv_form_start('inventory', 'warehouse');

    echo '<div class="mkv-warehouse-form">
        <div class="mkv-field">
            <label for="mkv-warehouse-name">Tên kho</label>
            <input id="mkv-warehouse-name"
                name="name"
                type="text"
                required
                placeholder="Nhập tên kho">
        </div>

        <button type="submit" class="mkv-btn">
            <span class="dashicons dashicons-plus-alt2"></span>
            Tạo kho
        </button>
    </div></form></section>';

    // Form nhập / xuất / chuyển kho
    echo '<section class="mkv-card">
        <div class="mkv-card-header">
            <span class="dashicons dashicons-randomize"></span>
            <h2>Nhập / Xuất / Chuyển kho</h2>
        </div>';

    mkv_form_start('inventory', 'movement');

    echo '<div class="mkv-form-grid">

        <div class="mkv-field">
            <label for="mkv-type">Loại giao dịch</label>
            <select name="type" id="mkv-type">
                <option value="in">Nhập kho</option>
                <option value="out">Xuất kho</option>
                <option value="transfer">Chuyển kho</option>
            </select>
        </div>

        <div class="mkv-field">
            <label for="mkv-product">Sản phẩm</label>
            <select name="product" id="mkv-product" required>
                <option value="">Chọn sản phẩm</option>';

    foreach ($products as $p) {
        echo '<option value="' . esc_attr($p->ID) . '">' .
            esc_html($p->post_title) . '</option>';
    }

    echo '</select></div>

        <div class="mkv-field">
            <label for="mkv-source">Kho nguồn / nhập</label>
            <select name="source" id="mkv-source" required>
                <option value="">Chọn kho</option>';

    foreach ($warehouses as $w) {
        echo '<option value="' . esc_attr($w['id']) . '">' .
            esc_html($w['name']) . '</option>';
    }

    echo '</select></div>

        <div class="mkv-field">
            <label for="mkv-target">Kho đích</label>
            <select name="target" id="mkv-target">
                <option value="0">Không áp dụng</option>';

    foreach ($warehouses as $w) {
        echo '<option value="' . esc_attr($w['id']) . '">' .
            esc_html($w['name']) . '</option>';
    }

    echo '</select></div>

        <div class="mkv-field">
            <label for="mkv-quantity">Số lượng</label>
            <input id="mkv-quantity"
                type="number"
                name="quantity"
                min="1"
                required
                placeholder="Nhập số lượng">
        </div>

    </div>

    <div class="mkv-form-actions">
        <button type="submit" class="mkv-btn">
            <span class="dashicons dashicons-saved"></span>
            Thực hiện giao dịch
        </button>
    </div>

    </form></section>';

    // Bảng tồn kho
    echo '<section class="mkv-card">
        <div class="mkv-card-header">
            <span class="dashicons dashicons-list-view"></span>
            <h2>Danh sách tồn kho</h2>
            <span class="mkv-count">' .
                count($rows ?: []) . ' dòng tồn kho
            </span>
        </div>

        <div class="mkv-table-wrap">
        <table class="mkv-table">
            <thead>
                <tr>
                    <th>STT</th>
                    <th>Kho</th>
                    <th>Sản phẩm</th>
                    <th>Số lượng</th>
                    <th>Trạng thái</th>
                </tr>
            </thead>
            <tbody>';

    if (!$rows) {
        echo '<tr><td colspan="5">
            <div class="mkv-empty">
                <span class="dashicons dashicons-archive"></span>
                <strong>Chưa có dữ liệu tồn kho</strong>
            </div>
        </td></tr>';
    }

    $index = 1;

    foreach ($rows as $r) {
        $qty = (int) $r['quantity'];

        if ($qty <= 0) {
            $status = 'Hết hàng';
            $class = 'out';
        } else {
            $status = 'Còn hàng';
            $class = 'available';
        }

        echo '<tr>
            <td>' . $index++ . '</td>
            <td>' . esc_html($r['warehouse']) . '</td>
            <td class="mkv-product-name">' .
                esc_html($r['product']) . '</td>
            <td><strong>' . esc_html($qty) . '</strong></td>
            <td>
                <span class="mkv-status ' . esc_attr($class) . '">' .
                    esc_html($status) . '
                </span>
            </td>
        </tr>';
    }

    echo '</tbody></table></div></section></div>';
}

require_once MKV_PATH . 'includes/admin-pages.php';

function mkv_process_customers() {
    global $wpdb; $t = MKV_Database::table('mkv_customers'); $orders = MKV_Database::table('mkv_orders');
    if (mkv_action('customers')) {
        $id = absint($_POST['id'] ?? 0);
        $action = mkv_post('mkv_action');

        if ($action === 'delete') {
            if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $orders WHERE customer_id=%d LIMIT 1", $id))) {
                mkv_notice('Khách hàng đã có đơn; không thể xóa để giữ lịch sử mua hàng.', 'error');
            } else {
                $deleted = $wpdb->delete($t, ['id' => $id], ['%d']);
                mkv_notice($deleted ? 'Đã xóa khách hàng.' : 'Không xóa được khách hàng.', $deleted ? 'success' : 'error');
            }
        } else {
            $name = mkv_post('name');
            $raw_email = mkv_post('email');
            $email = sanitize_email($raw_email);
            $phone = mkv_post('phone');
            $address = sanitize_textarea_field(
                wp_unslash($_POST['address'] ?? '')
            );
            $points = filter_var($_POST['points'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);

            if (!$name || strlen($name) > 190 || strlen($email) > 190 || strlen($phone) > 30 || $points === false || ($raw_email !== '' && !is_email($raw_email))) {
                mkv_notice(
                    'Kiểm tra tên, email, độ dài số điện thoại và điểm nguyên không âm.',
                    'error'
                );
            } else {
                $data = compact(
                    'name', 'email', 'phone', 'address', 'points'
                );

                if ($id) {
                    if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE id=%d", $id))) { mkv_notice('Không tìm thấy khách hàng.', 'error'); return; }
                    $saved = $wpdb->update($t, $data, ['id' => $id]);
                } else {
                    $data['created_at'] = current_time('mysql');
                    $saved = $wpdb->insert($t, $data);
                }

                mkv_notice($saved !== false ? 'Đã lưu khách hàng.' : 'Không lưu được khách hàng.', $saved !== false ? 'success' : 'error');
            }
        }
    }

}

function mkv_process_inventory() {
    global $wpdb; $wh = MKV_Database::table('mkv_warehouses');
    if (mkv_action('inventory')) {
        $action = mkv_post('mkv_action');

        if ($action === 'warehouse') {
            $name = mkv_post('name');

            if ($name) {
                $saved = $wpdb->insert($wh, ['name' => $name]);
                mkv_notice($saved ? 'Đã tạo kho.' : 'Không thể tạo kho.', $saved ? 'success' : 'error');
            } else mkv_notice('Tên kho bắt buộc.', 'error');
        }

        if ($action === 'movement') {
            $product = absint($_POST['product'] ?? 0);
            $source = absint($_POST['source'] ?? 0);
            $target = absint($_POST['target'] ?? 0);
            $qty = MKV_Order_Service::positive_int($_POST['quantity'] ?? null) ? (int) $_POST['quantity'] : 0;
            $type = mkv_post('type');

            if (
                !$qty || !get_post($product)
                || get_post_type($product) !== 'mkv_product'
                || get_post_status($product) !== 'publish'
                || !MKV_Order_Service::warehouse_exists($source)
                || !in_array($type, ['in', 'out', 'transfer'], true)
                || ($type === 'transfer' && (!MKV_Order_Service::warehouse_exists($target) || $target === $source))
            ) {
                mkv_notice('Dữ liệu không hợp lệ.', 'error');

            } elseif ($type === 'transfer') {
                if ($wpdb->query('START TRANSACTION') === false) { mkv_notice('Không thể bắt đầu giao dịch.', 'error'); return; }

                $a = mkv_stock_change(
                    $product, $source, -$qty, 'transfer_out'
                );

                $b = $a ? mkv_stock_change(
                    $product, $target, $qty, 'transfer_in'
                ) : false;

                if ($a && $b && $wpdb->query('COMMIT') !== false) {
                    mkv_notice('Đã chuyển kho.');
                } else {
                    $wpdb->query('ROLLBACK');
                    mkv_notice('Chuyển kho thất bại.', 'error');
                }

            } else {
                if ($wpdb->query('START TRANSACTION') === false) { mkv_notice('Không thể bắt đầu giao dịch.', 'error'); return; }

                $ok = mkv_stock_change(
                    $product,
                    $source,
                    $type === 'in' ? $qty : -$qty,
                    $type
                );

                $ok = $ok && $wpdb->query('COMMIT') !== false;
                if (!$ok) $wpdb->query('ROLLBACK');

                mkv_notice(
                    $ok ? 'Đã cập nhật tồn kho.'
                        : 'Không đủ tồn kho hoặc có lỗi.',
                    $ok ? 'success' : 'error'
                );
            }
        }
    }

}
