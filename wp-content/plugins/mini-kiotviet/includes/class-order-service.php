<?php
if (!defined('ABSPATH')) exit;

class MKV_Order_Service {
    public static function transitions($cod = false) {
        return ['draft' => ['pending', 'cancelled'], 'pending' => $cod ? ['shipping', 'paid', 'cancelled'] : ['paid', 'cancelled'],
            'paid' => ['shipping', 'completed', 'cancelled'], 'shipping' => ['completed', 'cancelled'],
            'completed' => [], 'cancelled' => []];
    }

    public static function positive_int($value) {
        return is_scalar($value) && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]) !== false;
    }

    public static function warehouse_exists($id) {
        global $wpdb;
        return self::positive_int($id) && (bool) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . MKV_Database::table('mkv_warehouses') . ' WHERE id=%d', $id));
    }

    public static function create($customer, $warehouse, $products, $quantities) {
        global $wpdb;
        if (!mkv_cap('orders')) return new WP_Error('permission', 'Không có quyền tạo đơn.');
        if (!self::warehouse_exists($warehouse)) return new WP_Error('warehouse', 'Kho không tồn tại.');
        if (!is_scalar($customer) || filter_var($customer, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) return new WP_Error('customer', 'Khách hàng không hợp lệ.');
        if ($customer && !$wpdb->get_var($wpdb->prepare('SELECT id FROM ' . MKV_Database::table('mkv_customers') . ' WHERE id=%d', $customer))) return new WP_Error('customer', 'Khách hàng không tồn tại.');
        if (!is_array($products) || !is_array($quantities) || !$products || count($products) > 100 || count($products) !== count($quantities)) return new WP_Error('items', 'Chọn từ 1 đến 100 dòng sản phẩm.');
        $lines = [];
        foreach ($products as $index => $product) {
            $quantity = $quantities[$index] ?? null;
            if (!self::positive_int($product) || !self::positive_int($quantity) || get_post_type($product) !== 'mkv_product' || get_post_status($product) !== 'publish') return new WP_Error('items', 'Sản phẩm hoặc số lượng không hợp lệ.');
            $product = (int) $product;
            $lines[$product] = ($lines[$product] ?? 0) + (int) $quantity;
            if ($lines[$product] > 2147483647) return new WP_Error('quantity', 'Số lượng quá lớn.');
        }
        ksort($lines);
        $subtotal = 0;
        $prices = [];
        foreach ($lines as $product => $quantity) {
            $price = get_post_meta($product, '_mkv_sale_price', true);
            if (!is_numeric($price) || !is_finite((float) $price) || round((float) $price, 2) <= 0) return new WP_Error('price', 'Giá bán không hợp lệ.');
            $available = (int) $wpdb->get_var($wpdb->prepare('SELECT quantity FROM ' . MKV_Database::table('mkv_inventory') . ' WHERE warehouse_id=%d AND product_id=%d', $warehouse, $product));
            if ($available < $quantity) return new WP_Error('stock', 'Không đủ tồn kho: ' . get_the_title($product) . '. Hiện có ' . $available . '.');
            $prices[$product] = round((float) $price, 2);
            $subtotal += $prices[$product] * $quantity;
        }
        $vat = min(100, max(0, (float) get_option('mkv_store_vat', 0)));
        $total = round($subtotal * (1 + $vat / 100), 2);
        if (!is_finite($total) || $total >= 1e16) return new WP_Error('total', 'Tổng tiền vượt giới hạn.');
        if ($wpdb->query('START TRANSACTION') === false) return new WP_Error('database', 'Không thể bắt đầu giao dịch.');
        $ok = $wpdb->insert(MKV_Database::table('mkv_orders'), ['customer_id' => $customer ?: null, 'status' => 'draft', 'total' => $total, 'created_at' => current_time('mysql')]);
        $id = (int) $wpdb->insert_id;
        foreach ($lines as $product => $quantity) {
            if (!$ok) break;
            $ok = $wpdb->insert(MKV_Database::table('mkv_order_items'), ['order_id' => $id, 'product_id' => $product, 'quantity' => $quantity, 'unit_price' => $prices[$product]]);
        }
        if (!$ok || $wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('database', 'Không tạo được đơn hàng.');
        }
        return $id;
    }

    public static function change_status($id, $new, $warehouse = 0) {
        global $wpdb;
        if (!mkv_cap('orders')) return new WP_Error('permission', 'Không có quyền cập nhật đơn.');
        if (!self::positive_int($id) || !is_string($new)) return new WP_Error('order', 'Đơn hàng không hợp lệ.');
        $orders = MKV_Database::table('mkv_orders');
        if ($wpdb->query('START TRANSACTION') === false) return new WP_Error('database', 'Không thể bắt đầu giao dịch.');
        // Lock the order before checking its state: retries cannot sell or return twice.
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM $orders WHERE id=%d FOR UPDATE", $id));
        $web = class_exists('MKV_Storefront') ? MKV_Storefront::web_order($id) : null;
        $cod = $web && $web->payment_method === 'cod';
        $error = null;
        if (!$order) $error = 'Không tìm thấy đơn hàng.';
        elseif ($new === $order->status) { $wpdb->query('ROLLBACK'); return true; }
        elseif (!in_array($new, self::transitions($cod)[$order->status] ?? [], true)) $error = 'Chuyển trạng thái không hợp lệ.';
        if (!$error && ($new === 'paid' || $cod && $order->status === 'pending' && $new === 'shipping')) {
            if (!$warehouse && $web) $warehouse = (int) $web->warehouse_id;
            if (!self::warehouse_exists($warehouse)) $error = 'Chọn kho thanh toán hợp lệ.';
            $lines = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . MKV_Database::table('mkv_order_items') . ' WHERE order_id=%d ORDER BY product_id', $id));
            if (!$lines) $error = 'Đơn hàng chưa có sản phẩm.';
            foreach ($lines as $line) {
                if ($error) break;
                if (!MKV_Database::change_stock((int) $line->product_id, (int) $warehouse, -(int) $line->quantity, 'sale', $id)) $error = 'Không đủ tồn kho hoặc không ghi được giao dịch.';
            }
        }
        if (!$error && $new === 'cancelled' && in_array($order->status, ['paid', 'shipping'], true)) {
            $lines = $wpdb->get_results($wpdb->prepare('SELECT product_id,warehouse_id,quantity_change FROM ' . MKV_Database::table('mkv_stock_movements') . " WHERE reference_id=%d AND movement_type='sale' ORDER BY warehouse_id,product_id", $id));
            if (!$lines) $error = 'Không tìm thấy giao dịch xuất kho để hoàn hàng.';
            foreach ($lines as $line) {
                if ($error) break;
                if (!MKV_Database::change_stock((int) $line->product_id, (int) $line->warehouse_id, abs((int) $line->quantity_change), 'return', $id)) $error = 'Không thể hoàn kho.';
            }
        }
        if (!$error) {
            $data = ['status' => $new];
            if ($new === 'paid' || $cod && $new === 'completed' && !$order->paid_at) $data['paid_at'] = current_time('mysql');
            if ($wpdb->update($orders, $data, ['id' => $id, 'status' => $order->status]) !== 1) $error = 'Không thể cập nhật trạng thái đơn.';
        }
        if ($error || $wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('order_update', $error ?: 'Không thể lưu giao dịch.');
        }
        return true;
    }
}
