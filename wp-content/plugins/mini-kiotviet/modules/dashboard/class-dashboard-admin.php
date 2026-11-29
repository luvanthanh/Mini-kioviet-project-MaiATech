<?php
if (!defined('ABSPATH')) exit;

class MKV_Dashboard_Admin {
    public static function register() {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_filter('login_redirect', [self::class, 'login_redirect'], 10, 3);
        add_action('load-index.php', [self::class, 'default_dashboard']);
    }

    public static function login_redirect($redirect, $requested, $user) {
        if ($user instanceof WP_User && (user_can($user, 'mkv_view') || user_can($user, 'manage_options')) && (!$requested || strpos($requested, '/wp-admin') !== false)) {
            return $requested && strpos($requested, 'wp-admin/') !== false && strpos($requested, 'index.php') === false && !preg_match('~/wp-admin/?$~', $requested) ? $redirect : admin_url('admin.php?page=mkv-dashboard');
        }
        return $redirect;
    }

    public static function default_dashboard() {
        if (MKV_Permissions::can('view')) { wp_safe_redirect(admin_url('admin.php?page=mkv-dashboard')); exit; }
    }

    public static function menu() {
        add_menu_page('Mini KiotViet', 'Mini KiotViet', 'mkv_view', 'mkv-dashboard', [self::class, 'page'], 'dashicons-store', 3);
        add_submenu_page('mkv-dashboard', 'Dashboard', 'Dashboard', 'mkv_view', 'mkv-dashboard', [self::class, 'page']);
    }

    public static function assets($hook) {
        if ($hook !== 'toplevel_page_mkv-dashboard') return;
        wp_enqueue_style('mkv-dashboard', MKV_URL . 'assets/dashboard.css', [], filemtime(MKV_PATH . 'assets/dashboard.css'));
        wp_enqueue_script('mkv-chart', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js', [], '4.4.8', true);
        wp_enqueue_script('mkv-dashboard', MKV_URL . 'assets/dashboard.js', ['mkv-chart'], filemtime(MKV_PATH . 'assets/dashboard.js'), true);
        wp_localize_script('mkv-dashboard', 'mkvSettings', [
            'endpoint' => esc_url_raw(rest_url('mkv/v1/dashboard')),
            'nonce' => wp_create_nonce('wp_rest'),
            'currency' => get_option('mkv_store_currency', 'VND') ?: 'VND',
        ]);
    }

    public static function page() {
        MKV_Permissions::require('view');
        MKV_Plugin::render('dashboard/index');
    }
}
