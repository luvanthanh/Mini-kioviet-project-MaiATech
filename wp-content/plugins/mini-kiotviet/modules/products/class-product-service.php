<?php
if (!defined('ABSPATH')) exit;

class MKV_Product_Service {
    public static function errors($name, $values, $id = 0) {
        $errors = [];
        if (trim(wp_strip_all_tags($name)) === '') $errors[] = 'Tên sản phẩm bắt buộc.';
        if (trim((string) ($values['sku'] ?? '')) === '') $errors[] = 'SKU bắt buộc.';
        foreach (['sku', 'barcode'] as $field) {
            if (strlen((string) ($values[$field] ?? '')) > 190) $errors[] = 'SKU/Barcode tối đa 190 byte.';
            if (MKV_Product_Repository::duplicate($field, $values[$field] ?? '', $id)) $errors[] = strtoupper($field) . ' đã tồn tại.';
        }
        foreach (['cost_price', 'sale_price'] as $field) {
            $price = $values[$field] ?? '';
            if (!is_numeric($price) || !is_finite((float) $price) || round((float) $price, 2) <= 0 || $price >= 1e16) $errors[] = 'Giá nhập và giá bán phải lớn hơn 0 và trong giới hạn cho phép.';
        }
        if (filter_var($values['min_stock'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) === false) $errors[] = 'Ngưỡng tồn kho phải là số nguyên không âm.';
        return array_unique($errors);
    }

    public static function register_meta() {
        foreach (['sku', 'barcode', 'cost_price', 'sale_price', 'min_stock'] as $field) {
            register_post_meta('mkv_product', '_mkv_' . $field, [
                'single' => true, 'type' => 'string', 'show_in_rest' => true,
                'default' => $field === 'min_stock' ? '0' : '',
                'sanitize_callback' => 'sanitize_text_field',
                'auth_callback' => function ($allowed, $key, $id) { return current_user_can('edit_post', $id); },
            ]);
        }
    }

    public static function rest_validate($prepared, $request) {
        $id = (int) ($request['id'] ?? 0);
        $meta = $request->get_param('meta') ?? [];
        $values = [];
        foreach (['sku', 'barcode', 'cost_price', 'sale_price', 'min_stock'] as $field) {
            $values[$field] = $meta['_mkv_' . $field] ?? ($id ? get_post_meta($id, '_mkv_' . $field, true) : ($field === 'min_stock' ? '0' : ''));
            if ($field === 'min_stock' && $values[$field] === '' && !array_key_exists('_mkv_min_stock', $meta)) $values[$field] = '0';
        }
        if ($values['barcode'] === '') {
            $values['barcode'] = MKV_Product_Repository::generate_barcode($id);
            $meta['_mkv_barcode'] = $values['barcode'];
            $request->set_param('meta', $meta);
        }
        $errors = self::errors($prepared->post_title ?? ($id ? get_the_title($id) : ''), $values, $id);
        return $errors ? new WP_Error('mkv_invalid_product', implode(' ', $errors), ['status' => 400]) : $prepared;
    }

    public static function validate($data, $postarr, $unsanitized, $update) {
        if (($data['post_type'] ?? '') !== 'mkv_product') return $data;
        $form = isset($_POST['mkv_product_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mkv_product_nonce'])), 'mkv_save_product');
        $quick = ($_POST['action'] ?? '') === 'inline-save';
        if (!$form && !$quick) return $data;
        if (!current_user_can('edit_mkv_products')) return $data;
        if (in_array($data['post_status'] ?? '', ['auto-draft', 'trash'], true)) return $data;
        $id = (int) ($postarr['ID'] ?? 0);
        $name = trim(wp_strip_all_tags($data['post_title'] ?? ''));
        $sku = sanitize_text_field(wp_unslash($_POST['mkv_sku'] ?? get_post_meta($id, '_mkv_sku', true)));
        $barcode = sanitize_text_field(wp_unslash($_POST['mkv_barcode'] ?? get_post_meta($id, '_mkv_barcode', true)));
        $cost = wp_unslash($_POST['mkv_cost_price'] ?? get_post_meta($id, '_mkv_cost_price', true));
        $price = wp_unslash($_POST['mkv_sale_price'] ?? get_post_meta($id, '_mkv_sale_price', true));
        $min = wp_unslash($_POST['mkv_min_stock'] ?? (get_post_meta($id, '_mkv_min_stock', true) ?: '0'));
        if ($barcode === '') $barcode = MKV_Product_Repository::generate_barcode($id);
        $_POST['mkv_barcode'] = $barcode;
        $errors = self::errors($name, ['sku' => $sku, 'barcode' => $barcode, 'cost_price' => $cost, 'sale_price' => $price, 'min_stock' => $min], $id);
        if ($errors) wp_die(esc_html(implode(' ', $errors)) . ' Quay lại trình duyệt để sửa thông tin.', 'Dữ liệu sản phẩm không hợp lệ', ['back_link' => true, 'response' => 400]);
        return $data;
    }

    public static function save($id) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!isset($_POST['mkv_product_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mkv_product_nonce'])), 'mkv_save_product')) return;
        if (!current_user_can('edit_post', $id)) return;
        foreach (['sku', 'barcode', 'cost_price', 'sale_price', 'min_stock'] as $key) {
            if (!isset($_POST['mkv_' . $key])) continue;
            $raw = wp_unslash($_POST['mkv_' . $key]);
            $value = in_array($key, ['cost_price', 'sale_price'], true) ? (string) (float) $raw : ($key === 'min_stock' ? (string) (int) $raw : sanitize_text_field($raw));
            update_post_meta($id, '_mkv_' . $key, $value);
        }
    }
}
