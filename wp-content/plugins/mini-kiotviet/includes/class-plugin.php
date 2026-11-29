<?php
if (!defined('ABSPATH')) exit;


class MKV_Plugin {
    public static function enqueue_assets() {
        $page = sanitize_key($_GET['page'] ?? '');
        if (strpos($page, 'mkv-') === 0) {
            wp_enqueue_style('mkv-admin', MKV_URL . 'assets/admin.css', [], filemtime(MKV_PATH . 'assets/admin.css'));
            wp_enqueue_script('mkv-admin', MKV_URL . 'assets/admin.js', [], filemtime(MKV_PATH . 'assets/admin.js'), true);
        }
        if ($page === 'mkv-settings' && MKV_Permissions::can('settings')) wp_enqueue_media();
        if ($page === 'mkv-reports' && MKV_Permissions::can('reports')) {
            wp_enqueue_script('mkv-chart', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js', [], '4.4.8', true);
            wp_enqueue_script('mkv-reports', MKV_URL . 'assets/reports.js', ['mkv-chart'], filemtime(MKV_PATH . 'assets/reports.js'), true);
        }

        $styles = [
            'mkv-customers' => 'assets/Customer.css',
            'mkv-inventory' => 'assets/Inventory.css',
        ];

        if (!isset($styles[$page])) return;

        $file = $styles[$page];
        $path = MKV_PATH . $file;

        if (is_readable($path)) {
            wp_enqueue_style(
                $page . '-css',
                MKV_URL . $file,
                [],
                filemtime($path)
            );
        }
    }
    public static function boot() {
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
        require_once MKV_PATH . 'modules/dashboard/class-dashboard-admin.php';
        require_once MKV_PATH . 'modules/dashboard/class-dashboard-api.php';

        // Products
        require_once MKV_PATH . 'modules/products/class-product-repository.php';
        require_once MKV_PATH . 'modules/products/class-product-admin.php';
        require_once MKV_PATH . 'modules/products/class-product-service.php';
        require_once MKV_PATH . 'includes/class-order-service.php';
        require_once MKV_PATH . 'includes/class-storefront.php';

        // Chức năng cũ vẫn được giữ nguyên
        require_once MKV_PATH . 'includes/products.php';
        require_once MKV_PATH . 'includes/operations.php';

        // Đăng ký các module
        MKV_Permissions::register();
        MKV_Product_Admin::register();
        MKV_Dashboard_Admin::register();
        MKV_Dashboard_Api::register();
        MKV_Storefront::register();
    }

    public static function render($template, array $vars = []) {
        $path = MKV_PATH . 'templates/' . $template . '.php';
        if (!is_readable($path)) return;
        extract($vars, EXTR_SKIP);
        include $path;
    }

    public static function post_text($key) {
        return sanitize_text_field(wp_unslash($_POST[$key] ?? ''));
    }

    public static function is_action($scope) {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && isset($_POST['mkv_action'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_mkv_nonce'] ?? '')), 'mkv_' . $scope);
    }

    public static function form_open($scope, $action) {
        echo '<form method="post">';
        wp_nonce_field('mkv_' . $scope, '_mkv_nonce');
        echo '<input type="hidden" name="mkv_action" value="' . esc_attr($action) . '">';
    }

    public static function notice($message, $type = 'success') {
        if (!$message) return;
        echo '<div class="notice notice-' . esc_attr($type) . '"><p>' . esc_html($message) . '</p></div>';
    }
}
