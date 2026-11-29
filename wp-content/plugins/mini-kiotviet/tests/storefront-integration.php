<?php
require __DIR__ . '/storefront-fixture.php';
if (PHP_SAPI !== 'cli') exit;
$fixture = vt_test_seed(); $checks = 0;
function web_check($condition, $name) { global $checks; if (!$condition) throw new RuntimeException($name); echo 'PASS ' . $name . PHP_EOL; $checks++; }
function web_session($id, $cart) {
    $property = new ReflectionProperty(MKV_Storefront::class, 'session'); $property->setAccessible(true);
    $property->setValue(null, ['id' => $id, 'cart' => $cart, 'expires' => time() + HOUR_IN_SECONDS]);
}
$admins = get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1]);
try {
    wp_set_current_user(0);
    $visitor = bin2hex(random_bytes(16));
    web_session($visitor, [$fixture['product'] => 2]);
    $intent = MKV_Storefront::intent();
    $input = ['name' => $fixture['token'], 'phone' => '0900000000', 'email' => 'fixture@example.invalid', 'address' => 'Địa chỉ kiểm thử, không giao hàng', 'note' => 'Đơn kiểm thử tự động'];
    web_check(MKV_Storefront::unpack(MKV_Storefront::pack(['a' => 1])) === ['a' => 1], 'Signed session round trip');
    web_check(MKV_Storefront::unpack(MKV_Storefront::pack(['a' => 1]) . 'bad') === null, 'Reject modified cookie/signature');
    web_check(is_wp_error(MKV_Storefront::checkout($input, 'fake')), 'Reject forged checkout intent');
    $bad = $input; $bad['phone'] = 'abc';
    web_check(is_wp_error(MKV_Storefront::checkout($bad, $intent)), 'Validate guest contact data');
    $id = MKV_Storefront::checkout($input, $intent);
    web_check(is_int($id) && $id > 0, 'Anonymous checkout creates pending order without admin permission');
    web_check(!current_user_can('mkv_orders'), 'Checkout never grants admin order capability');
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . MKV_Database::table('mkv_orders') . ' WHERE id=%d', $id));
    web_check($row->status === 'pending' && !$row->paid_at, 'COD starts pending and unpaid');
    $totals = MKV_Storefront::totals();
    web_check((float) $row->total === $totals['total'], 'Checkout total uses server price and VAT');
    web_check(MKV_Storefront::checkout($input, $intent) === $id, 'Duplicate submit returns original order');
    $receipt = MKV_Storefront::receipt_token($id);
    web_session(bin2hex(random_bytes(16)), [$fixture['product'] => 2]);
    web_check(MKV_Storefront::receipt_token($id) !== $receipt && is_wp_error(MKV_Storefront::checkout($input, $intent)), 'Visitor cannot reuse another visitor intent or receipt');
    web_session($visitor, []);
    web_check(MKV_Storefront::checkout($input, $intent) === $id, 'Retry after clearing cart stays idempotent');
    wp_set_current_user($admins[0]);
    $baseline = MKV_Dashboard_Api::data()->get_data()['total_revenue'];
    web_check(MKV_Order_Service::change_status($id, 'shipping') === true, 'Admin can dispatch COD directly from pending');
    web_check(MKV_Product_Repository::stock($fixture['product']) === 18, 'Dispatch deducts stock');
    web_check(MKV_Order_Service::change_status($id, 'shipping') === true && MKV_Product_Repository::stock($fixture['product']) === 18, 'Dispatch retry does not deduct again');
    web_check(MKV_Dashboard_Api::data()->get_data()['total_revenue'] === $baseline, 'Unpaid COD shipment does not increase revenue');
    web_check(MKV_Order_Service::change_status($id, 'completed') === true, 'COD completion records payment');
    web_check(abs(MKV_Dashboard_Api::data()->get_data()['total_revenue'] - $baseline - $totals['total']) < 0.01, 'Completed COD increases revenue once');
    wp_set_current_user(0); web_session($visitor, [$fixture['product'] => 2]);
    $second = MKV_Storefront::checkout($input, MKV_Storefront::intent());
    web_check(is_int($second), 'New checkout form can create a subsequent order');
    wp_set_current_user($admins[0]);
    web_check(MKV_Order_Service::change_status($second, 'shipping') === true && MKV_Order_Service::change_status($second, 'cancelled') === true, 'COD cancellation after dispatch is supported');
    web_check(MKV_Product_Repository::stock($fixture['product']) === 18, 'Cancelling shipment restores correct inventory');
    wp_set_current_user(0); web_session($visitor, [$fixture['product'] => 999]);
    web_check(is_wp_error(MKV_Storefront::checkout($input, MKV_Storefront::intent())), 'Checkout rejects quantities exceeding warehouse stock');
    web_session($visitor, [$fixture['product'] => 1]);
    $failing_intent = MKV_Storefront::intent();
    $previous = $wpdb->suppress_errors(true);
    $fail = function ($query) { return strpos($query, 'INSERT INTO `' . MKV_Database::table('mkv_order_items') . '`') === 0 ? str_replace(MKV_Database::table('mkv_order_items'), 'vt_missing_test_table', $query) : $query; };
    add_filter('query', $fail); $failed = MKV_Storefront::checkout($input, $failing_intent); remove_filter('query', $fail); $wpdb->suppress_errors($previous);
    web_check(is_wp_error($failed), 'Item insert failure rejects checkout');
    web_check(is_int(MKV_Storefront::checkout($input, $failing_intent)), 'Failed transaction leaves no blocking idempotency row');
    echo "ALL $checks STOREFRONT CHECKS PASSED\n";
} catch (Throwable $error) { fwrite(STDERR, 'FAIL ' . $error->getMessage() . PHP_EOL); $failed_test = true; }
finally { vt_test_cleanup($fixture['token']); echo "Storefront fixtures removed.\n"; }
exit(empty($failed_test) ? 0 : 1);
