<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('WP_ADMIN', true); define('DISABLE_WP_CRON', true); $_SERVER['REQUEST_METHOD'] = 'GET';
require dirname(__DIR__, 4) . '/wp-load.php';
wp_clean_themes_cache();
$theme = wp_get_theme('vanthanh-minikiotviet');
if (!$theme->exists() || $theme->errors()) exit("Theme files are missing or invalid.\n");
MKV_Storefront::install();
if (get_option('mkv_web_schema') !== '1') exit("Storefront schema installation failed.\n");
if (get_stylesheet() !== 'vanthanh-minikiotviet') {
    switch_theme('vanthanh-minikiotviet');
    if (!function_exists('vt_ready')) require_once get_template_directory() . '/functions.php';
    check_theme_switched();
}
if (!get_option('mkv_shop_pages')) do_action('after_switch_theme', $theme->get('Name'), $theme);
flush_rewrite_rules(false);
echo 'Active theme: ' . get_stylesheet() . PHP_EOL;
echo 'Shop pages: ' . wp_json_encode(get_option('mkv_shop_pages')) . PHP_EOL;
