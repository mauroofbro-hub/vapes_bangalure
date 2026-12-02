<?php
/* POST /api/account.php?action=…  — customer sign-up, login and account data (JSON). */
declare(strict_types=1);
require __DIR__ . '/db.php';                       // vh_read_request, vh_respond, vh_clean
require __DIR__ . '/../admin/lib/bootstrap.php';   // vh_pdo + customer helpers

$action = (string)($_GET['action'] ?? '');
$in = vh_read_request();

try {
    $db = vh_pdo();
    vh_customer_session();
} catch (Throwable $e) {
    error_log('VAPE HOUSE account: ' . $e->getMessage());
    vh_respond(503, ['ok' => false, 'error' => 'Accounts are unavailable right now. Please try again shortly.']);
}

$ipKey = hash('sha256', (vh_cfg()['ip_salt'] ?? '') . '|customer|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
$tooMany = function () use ($db, $ipKey): bool {
    $st = $db->prepare('SELECT COUNT(*) FROM admin_login_attempts WHERE ip_hash = ? AND created_at > ?');
    $st->execute([$ipKey, gmdate('Y-m-d H:i:s', time() - 900)]);
    return (int)$st->fetchColumn() >= 10;
};
$fail = function () use ($db, $ipKey): void {
    $db->prepare('INSERT INTO admin_login_attempts (ip_hash, created_at) VALUES (?, ?)')->execute([$ipKey, vh_now()]);
};

switch ($action) {

case 'me': {
    $c = vh_customer();
    vh_respond(200, ['ok' => true, 'customer' => $c ? vh_public_customer($c) : null]);
}

case 'register': {
    if ($tooMany()) vh_respond(429, ['ok' => false, 'error' => 'Too many attempts. Please wait 15 minutes.']);
    $name = vh_clean($in['name'] ?? '', 120);
    $email = mb_strtolower(vh_clean($in['email'] ?? '', 190));
    $pass = (string)($in['password'] ?? '');
    $phone = vh_normalise_phone((string)($in['phone'] ?? ''));
    $err = [];
    if (mb_strlen($name) < 2) $err['name'] = 'Please enter your name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err['email'] = 'Please enter a valid email address.';
    if (!$phone) $err['phone'] = 'Please enter a valid 10-digit mobile number.';
    if (strlen($pass) < 8) $err['password'] = 'Password must be at least 8 characters.';
    if (strlen($pass) > 200) $err['password'] = 'Password is too long.';
    if (empty($in['age_confirmed'])) $err['age_confirmed'] = 'Please confirm you are 18 or older.';
    if ($err) vh_respond(422, ['ok' => false, 'errors' => $err, 'error' => reset($err)]);
    $ex = $db->prepare('SELECT 1 FROM customers WHERE email = ?'); $ex->execute([$email]);
    if ($ex->fetchColumn()) { $fail(); vh_respond(422, ['ok' => false, 'errors' => ['email' => 'An account with this email already exists — please log in.'], 'error' => 'An account with this email already exists — please log in.']); }
    $db->prepare('INSERT INTO customers (name, email, phone, password_hash) VALUES (?, ?, ?, ?)')->execute([$name, $email, '+91 ' . $phone, password_hash($pass, PASSWORD_DEFAULT)]);
    session_regenerate_id(true);
    $_SESSION['customer_id'] = (int)$db->lastInsertId();
    vh_respond(200, ['ok' => true, 'customer' => vh_public_customer(vh_customer())]);
}

case 'login': {
    if ($tooMany()) vh_respond(429, ['ok' => false, 'error' => 'Too many attempts. Please wait 15 minutes.']);
    $email = mb_strtolower(vh_clean($in['email'] ?? '', 190));
    $pass = (string)($in['password'] ?? '');
    $st = $db->prepare('SELECT id, password_hash, status FROM customers WHERE email = ?'); $st->execute([$email]);
    $row = $st->fetch();
    if (!$row || !password_verify($pass, $row['password_hash'])) { $fail(); usleep(300000); vh_respond(401, ['ok' => false, 'error' => 'Wrong email or password.']); }
    if ($row['status'] !== 'active') vh_respond(403, ['ok' => false, 'error' => 'This account is disabled. Please contact us.']);
    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) $db->prepare('UPDATE customers SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $row['id']]);
    $db->prepare('UPDATE customers SET last_login_at = ? WHERE id = ?')->execute([vh_now(), $row['id']]);
    session_regenerate_id(true);
    $_SESSION['customer_id'] = (int)$row['id'];
    vh_respond(200, ['ok' => true, 'customer' => vh_public_customer(vh_customer())]);
}

case 'logout': {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']); }
    session_destroy();
    vh_respond(200, ['ok' => true]);
}
}

/* ---- everything below needs a logged-in customer ---- */
$c = vh_customer();
if (!$c) vh_respond(401, ['ok' => false, 'error' => 'Please log in.']);

switch ($action) {

case 'update': {
    $name = vh_clean($in['name'] ?? '', 120);
    $phone = vh_normalise_phone((string)($in['phone'] ?? ''));
    $address = vh_clean($in['address'] ?? '', 600);
    $area = vh_clean($in['area'] ?? '', 120);
    $err = [];
    if (mb_strlen($name) < 2) $err['name'] = 'Please enter your name.';
    if (!$phone) $err['phone'] = 'Please enter a valid 10-digit mobile number.';
    if ($err) vh_respond(422, ['ok' => false, 'errors' => $err, 'error' => reset($err)]);
    $db->prepare('UPDATE customers SET name = ?, phone = ?, address = ?, area = ? WHERE id = ?')->execute([$name, '+91 ' . $phone, $address ?: null, $area ?: null, $c['id']]);
    vh_respond(200, ['ok' => true, 'customer' => vh_public_customer(vh_customer())]);
}

case 'password': {
    $cur = (string)($in['current'] ?? ''); $new = (string)($in['password'] ?? '');
    $st = $db->prepare('SELECT password_hash FROM customers WHERE id = ?'); $st->execute([$c['id']]);
    if (!password_verify($cur, (string)$st->fetchColumn())) { $fail(); vh_respond(422, ['ok' => false, 'errors' => ['current' => 'Current password is wrong.'], 'error' => 'Current password is wrong.']); }
    if (strlen($new) < 8) vh_respond(422, ['ok' => false, 'errors' => ['password' => 'New password must be at least 8 characters.'], 'error' => 'New password must be at least 8 characters.']);
    $db->prepare('UPDATE customers SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $c['id']]);
    session_regenerate_id(true);
    vh_respond(200, ['ok' => true]);
}

case 'orders': {
    $email = strtolower(trim((string)($c['email'] ?? '')));
    $phone = trim((string)($c['phone'] ?? ''));
    $st = $db->prepare('SELECT id, order_no, status, subtotal, discount, delivery_fee, total, coupon_code, payment_method, address, area, created_at FROM orders WHERE customer_id = ? OR (? <> \'\' AND LOWER(email) = ?) OR (? <> \'\' AND phone = ?) ORDER BY id DESC LIMIT 50');
    $st->execute([$c['id'], $email, $email, $phone, $phone]);
    $orders = $st->fetchAll();
    $it = $db->prepare('SELECT product_id, name, color, image, unit_price, qty, line_total FROM order_items WHERE order_id = ? ORDER BY id');
    foreach ($orders as &$o) {
        $it->execute([$o['id']]);
        $o['items'] = $it->fetchAll();
        $o['status_label'] = VH_ORDER_STATUSES[$o['status']] ?? $o['status'];
        unset($o['id']);
    }
    vh_respond(200, ['ok' => true, 'orders' => $orders]);
}

case 'coupons': {
    vh_respond(200, ['ok' => true, 'coupons' => vh_customer_coupons((int)$c['id'])]);
}

default:
    vh_respond(404, ['ok' => false, 'error' => 'Unknown action']);
}
