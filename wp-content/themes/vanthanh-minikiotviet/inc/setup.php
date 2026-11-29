<?php
if (!defined('ABSPATH')) exit;
add_action('after_setup_theme', function () {
    add_theme_support('title-tag'); add_theme_support('post-thumbnails'); add_theme_support('responsive-embeds');
    add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
    add_theme_support('custom-logo', ['height' => 64, 'width' => 240, 'flex-height' => true, 'flex-width' => true]);
    register_nav_menus(['primary' => 'Menu chính', 'footer' => 'Menu chân trang']);
    add_image_size('vt-product', 640, 640, false);
});
add_action('after_switch_theme', function () {
    if (!vt_ready()) return;
    MKV_Storefront::install();
    $pages = get_option('mkv_shop_pages', []);
    foreach (['cart' => ['gio-hang', 'Giỏ hàng', 'cart'], 'checkout' => ['dat-hang', 'Đặt hàng', 'checkout'], 'success' => ['dat-hang-thanh-cong', 'Đặt hàng thành công', 'order-success']] as $key => $data) {
        if (!empty($pages[$key]) && get_post_status($pages[$key]) === 'publish') continue;
        $existing = get_page_by_path($data[0]);
        if ($existing && get_post_meta($existing->ID, '_wp_page_template', true) !== 'page-templates/' . $data[2] . '.php') $existing = null;
        $id = $existing ? $existing->ID : wp_insert_post(['post_type' => 'page', 'post_title' => $data[1], 'post_name' => $data[0], 'post_status' => 'publish'], true);
        if (!is_wp_error($id)) { update_post_meta($id, '_wp_page_template', 'page-templates/' . $data[2] . '.php'); $pages[$key] = $id; }
    }
    update_option('mkv_shop_pages', $pages);
    flush_rewrite_rules(false);
});
