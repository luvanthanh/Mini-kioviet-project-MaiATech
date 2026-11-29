<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('WP_ADMIN', true); define('DISABLE_WP_CRON', true); $_SERVER['REQUEST_METHOD'] = 'GET';
ob_start(); require dirname(__DIR__, 4) . '/wp-load.php'; ob_end_clean();
function vt_test_seed() {
    global $wpdb;
    $token = 'VT-WEB-TEST-' . bin2hex(random_bytes(8));
    $wpdb->insert(MKV_Database::table('mkv_warehouses'), ['name' => $token]);
    $warehouse = (int) $wpdb->insert_id;
    $product = wp_insert_post(['post_type' => 'mkv_product', 'post_status' => 'publish', 'post_title' => $token, 'post_content' => 'Sản phẩm tạm phục vụ kiểm thử giao diện.']);
    update_post_meta($product, '_mkv_sku', $token); update_post_meta($product, '_mkv_sale_price', '130000'); update_post_meta($product, '_mkv_cost_price', '100000'); update_post_meta($product, '_mkv_min_stock', '2');
    $wpdb->insert(MKV_Database::table('mkv_inventory'), ['warehouse_id' => $warehouse, 'product_id' => $product, 'quantity' => 20]);
    return ['token' => $token, 'product' => $product, 'warehouse' => $warehouse, 'url' => get_permalink($product)];
}
function vt_test_cleanup($token) {
    global $wpdb;
    if (!preg_match('/^VT-WEB-TEST-[a-f0-9]{16}$/', $token)) throw new RuntimeException('Invalid fixture token');
    $web = MKV_Database::table('mkv_web_orders');
    $ids = $wpdb->get_col($wpdb->prepare("SELECT order_id FROM $web WHERE customer_name LIKE %s", $wpdb->esc_like($token) . '%'));
    foreach ($ids as $id) {
        $wpdb->delete(MKV_Database::table('mkv_order_items'), ['order_id' => $id]);
        $wpdb->delete(MKV_Database::table('mkv_stock_movements'), ['reference_id' => $id]);
        $wpdb->delete(MKV_Database::table('mkv_orders'), ['id' => $id]);
        $wpdb->delete($web, ['order_id' => $id]);
    }
    $customers = $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . MKV_Database::table('mkv_customers') . ' WHERE name LIKE %s', $wpdb->esc_like($token) . '%'));
    foreach ($customers as $id) $wpdb->delete(MKV_Database::table('mkv_customers'), ['id' => $id]);
    $warehouses = $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . MKV_Database::table('mkv_warehouses') . ' WHERE name=%s', $token));
    foreach ($warehouses as $id) {
        $wpdb->delete(MKV_Database::table('mkv_stock_movements'), ['warehouse_id' => $id]);
        $wpdb->delete(MKV_Database::table('mkv_inventory'), ['warehouse_id' => $id]);
        $wpdb->delete(MKV_Database::table('mkv_warehouses'), ['id' => $id]);
    }
    $products = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='mkv_product' AND post_title=%s", $token));
    foreach ($products as $id) wp_delete_post($id, true);
}
if (($argv[1] ?? '') === '--seed') echo wp_json_encode(vt_test_seed());
if (($argv[1] ?? '') === '--cleanup') { vt_test_cleanup($argv[2]); echo 'Fixture cleanup complete.'; }
if (($argv[1] ?? '') === '--inspect') {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT o.id,o.status,o.total FROM ' . MKV_Database::table('mkv_web_orders') . ' w JOIN ' . MKV_Database::table('mkv_orders') . ' o ON o.id=w.order_id WHERE w.customer_name=%s ORDER BY o.id DESC LIMIT 1', $argv[2]), ARRAY_A);
    echo wp_json_encode($row);
}
