<?php
/* POST /api/order.php — place an order from the Checkout page.
   Prices, visibility, stock and coupons are always checked here, never trusted from the browser. */
declare(strict_types=1);
require __DIR__ . '/db.php';                       // vh_read_request, vh_respond, vh_clean
require __DIR__ . '/../admin/lib/bootstrap.php';   // vh_pdo, store + customer helpers

const PAYMENT_METHODS = ['Cash on delivery', 'UPI on delivery'];
const MAX_LINES = 30;
const MAX_QTY = 20;

$in = vh_read_request();

try {
    $db = vh_pdo();
    vh_seed_store();
    vh_customer_session();
    $customer = vh_customer();
} catch (Throwable $e) {
    error_log('VAPE HOUSE order: DB — ' . $e->getMessage());
    vh_respond(503, ['ok' => false, 'error' => 'We couldn’t take orders right now. Please try again shortly.']);
}

/* ---------- enforce customer authentication (guest checkout disabled) ---------- */
if (!$customer) {
    vh_respond(401, [
        'ok'            => false,
        'auth_required' => true,
        'error'         => 'Please log in or register an account before placing an order. Guest checkout is disabled.',
    ]);
}

/* ---------- storefront ordering availability ---------- */
$cfg = vh_cfg();
$commercialEnabled = vh_commercial_enabled();
$isSimulated = !$commercialEnabled && vh_is_local_simulation();
if (!$commercialEnabled && !$isSimulated) {
    vh_respond(403, [
        'ok'    => false,
        'error' => 'Online ordering is currently unavailable.',
    ]);
}

/* ---------- customer details ---------- */
$name    = vh_clean($in['name'] ?? '', 120);
$email   = vh_clean($in['email'] ?? '', 190);
$address = vh_clean($in['address'] ?? '', 600);
$area    = vh_clean($in['area'] ?? '', 120);
$notes   = vh_clean($in['notes'] ?? '', 600);
$payment = in_array($in['payment'] ?? '', PAYMENT_METHODS, true) ? $in['payment'] : '';
$digits  = vh_normalise_phone((string)($in['phone'] ?? ''));
$couponCode = strtoupper(vh_clean($in['coupon'] ?? '', 40));
$errors = [];
if (mb_strlen($name) < 2) $errors['name'] = 'Please enter your name.';
if (!$digits) $errors['phone'] = 'Please enter a valid 10-digit mobile number.';
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Please enter a valid email address (or leave it empty).';
if (mb_strlen($address) < 10) $errors['address'] = 'Please enter your full delivery address.';
if ($area === '') $errors['area'] = 'Please choose your area.';
if ($payment === '') $errors['payment'] = 'Please choose how you’ll pay.';
if (empty($in['age_confirmed'])) $errors['age'] = 'Please confirm you are 18 or older.';

$lines = is_array($in['items'] ?? null) ? array_slice($in['items'], 0, MAX_LINES) : [];
if (!$lines) $errors['items'] = 'Your cart is empty.';
if ($errors) vh_respond(422, ['ok' => false, 'errors' => $errors, 'error' => reset($errors)]);

// spam limit: configurable per IP per 10 minutes
$ipHash = vh_ip_hash();
$since = vh_is_sqlite() ? "datetime('now','-10 minutes')" : '(NOW() - INTERVAL 10 MINUTE)';
$orderLimit = max(1, (int)($cfg['order_rate_limit'] ?? 5));
$st = $db->prepare("SELECT COUNT(*) FROM orders WHERE ip_hash = ? AND created_at > $since");
$st->execute([$ipHash]);
if ((int)$st->fetchColumn() >= $orderLimit) vh_respond(429, ['ok' => false, 'error' => 'Too many orders in a short time. Please try again in a few minutes.']);

/* ---------- items: real prices + stock from the database ---------- */
$items = [];
$qtyByProduct = [];
$subtotal = 0;
$getP = $db->prepare("SELECT id, stock, published_data FROM products WHERE id = ? AND status = 'published' AND published_data IS NOT NULL");
foreach ($lines as $l) {
    $id = vh_clean((string)($l['id'] ?? ''), 100);
    $qty = (int)($l['qty'] ?? 0);
    $color = vh_clean((string)($l['color'] ?? ''), 80);
    if ($id === '' || $qty < 1) continue;
    $qty = min(MAX_QTY, $qty);
    $getP->execute([$id]);
    $row = $getP->fetch();
    $p = $row ? json_decode($row['published_data'], true) : null;
    if (!$p) vh_respond(409, ['ok' => false, 'error' => 'Sorry, one of the products in your cart is no longer available. Please remove it and try again.', 'unavailable' => $id]);
    if ($color !== '' && !empty($p['colours']) && !in_array($color, array_column($p['colours'], 'name'), true)) $color = '';
    $price = (int)$p['price'];
    $qtyByProduct[$id] = ($qtyByProduct[$id] ?? 0) + $qty;
    if ($row['stock'] !== null && $qtyByProduct[$id] > (int)$row['stock']) {
        $left = (int)$row['stock'];
        vh_respond(409, ['ok' => false, 'error' => $left > 0 ? "Only $left left of {$p['name']}. Please lower the quantity." : "{$p['name']} just sold out. Please remove it from your cart.", 'unavailable' => $id]);
    }
    $items[] = ['id' => $id, 'name' => $p['name'], 'color' => $color, 'image' => $p['image'] ?? '', 'price' => $price, 'qty' => $qty, 'total' => $price * $qty];
    $subtotal += $price * $qty;
}
if (!$items) vh_respond(422, ['ok' => false, 'error' => 'Your cart is empty.']);

/* ---------- coupon ---------- */
$discount = 0;
$coupon = null;
if ($couponCode !== '') {
    $q = vh_coupon_quote($couponCode, $subtotal, $customer, $digits);
    if (!$q['ok']) vh_respond(422, ['ok' => false, 'errors' => ['coupon' => $q['error']], 'error' => $q['error']]);
    $coupon = $q['coupon'];
    $discount = $q['discount'];
}
$afterDiscount = $subtotal - $discount;
$deliveryFee = vh_delivery_fee($afterDiscount);
$total = $afterDiscount + $deliveryFee;
$settings = vh_settings();

/* ---------- save ---------- */
try {
    $db->beginTransaction();
    $orderNo = '';
    for ($try = 0; $try < 5; $try++) {
        $orderNo = 'VH' . date('ymd') . random_int(1000, 9999);
        $c = $db->prepare('SELECT 1 FROM orders WHERE order_no = ?'); $c->execute([$orderNo]);
        if (!$c->fetchColumn()) break;
    }
    $db->prepare('INSERT INTO orders (order_no, customer_name, phone, email, address, area, notes, payment_method, subtotal, delivery_fee, total, status, ip_hash, customer_id, coupon_code, discount, is_simulated) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
       ->execute([$orderNo, $name, '+91 ' . $digits, ($email ?: ($customer['email'] ?? null)), $address, $area, $notes ?: null, $payment, $subtotal, $deliveryFee, $total, 'new', $ipHash, $customer['id'] ?? null, $coupon['code'] ?? null, $discount, $isSimulated ? 1 : 0]);
    $orderId = (int)$db->lastInsertId();
    $ins = $db->prepare('INSERT INTO order_items (order_id, product_id, name, color, image, unit_price, qty, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($items as $it) $ins->execute([$orderId, $it['id'], $it['name'], $it['color'] ?: null, $it['image'], $it['price'], $it['qty'], $it['total']]);
    if ($coupon) {
        $db->prepare('INSERT INTO coupon_redemptions (coupon_id, order_id, customer_id, phone, discount) VALUES (?, ?, ?, ?, ?)')
           ->execute([$coupon['id'], $orderId, $customer['id'] ?? null, '+91 ' . $digits, $discount]);
    }
    $soldOut = false;
    foreach ($qtyByProduct as $id => $q) {
        $db->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND stock IS NOT NULL AND stock >= ?')->execute([$q, $id, $q]);
        $chk = $db->prepare('SELECT stock FROM products WHERE id = ?'); $chk->execute([$id]);
        $s = $chk->fetchColumn();
        if ($s !== null && $s !== false && (int)$s <= 0) $soldOut = true;
    }
    // remember delivery details & create persistent in-app order notification
    if ($customer) {
        $db->prepare('UPDATE customers SET phone = ?, address = ?, area = ? WHERE id = ?')->execute(['+91 ' . $digits, $address, $area, $customer['id']]);
        $addrCnt = $db->prepare('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?');
        $addrCnt->execute([$customer['id']]);
        if ((int)$addrCnt->fetchColumn() === 0) {
            $db->prepare('INSERT INTO customer_addresses (customer_id, label, name, phone, address, area, pincode, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
               ->execute([$customer['id'], 'Default', $name, '+91 ' . $digits, $address, $area, '']);
        }
        $notifTitle = "Order #$orderNo placed" . ($isSimulated ? ' (Simulated)' : '');
        $notifMsg = ($isSimulated ? 'Simulated order ₹' : 'Order ₹') . number_format($total) . " ($payment) recorded and ready for tracking.";
        $db->prepare('INSERT INTO customer_notifications (customer_id, type, title, message, is_read, created_at) VALUES (?, ?, ?, ?, 0, ?)')
           ->execute([$customer['id'], 'order', $notifTitle, $notifMsg, vh_now()]);
    }
    $db->commit();
    if ($soldOut) { try { vh_write_products_file(); } catch (Throwable $e) { error_log('VAPE HOUSE order: stock file — ' . $e->getMessage()); } }
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('VAPE HOUSE order: save failed — ' . $e->getMessage());
    vh_respond(500, ['ok' => false, 'error' => 'Something went wrong placing your order. Please try again.']);
}

/* ---------- optional email to the shop (skipped on local built-in CLI server) ---------- */
$summary = implode("\n", array_map(fn($it) => "- {$it['qty']} × {$it['name']}" . ($it['color'] ? " ({$it['color']})" : '') . ' — ₹' . number_format($it['total']), $items));
if (PHP_SAPI !== 'cli-server' && !$isSimulated && !empty($settings['notify_email']) && filter_var($settings['notify_email'], FILTER_VALIDATE_EMAIL)) {
    $body = "New order #$orderNo\n\n$summary\n\n"
        . ($discount ? "Coupon {$coupon['code']}: −₹" . number_format($discount) . "\n" : '')
        . "Total: ₹" . number_format($total) . " ($payment)\n\n$name\n+91 $digits\n$address\n$area\n" . ($notes ? "\nNote: $notes\n" : '') . "\nOpen the admin: /admin/?p=orders";
    @mail($settings['notify_email'], "New Vape House order #$orderNo — ₹" . number_format($total), $body, "Content-Type: text/plain; charset=UTF-8");
}

/* ---------- WhatsApp confirmation link for the customer ---------- */
$wa = null;
if ($commercialEnabled) {
    $shopWa = preg_replace('/\D+/', '', (string)$settings['store_whatsapp']);
    $wa = $shopWa ? 'https://wa.me/' . $shopWa . '?text=' . rawurlencode("Hi Vape House! I just placed order #$orderNo (₹" . number_format($total) . ").\n$summary") : null;
}

vh_respond(200, [
    'ok' => true,
    'order_no' => $orderNo,
    'subtotal' => $subtotal,
    'discount' => $discount,
    'delivery_fee' => $deliveryFee,
    'total' => $total,
    'whatsapp' => $wa,
    'account' => (bool)$customer,
    'simulated' => $isSimulated,
]);
