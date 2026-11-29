<?php
if (!defined('ABSPATH')) exit;

add_action('add_meta_boxes_mkv_product', function () {
    // Gutenberg uses the native editor panel so metadata is sent in its REST save.
    add_meta_box('mkv_product_details', 'Thông tin sản phẩm – Test 3', 'mkv_product_fields', 'mkv_product', 'normal', 'high', ['__back_compat_meta_box' => true]);
});
function mkv_product_fields($post) {
    wp_nonce_field('mkv_save_product', 'mkv_product_nonce');
    $fields = ['sku'=>'SKU','barcode'=>'Barcode','cost_price'=>'Giá nhập (VNĐ)','sale_price'=>'Giá bán (VNĐ)','min_stock'=>'Ngưỡng cảnh báo tồn kho'];
    echo '<p><strong>Tên sản phẩm</strong> nhập ở ô tiêu đề; <strong>Mô tả</strong> nhập trong trình soạn thảo. Danh mục và Ảnh đại diện nằm ở thanh bên.</p>';
    foreach ($fields as $key=>$label) {
        $val = get_post_meta($post->ID, '_mkv_'.$key, true);
        if ($key === 'min_stock' && $val === '') $val = '0';
        $type = in_array($key, ['cost_price','sale_price','min_stock'], true) ? 'number' : 'text';
        $attrs = $type === 'number' ? 'min="0" step="'.($key === 'min_stock'?'1':'0.01').'"' : 'maxlength="190"';
        printf('<p><label for="mkv_%1$s"><strong>%2$s</strong></label><br><input style="width:100%%;max-width:450px" id="mkv_%1$s" name="mkv_%1$s" type="%3$s" value="%4$s" %5$s>', esc_attr($key), esc_html($label), esc_attr($type), esc_attr($val), $attrs);
        if ($key === 'barcode') echo ' <button type="button" class="button" id="mkv-gen-barcode">Sinh barcode</button>';
        echo '</p>';
    }
    echo '<p><strong>Tồn kho hiện tại:</strong> '.esc_html(mkv_product_stock($post->ID)).' (được quản lý bằng nhập/xuất/chuyển kho, không sửa trực tiếp tại đây).</p>';
    echo '<script>document.getElementById("mkv-gen-barcode").addEventListener("click",function(){var input=document.getElementById("mkv_barcode");var n="893"+String(Math.floor(Math.random()*1e9)).padStart(9,"0");input.value=n;});</script>';
}
function mkv_product_stock($id) {
    global $wpdb;
    return (int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(quantity),0) FROM {$wpdb->prefix}mkv_inventory WHERE product_id=%d", $id));
}
function mkv_product_duplicate($field, $value, $exclude) {
    global $wpdb;
    if ($value === '') return false;
    return (bool)$wpdb->get_var($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE p.post_type='mkv_product' AND p.post_status NOT IN ('trash','auto-draft') AND p.ID != %d AND m.meta_key=%s AND m.meta_value=%s LIMIT 1", $exclude, '_mkv_'.$field, $value));
}
// Kiểm tra trước khi WP ghi bài: trả về lỗi rõ ràng và tránh lưu dữ liệu sai.
add_filter('wp_insert_post_data', ['MKV_Product_Service', 'validate'], 10, 4);
add_action('save_post_mkv_product', ['MKV_Product_Service', 'save']);
add_filter('rest_pre_insert_mkv_product', ['MKV_Product_Service', 'rest_validate'], 10, 2);
add_action('init', ['MKV_Product_Service', 'register_meta']);
add_filter('manage_mkv_product_posts_columns', function($cols) {
    return ['cb'=>$cols['cb'], 'mkv_image'=>'Ảnh','title'=>'Tên sản phẩm','mkv_sku'=>'SKU','mkv_barcode'=>'Barcode','taxonomy-mkv_category'=>'Danh mục','mkv_cost_price'=>'Giá nhập','mkv_sale_price'=>'Giá bán','mkv_stock'=>'Tồn kho','date'=>'Ngày'];
});
add_action('manage_mkv_product_posts_custom_column', function($col,$id) {
    if ($col==='mkv_image') echo get_the_post_thumbnail($id,[45,45]) ?: '—';
    elseif ($col==='mkv_stock') echo esc_html(mkv_product_stock($id));
    elseif (in_array($col,['mkv_sku','mkv_barcode','mkv_cost_price','mkv_sale_price'],true)) {
        $value=get_post_meta($id,'_'.$col,true);
        echo esc_html(in_array($col,['mkv_cost_price','mkv_sale_price'],true) && $value!=='' ? mkv_money($value) : ($value ?: '—'));
    }
},10,2);
add_filter('manage_edit-mkv_product_sortable_columns', function($cols) {
    $cols['mkv_sku']='mkv_sku'; $cols['mkv_sale_price']='mkv_sale_price'; $cols['mkv_cost_price']='mkv_cost_price'; return $cols;
});
add_action('pre_get_posts', function($q) {
    if (!is_admin() || !$q->is_main_query() || $q->get('post_type')!=='mkv_product') return;
    $sort=$q->get('orderby');
    if (in_array($sort,['mkv_sku','mkv_sale_price','mkv_cost_price'],true)) {
        $q->set('meta_key','_'.$sort);
        $q->set('orderby',$sort==='mkv_sku'?'meta_value':'meta_value_num');
    }
    if (!empty($_GET['mkv_category_filter'])) {
        $term=absint($_GET['mkv_category_filter']);
        $q->set('tax_query', [['taxonomy'=>'mkv_category','field'=>'term_id','terms'=>[$term]]]);
    }
    if (!empty($_GET['s'])) {
        $q->set('mkv_search_term', sanitize_text_field(wp_unslash($_GET['s'])));
    }
});
add_filter('posts_search', function($search,$q) {
    if (!is_admin() || !$q->is_main_query() || $q->get('post_type')!=='mkv_product' || !$q->get('mkv_search_term')) return $search;
    global $wpdb;
    $like='%'.$wpdb->esc_like($q->get('mkv_search_term')).'%';
    return $wpdb->prepare(" AND ({$wpdb->posts}.post_title LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} mkv_s WHERE mkv_s.post_id={$wpdb->posts}.ID AND mkv_s.meta_key IN ('_mkv_sku','_mkv_barcode') AND mkv_s.meta_value LIKE %s))",$like,$like);
},10,2);
add_action('restrict_manage_posts', function($post_type) {
    if ($post_type!=='mkv_product') return;
    wp_dropdown_categories(['taxonomy'=>'mkv_category','name'=>'mkv_category_filter','show_option_all'=>'Tất cả danh mục','hide_empty'=>false,'selected'=>absint($_GET['mkv_category_filter'] ?? 0),'value_field'=>'term_id']);
    $url=wp_nonce_url(admin_url('admin-post.php?action=mkv_export_products'),'mkv_export_products');
    echo ' <a class="button" href="'.esc_url($url).'">Xuất CSV</a>';
});
add_action('admin_post_mkv_export_products', function() {
    if (!current_user_can('edit_mkv_products')) wp_die('Không có quyền.');
    check_admin_referer('mkv_export_products');
    $posts=get_posts(['post_type'=>'mkv_product','post_status'=>'publish','numberposts'=>-1]);
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="mini-kiotviet-products.csv"');
    $out=fopen('php://output','w');
    fwrite($out,"\xEF\xBB\xBF");
    fputcsv($out,['ID','Tên','SKU','Barcode','Danh mục','Giá nhập','Giá bán','Tồn kho','Ảnh','Mô tả']);
    foreach ($posts as $p) {
        $terms=wp_get_post_terms($p->ID,'mkv_category',['fields'=>'names']);
        fputcsv($out,[$p->ID,$p->post_title,get_post_meta($p->ID,'_mkv_sku',true),get_post_meta($p->ID,'_mkv_barcode',true),is_wp_error($terms)?'':implode('; ',$terms),get_post_meta($p->ID,'_mkv_cost_price',true),get_post_meta($p->ID,'_mkv_sale_price',true),mkv_product_stock($p->ID),get_the_post_thumbnail_url($p->ID,'full') ?: '',wp_strip_all_tags($p->post_content)]);
    }
    fclose($out); exit;
});
add_action('admin_notices', function() {
    $screen=get_current_screen();
    if ($screen && $screen->id==='edit-mkv_product') echo '<div class="notice notice-info"><p><strong>Mini KiotViet:</strong> Chọn “Thêm sản phẩm” để thêm. Barcode có thể để trống để hệ thống tự sinh, hoặc bấm “Sinh barcode”. Tồn kho được quản lý ở mục Quản lý kho. Chọn nhiều dòng rồi dùng “Xóa” để xóa hàng loạt.</p></div>';
});
add_filter('bulk_actions-edit-mkv_product', function($actions) {
    if (isset($actions['trash'])) $actions['trash'] = 'Xóa';
    return $actions;
});
function mkv_generate_barcode($exclude) {
    for ($i = 0; $i < 20; $i++) {
        $code = '893' . str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
        if (!mkv_product_duplicate('barcode', $code, $exclude)) return $code;
    }
    return '893' . str_pad((string) (time() % 1000000000), 9, '0', STR_PAD_LEFT);
}
function mkv_stock_alert_rows() {
    global $wpdb;
    $rows = $wpdb->get_results("SELECT p.post_title AS name, COALESCE(SUM(inv.quantity),0) AS quantity, CAST(COALESCE(MAX(pm.meta_value),'5') AS SIGNED) AS min_stock FROM {$wpdb->posts} p LEFT JOIN {$wpdb->prefix}mkv_inventory inv ON inv.product_id=p.ID LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='_mkv_min_stock' WHERE p.post_type='mkv_product' AND p.post_status='publish' GROUP BY p.ID, p.post_title", ARRAY_A);
    $out = [];
    $low = [];
    foreach ($rows as $row) {
        $qty = (int) $row['quantity'];
        $min = max(0, (int) $row['min_stock']);
        $row['quantity'] = $qty;
        $row['min_stock'] = $min;
        if ($qty <= 0) $out[] = $row;
        elseif ($min > 0 && $qty <= $min) $low[] = $row;
    }
    return ['out' => $out, 'low' => $low];
}
function mkv_low_stock_products($limit = 5) {
    $alerts = mkv_stock_alert_rows();
    $rows = array_merge($alerts['low'], $alerts['out']);
    usort($rows, function ($a, $b) { return (int) $a['quantity'] <=> (int) $b['quantity']; });
    return array_slice($rows, 0, $limit);
}
