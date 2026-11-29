<?php
if (!defined('ABSPATH')) exit;
add_action('wp_enqueue_scripts', function () {
    $directory = get_template_directory(); $uri = get_template_directory_uri();
    wp_enqueue_style('vt-main', $uri . '/assets/css/main.css', [], filemtime($directory . '/assets/css/main.css'));
    wp_enqueue_style('vt-products', $uri . '/assets/css/products.css', ['vt-main'], filemtime($directory . '/assets/css/products.css'));
    wp_enqueue_style('vt-checkout', $uri . '/assets/css/checkout.css', ['vt-main'], filemtime($directory . '/assets/css/checkout.css'));
    wp_enqueue_script('vt-main', $uri . '/assets/js/main.js', [], filemtime($directory . '/assets/js/main.js'), true);
    wp_enqueue_script('vt-cart', $uri . '/assets/js/cart.js', [], filemtime($directory . '/assets/js/cart.js'), true);
});
