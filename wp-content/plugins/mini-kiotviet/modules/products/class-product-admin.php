<?php
if (!defined('ABSPATH')) exit;

class MKV_Product_Admin {

    public static function register_types() {
        register_post_type('mkv_product', [
            'labels' => [
                'name' => 'Sản phẩm',
                'singular_name' => 'Sản phẩm',
                'add_new_item' => 'Thêm sản phẩm',
                'edit_item' => 'Sửa sản phẩm',
            ],
            'public' => true,
            'has_archive' => 'san-pham',
            'rewrite' => ['slug' => 'san-pham', 'with_front' => false],
            'show_ui' => true,
            'show_in_menu' => false,
            'supports' => ['title', 'editor', 'thumbnail', 'custom-fields'],
            'show_in_rest' => true,
            'capability_type' => ['mkv_product', 'mkv_products'],
            'map_meta_cap' => true,
        ]);

        register_taxonomy('mkv_category', 'mkv_product', [
            'label' => 'Danh mục sản phẩm',
            'public' => true,
            'rewrite' => ['slug' => 'danh-muc', 'with_front' => false],
            'hierarchical' => true,
            'show_ui' => true,
            'show_in_rest' => true,
            'capabilities' => [
                'manage_terms' => 'manage_mkv_categories',
                'edit_terms' => 'manage_mkv_categories',
                'delete_terms' => 'manage_mkv_categories',
                'assign_terms' => 'edit_mkv_products',
            ],
        ]);
    }

    public static function register() {
        add_action('init', [self::class, 'register_types']);
        add_action('admin_menu', [self::class, 'menu']);
        add_action('enqueue_block_editor_assets', [self::class, 'editor_assets']);
        add_filter('parent_file', [self::class, 'parent_menu']);
        add_filter('submenu_file', [self::class, 'submenu']);
        add_filter('rest_pre_dispatch', [self::class, 'rest_permissions'], 10, 3);
    }

    public static function editor_assets() {
        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== 'mkv_product') return;
        wp_enqueue_script('mkv-product-editor', MKV_URL . 'assets/product-editor.js', ['wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data'], filemtime(MKV_PATH . 'assets/product-editor.js'), true);
        global $post;
        wp_localize_script('mkv-product-editor', 'mkvProductEditor', [
            'stock' => $post instanceof WP_Post ? MKV_Product_Repository::stock($post->ID) : 0,
        ]);
    }

    public static function rest_permissions($result, $server, $request) {
        if (preg_match('~^/wp/v2/mkv_product(?:/|$)~', $request->get_route()) && !current_user_can('edit_mkv_products')) return new WP_Error('mkv_forbidden', 'Không có quyền truy cập sản phẩm.', ['status' => rest_authorization_required_code()]);
        if (preg_match('~^/wp/v2/mkv_category(?:/|$)~', $request->get_route()) && !current_user_can('manage_mkv_categories')) return new WP_Error('mkv_forbidden', 'Không có quyền truy cập danh mục.', ['status' => rest_authorization_required_code()]);
        return $result;
    }

    public static function parent_menu($parent) {
        $screen = get_current_screen();
        return $screen && ($screen->post_type === 'mkv_product' || $screen->taxonomy === 'mkv_category') ? 'mkv-dashboard' : $parent;
    }

    public static function submenu($submenu) {
        $screen = get_current_screen();
        if ($screen && $screen->taxonomy === 'mkv_category') return 'edit-tags.php?taxonomy=mkv_category&post_type=mkv_product';
        if ($screen && $screen->post_type === 'mkv_product') return 'edit.php?post_type=mkv_product';
        return $submenu;
    }

    public static function menu() {
        add_submenu_page(
            'mkv-dashboard',
            'Sản phẩm',
            'Sản phẩm',
            'edit_mkv_products',
            'edit.php?post_type=mkv_product'
        );

        add_submenu_page(
            'mkv-dashboard',
            'Danh mục',
            'Danh mục',
            'manage_mkv_categories',
            'edit-tags.php?taxonomy=mkv_category&post_type=mkv_product'
        );
    }
}
