<?php
// Run with PHP CLI against the local WordPress installation. Fixtures are removed in finally.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('WP_ADMIN', true);
define('DISABLE_WP_CRON', true);
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
require dirname(__DIR__, 4) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
$early_output = ob_get_clean();
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
if (!$admins || !class_exists('MKV_Order_Service')) exit("WordPress and an administrator are required.\n");
wp_set_current_user($admins[0]);
if (($argv[1] ?? '') === '--worker') {
    $result = MKV_Order_Service::change_status((int) $argv[2], $argv[3], (int) $argv[4]);
    echo is_wp_error($result) ? $result->get_error_message() : 'OK';
    exit(is_wp_error($result) ? 1 : 0);
}
$checks = 0;
function check($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    echo 'PASS ' . $message . PHP_EOL;
    $checks++;
}
function api($method, $route, $params = []) {
    $request = new WP_REST_Request($method, $route);
    $request->set_body_params($params);
    return rest_do_request($request);
}
function stock($product, $warehouse) {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare('SELECT quantity FROM ' . MKV_Database::table('mkv_inventory') . ' WHERE product_id=%d AND warehouse_id=%d', $product, $warehouse));
}
function concurrent_status($id, $status, $warehouse) {
    $processes = [];
    for ($i = 0; $i < 2; $i++) {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', (string) $id, $status, (string) $warehouse], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start concurrency worker.');
        fclose($pipes[0]);
        $processes[] = [$process, $pipes];
    }
    foreach ($processes as [$process, $pipes]) {
        $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        check(proc_close($process) === 0 && trim($out) === 'OK', 'Concurrent ' . $status . ' request succeeded: ' . trim($err));
    }
}
$token = 'MKV-TEST-' . bin2hex(random_bytes(6));
$products = []; $order_ids = []; $warehouse = 0; $second_warehouse = 0;
$vat_filter = function () { return '10'; };
add_filter('option_mkv_store_vat', $vat_filter);
add_filter('default_option_mkv_store_vat', $vat_filter);
try {
    check($early_output === '', 'Plugin bootstrap emits no whitespace');
    $wpdb->insert(MKV_Database::table('mkv_warehouses'), ['name' => $token]);
    $warehouse = (int) $wpdb->insert_id;
    check($warehouse > 0, 'Create isolated warehouse');
    foreach ([100, 200] as $i => $price) {
        $response = api('POST', '/wp/v2/mkv_product', ['title' => $token . '-' . $i, 'status' => 'publish', 'meta' => ['_mkv_sku' => $token . '-' . $i, '_mkv_cost_price' => '50', '_mkv_sale_price' => (string) $price, '_mkv_min_stock' => '5']]);
        $data = $response->get_data();
        if (!empty($data['id'])) $products[] = (int) $data['id'];
        check($response->get_status() === 201, 'REST creates validated product: ' . ($data['message'] ?? 'OK'));
        $id = end($products);
        check(get_post_meta($id, '_mkv_barcode', true) !== '' && get_post_meta($id, '_mkv_sale_price', true) === (string) $price, 'REST saves metadata and generated barcode');
        $wpdb->query('START TRANSACTION');
        $stock_ok = MKV_Database::change_stock($id, $warehouse, 20, 'in');
        $wpdb->query($stock_ok ? 'COMMIT' : 'ROLLBACK');
        check($stock_ok, 'Seed stock through stock service');
    }
    $query = new WP_Query();
    $previous_main = $GLOBALS['wp_the_query'];
    $GLOBALS['wp_the_query'] = $query;
    $query->query(['post_type' => 'mkv_product', 'post__in' => $products, 'orderby' => 'mkv_sale_price', 'order' => 'ASC', 'fields' => 'ids']);
    check(array_map('intval', $query->posts) === $products, 'Product numeric-price sorting retains and orders matching products');
    $_GET['s'] = $token . '-1';
    $query->query(['post_type' => 'mkv_product', 'post__in' => $products, 's' => $token . '-1', 'fields' => 'ids']);
    check(array_map('intval', $query->posts) === [$products[1]], 'Product search matches SKU');
    unset($_GET['s']); $GLOBALS['wp_the_query'] = $previous_main;
    $wpdb->insert(MKV_Database::table('mkv_warehouses'), ['name' => $token . '-target']);
    $second_warehouse = (int) $wpdb->insert_id;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['mkv_action' => 'movement', '_mkv_nonce' => wp_create_nonce('mkv_inventory'), 'product' => $products[0], 'source' => $warehouse, 'target' => $second_warehouse, 'quantity' => 5, 'type' => 'transfer'];
    ob_start(); mkv_process_inventory(); ob_end_clean();
    check(stock($products[0], $warehouse) === 15 && stock($products[0], $second_warehouse) === 5, 'Inventory form transfers stock between warehouses');
    $transfer_fail = function ($sql) { return strpos($sql, "'transfer_in'") !== false && strpos($sql, 'INSERT INTO') === 0 ? str_replace(MKV_Database::table('mkv_stock_movements'), 'mkv_intentional_missing_table', $sql) : $sql; };
    $previous_suppress = $wpdb->suppress_errors(true); add_filter('query', $transfer_fail);
    ob_start(); mkv_process_inventory(); ob_end_clean();
    remove_filter('query', $transfer_fail); $wpdb->suppress_errors($previous_suppress);
    check(stock($products[0], $warehouse) === 15 && stock($products[0], $second_warehouse) === 5, 'Transfer destination-log failure rolls back both warehouses');
    $_POST['quantity'] = -5;
    ob_start(); mkv_process_inventory(); ob_end_clean();
    check(stock($products[0], $warehouse) === 15, 'Inventory form rejects negative quantity');
    $_POST['quantity'] = 5; $_POST['source'] = $second_warehouse; $_POST['target'] = $warehouse;
    ob_start(); mkv_process_inventory(); ob_end_clean();
    check(stock($products[0], $warehouse) === 20 && stock($products[0], $second_warehouse) === 0, 'Reverse transfer restores original stock');
    $_POST = []; $_SERVER['REQUEST_METHOD'] = 'GET';
    $bad = api('POST', '/wp/v2/mkv_product', ['title' => '', 'status' => 'publish']);
    check($bad->get_status() === 400, 'REST rejects missing name/SKU/prices');
    $bad = api('POST', '/wp/v2/mkv_product', ['title' => $token . '-duplicate', 'meta' => ['_mkv_sku' => $token . '-0', '_mkv_cost_price' => '10', '_mkv_sale_price' => '20']]);
    check($bad->get_status() === 400, 'REST rejects duplicate SKU');
    $bad = api('POST', '/wp/v2/mkv_product/' . $products[0], ['meta' => ['_mkv_sale_price' => '-1']]);
    check($bad->get_status() === 400 && get_post_meta($products[0], '_mkv_sale_price', true) === '100', 'Invalid REST edit preserves original price');
    check(!MKV_Order_Service::positive_int(-1) && !MKV_Order_Service::positive_int('1.5'), 'Reject negative and fractional quantities');
    check(is_wp_error(MKV_Order_Service::create(0, 999999999, $products, [1, 1])), 'Reject nonexistent warehouse');
    check(is_wp_error(MKV_Order_Service::create(0, $warehouse, $products, [21, 1])), 'Reject insufficient stock');
    $id = MKV_Order_Service::create(0, $warehouse, [$products[0], $products[1], $products[0]], [1, 2, 1]);
    check(!is_wp_error($id), 'Create multi-product order'); $order_ids[] = $id;
    $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . MKV_Database::table('mkv_orders') . ' WHERE id=%d', $id));
    check((float) $order->total === 660.0, 'Order merges duplicate lines and snapshots VAT into total');
    check(stock($products[0], $warehouse) === 20, 'Draft does not deduct inventory');
    check(is_wp_error(MKV_Order_Service::change_status($id, 'completed')), 'Reject invalid status transition');
    check(MKV_Order_Service::change_status($id, 'pending') === true, 'Draft becomes pending');
    $baseline = MKV_Dashboard_Api::data()->get_data();
    concurrent_status($id, 'paid', $warehouse);
    $paid_dashboard = MKV_Dashboard_Api::data()->get_data();
    check(abs($paid_dashboard['total_revenue'] - $baseline['total_revenue'] - 660) < 0.01, 'Paid order increases Dashboard revenue');
    check(stock($products[0], $warehouse) === 18 && stock($products[1], $warehouse) === 18, 'Concurrent payment deducts each product exactly once');
    $sales = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . MKV_Database::table('mkv_stock_movements') . " WHERE reference_id=%d AND movement_type='sale'", $id));
    check($sales === 2, 'Exactly one sale movement per order line');
    concurrent_status($id, 'cancelled', $warehouse);
    $cancelled_dashboard = MKV_Dashboard_Api::data()->get_data();
    check(abs($cancelled_dashboard['total_revenue'] - $baseline['total_revenue']) < 0.01, 'Cancelled order is excluded from revenue');
    check(stock($products[0], $warehouse) === 20 && stock($products[1], $warehouse) === 20, 'Concurrent cancellation returns inventory exactly once');
    $id = MKV_Order_Service::create(0, $warehouse, $products, [2, 2]);
    check(!is_wp_error($id), 'Create rollback test order'); $order_ids[] = $id;
    MKV_Order_Service::change_status($id, 'pending');
    $wpdb->update(MKV_Database::table('mkv_inventory'), ['quantity' => 1], ['warehouse_id' => $warehouse, 'product_id' => $products[1]]);
    check(is_wp_error(MKV_Order_Service::change_status($id, 'paid', $warehouse)), 'Payment rechecks stock after draft creation');
    check(stock($products[0], $warehouse) === 20 && stock($products[1], $warehouse) === 1, 'Failed second line rolls back first stock deduction');
    $wpdb->update(MKV_Database::table('mkv_inventory'), ['quantity' => 20], ['warehouse_id' => $warehouse, 'product_id' => $products[1]]);
    $failure_filter = function ($sql) { return preg_match('/^UPDATE `?' . preg_quote(MKV_Database::table('mkv_orders'), '/') . '`? SET/i', $sql) ? str_replace(MKV_Database::table('mkv_orders'), 'mkv_intentional_missing_table', $sql) : $sql; };
    $previous_suppress = $wpdb->suppress_errors(true);
    add_filter('query', $failure_filter);
    $failed = MKV_Order_Service::change_status($id, 'paid', $warehouse);
    remove_filter('query', $failure_filter);
    $wpdb->suppress_errors($previous_suppress);
    check(is_wp_error($failed) && stock($products[0], $warehouse) === 20 && stock($products[1], $warehouse) === 20, 'Database status-update failure rolls back stock');
    $_GET['page'] = 'mkv-reports';
    MKV_Plugin::enqueue_assets();
    $_GET['period'] = 'year'; $_GET['date'] = '2024-06-15';
    ob_start(); mkv_page_reports(); $report_html = ob_get_clean();
    check(wp_script_is('mkv-reports', 'enqueued') && wp_script_is('mkv-chart', 'enqueued'), 'Reports enqueue chart and renderer');
    check(strpos($report_html, '01/01/2024') !== false && strpos($report_html, '31/12/2024') !== false, 'Report supports historical year selection');
    $_GET['page'] = 'mkv-settings'; MKV_Plugin::enqueue_assets();
    check(wp_script_is('media-views', 'enqueued'), 'Logo picker loads WordPress Media');
    set_current_screen('edit-mkv_category');
    $GLOBALS['current_screen']->taxonomy = 'mkv_category';
    check(MKV_Product_Admin::parent_menu('edit.php') === 'mkv-dashboard' && strpos(MKV_Product_Admin::submenu(''), 'mkv_category') !== false, 'Category retains Mini KiotViet navigation');
    foreach (['mkv_sales', 'mkv_warehouse'] as $role_name) {
        wp_set_current_user(0);
        wp_get_current_user()->allcaps = get_role($role_name)->capabilities;
        $dashboard = MKV_Dashboard_Api::data()->get_data();
        check(!isset($dashboard['total_revenue'], $dashboard['chart']) && !array_key_exists('total_revenue', $dashboard), $role_name . ' cannot read report revenue');
        if ($role_name === 'mkv_warehouse') check(!array_key_exists('recent', $dashboard) && !array_key_exists('total_customers', $dashboard), 'Warehouse cannot read orders or customer counts');
        check(api('GET', '/wp/v2/mkv_product')->get_status() >= 400, $role_name . ' cannot access product management API');
    }
    wp_set_current_user($admins[0]);
    check(MKV_Dashboard_Admin::login_redirect(admin_url(), '', wp_get_current_user()) === admin_url('admin.php?page=mkv-dashboard'), 'Login opens custom Dashboard');
    echo "ALL $checks CHECKS PASSED\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL ' . $error->getMessage() . PHP_EOL);
    $failed_test = true;
} finally {
    remove_filter('option_mkv_store_vat', $vat_filter);
    remove_filter('default_option_mkv_store_vat', $vat_filter);
    wp_set_current_user($admins[0]);
    foreach ($order_ids as $id) {
        $wpdb->delete(MKV_Database::table('mkv_stock_movements'), ['reference_id' => $id]);
        $wpdb->delete(MKV_Database::table('mkv_order_items'), ['order_id' => $id]);
        $wpdb->delete(MKV_Database::table('mkv_orders'), ['id' => $id]);
    }
    if ($warehouse) {
        $wpdb->delete(MKV_Database::table('mkv_stock_movements'), ['warehouse_id' => $warehouse]);
        $wpdb->delete(MKV_Database::table('mkv_inventory'), ['warehouse_id' => $warehouse]);
        $wpdb->delete(MKV_Database::table('mkv_warehouses'), ['id' => $warehouse]);
    }
    if ($second_warehouse) {
        $wpdb->delete(MKV_Database::table('mkv_stock_movements'), ['warehouse_id' => $second_warehouse]);
        $wpdb->delete(MKV_Database::table('mkv_inventory'), ['warehouse_id' => $second_warehouse]);
        $wpdb->delete(MKV_Database::table('mkv_warehouses'), ['id' => $second_warehouse]);
    }
    // Also remove any product created before a REST response error.
    $fixtures = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='mkv_product' AND post_title LIKE %s", $wpdb->esc_like($token) . '%'));
    foreach (array_unique(array_merge($products, $fixtures)) as $product) wp_delete_post($product, true);
    echo "Fixture cleanup complete.\n";
}
exit(empty($failed_test) ? 0 : 1);
