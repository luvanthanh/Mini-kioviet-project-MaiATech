<?php
if (!defined('ABSPATH')) exit;
require_once get_template_directory() . '/inc/setup.php';
require_once get_template_directory() . '/inc/assets.php';

function vt_ready() { return class_exists('MKV_Storefront'); }
function vt_url($page = 'shop') { return vt_ready() ? MKV_Storefront::url($page) : home_url('/'); }
function vt_name() { return get_option('mkv_store_name', '') ?: 'Văn Thành'; }
function vt_price($price) { return function_exists('mkv_money') ? mkv_money($price) : number_format_i18n((float) $price) . ' VND'; }
function vt_stock($id) { return vt_ready() ? MKV_Product_Repository::stock($id) : 0; }
function vt_form($action) {
    echo '<input type="hidden" name="action" value="mkv_shop"><input type="hidden" name="shop_action" value="' . esc_attr($action) . '">';
    wp_nonce_field(MKV_Storefront::nonce_action(), '_shop_nonce', false);
}
function vt_notice() {
    if (isset($_GET['shop_error'])) echo '<div class="notice error" role="alert">' . esc_html(sanitize_text_field(wp_unslash($_GET['shop_error']))) . '</div>';
    elseif (isset($_GET['cart_updated'])) echo '<div class="notice success" role="status">Giỏ hàng đã được cập nhật.</div>';
}
function vt_icon($name, $class = '') {
    $paths = [
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'cart' => '<path d="M3 3h2l2.5 12h11L21 7H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>',
        'laptop' => '<rect x="4" y="3" width="16" height="12" rx="1.5"/><path d="m4 15-2 5h20l-2-5M9 20h6"/>',
        'phone' => '<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M10 5h4M11 19h2"/>',
        'keyboard' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M5 9h1m3 0h1m3 0h1m3 0h1M5 12h1m3 0h1m3 0h1m3 0h1M7 16h10"/>',
        'box' => '<path d="m12 2 9 5v10l-9 5-9-5V7zM3 7l9 5 9-5M12 12v10M7 4.8l9 5"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'minus' => '<path d="M5 12h14"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 6 9 7 9-7"/>',
        'pin' => '<path d="M19 10c0 5-7 12-7 12S5 15 5 10a7 7 0 1 1 14 0Z"/><circle cx="12" cy="9" r="2.5"/>',
    ];
    return '<svg class="icon ' . esc_attr($class) . '" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['box']) . '</svg>';
}
function vt_image($id, $size = 'medium_large', $class = '') {
    if (has_post_thumbnail($id)) echo get_the_post_thumbnail($id, $size, ['class' => $class, 'loading' => 'lazy']);
    else echo '<div class="product-placeholder ' . esc_attr($class) . '">' . vt_icon('laptop') . '<span>Chưa có ảnh sản phẩm</span></div>';
}
function vt_quantity($name, $value = 1, $max = 999) {
    echo '<div class="quantity"><button type="button" data-quantity="-1" aria-label="Giảm số lượng">' . vt_icon('minus') . '</button><input aria-label="Số lượng" type="number" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" min="1" max="' . esc_attr(max(1, min(999, $max))) . '" required><button type="button" data-quantity="1" aria-label="Tăng số lượng">' . vt_icon('plus') . '</button></div>';
}
function vt_summary($items, $checkout = false) {
    $totals = MKV_Storefront::totals($items);
    echo '<aside class="order-summary"><span class="eyebrow">ĐƠN HÀNG CỦA BẠN</span><h2>Tóm tắt đơn hàng</h2>';
    if ($checkout) foreach ($items as $item) echo '<div class="summary-item"><span>' . esc_html($item['product']->post_title) . '<small>Số lượng: ' . esc_html($item['quantity']) . '</small></span><strong>' . esc_html(vt_price($item['price'] * $item['quantity'])) . '</strong></div>';
    echo '<dl class="summary-lines"><div><dt>Tạm tính</dt><dd>' . esc_html(vt_price($totals['subtotal'])) . '</dd></div><div><dt>VAT (' . esc_html($totals['rate']) . '%)</dt><dd>' . esc_html(vt_price($totals['tax'])) . '</dd></div></dl><div class="summary-total"><span>Tổng tiền sản phẩm</span><strong>' . esc_html(vt_price($totals['total'])) . '</strong></div><p class="muted small">Phí giao hàng, nếu có, sẽ được cửa hàng xác nhận trước khi giao.</p>';
    if ($checkout) echo '<button type="submit" form="checkout-form" class="button full">Xác nhận đặt hàng</button><p class="small muted">Đơn hàng sẽ được cửa hàng liên hệ xác nhận trước khi giao.</p>';
    else echo '<a class="button full" href="' . esc_url(vt_url('checkout')) . '">Tiến hành đặt hàng</a><a class="text-link centered" href="' . esc_url(vt_url()) . '">Tiếp tục mua sắm</a>';
    echo '<div class="summary-foot">' . vt_icon('box') . '<span>Thanh toán khi nhận hàng (COD)</span></div></aside>';
}
