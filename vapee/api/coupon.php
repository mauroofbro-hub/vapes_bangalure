<?php
/* POST /api/coupon.php — check a coupon code against the current cart (Checkout page).
   The order endpoint re-checks everything again when the order is placed. */
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/../admin/lib/bootstrap.php';

$in = vh_read_request();
try {
    vh_pdo();
    vh_seed_store();
    vh_customer_session();
    $customer = vh_customer();
} catch (Throwable $e) {
    vh_respond(503, ['ok' => false, 'error' => 'Coupons are unavailable right now.']);
}

if (!$customer) {
    vh_respond(401, [
        'ok'            => false,
        'auth_required' => true,
        'error'         => 'Please log in or register an account before applying a coupon. Guest checkout is disabled.',
    ]);
}

if (!vh_commercial_enabled() && !vh_is_local_simulation()) {
    vh_respond(403, [
        'ok'    => false,
        'error' => 'Coupons and online checkout are currently paused.',
    ]);
}

// subtotal from real prices
$db = vh_pdo();
$getP = $db->prepare("SELECT published_data FROM products WHERE id = ? AND status = 'published' AND published_data IS NOT NULL");
$subtotal = 0;
foreach (array_slice((array)($in['items'] ?? []), 0, 30) as $l) {
    $getP->execute([vh_clean((string)($l['id'] ?? ''), 100)]);
    $p = json_decode((string)$getP->fetchColumn(), true);
    if ($p) $subtotal += (int)$p['price'] * max(1, min(20, (int)($l['qty'] ?? 1)));
}
if ($subtotal <= 0) vh_respond(422, ['ok' => false, 'error' => 'Your cart is empty.']);

$phone = vh_normalise_phone((string)($in['phone'] ?? '')) ?? '';
$q = vh_coupon_quote((string)($in['code'] ?? ''), $subtotal, $customer, $phone);
if (!$q['ok']) vh_respond(422, ['ok' => false, 'error' => $q['error']]);

$after = $subtotal - $q['discount'];
vh_respond(200, [
    'ok' => true,
    'code' => $q['coupon']['code'],
    'label' => $q['label'],
    'subtotal' => $subtotal,
    'discount' => $q['discount'],
    'delivery_fee' => vh_delivery_fee($after),
    'total' => $after + vh_delivery_fee($after),
]);
