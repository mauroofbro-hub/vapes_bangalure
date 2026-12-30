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
    vh_respond(200, [
        'ok'           => true,
        'customer'     => $c ? vh_public_customer($c) : null,
        'sim_checkout' => vh_is_local_simulation(),
    ]);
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
    $newCid = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO customer_settings (customer_id, inapp_order_alerts, inapp_security_alerts, email_digest_sim, preferred_city, currency, updated_at) VALUES (?, 1, 1, 0, ?, ?, ?)')
       ->execute([$newCid, 'Bangalore', 'INR (₹)', vh_now()]);
    $db->prepare('INSERT INTO customer_notifications (customer_id, type, title, message, is_read, created_at) VALUES (?, ?, ?, ?, 0, ?)')
       ->execute([$newCid, 'security', 'Welcome to Vape House', 'Your account is active in the local database with bcrypt password hashing.', vh_now()]);
    session_regenerate_id(true);
    $_SESSION['customer_id'] = $newCid;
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
    if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']); }
    session_destroy();
    vh_respond(200, ['ok' => true]);
}
}

/* ---- everything below needs a logged-in customer ---- */
$c = vh_customer();
if (!$c) vh_respond(401, ['ok' => false, 'error' => 'Please log in.']);

function vh_db_addresses(PDO $db, array $c): array {
    $cid = (int)$c['id'];
    $st = $db->prepare('SELECT id, label, name, phone, address, area, pincode, is_default FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id ASC');
    $st->execute([$cid]);
    $rows = $st->fetchAll();
    if (!$rows && !empty($c['address'])) {
        $db->prepare('INSERT INTO customer_addresses (customer_id, label, name, phone, address, area, pincode, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
           ->execute([$cid, 'Primary', $c['name'], $c['phone'] ?? '', $c['address'], $c['area'] ?? '', '']);
        $st->execute([$cid]);
        $rows = $st->fetchAll();
    }
    return array_map(static fn(array $r): array => [
        'id'         => (string)$r['id'],
        'label'      => (string)$r['label'],
        'name'       => (string)$r['name'],
        'phone'      => (string)$r['phone'],
        'address'    => (string)$r['address'],
        'area'       => (string)$r['area'],
        'pincode'    => (string)($r['pincode'] ?? ''),
        'is_default' => (bool)$r['is_default'],
    ], $rows);
}

function vh_db_notifications(PDO $db, int $cid): array {
    $st = $db->prepare('SELECT id, type, title, message, is_read, created_at FROM customer_notifications WHERE customer_id = ? ORDER BY id DESC LIMIT 50');
    $st->execute([$cid]);
    return array_map(static fn(array $r): array => [
        'id'      => (string)$r['id'],
        'type'    => (string)$r['type'],
        'title'   => (string)$r['title'],
        'message' => (string)$r['message'],
        'time'    => (string)$r['created_at'],
        'read'    => (bool)$r['is_read'],
    ], $st->fetchAll());
}

function vh_db_settings(PDO $db, int $cid): array {
    $st = $db->prepare('SELECT inapp_order_alerts, inapp_security_alerts, email_digest_sim, preferred_city, currency FROM customer_settings WHERE customer_id = ?');
    $st->execute([$cid]);
    $row = $st->fetch();
    if (!$row) {
        $db->prepare('INSERT INTO customer_settings (customer_id, inapp_order_alerts, inapp_security_alerts, email_digest_sim, preferred_city, currency, updated_at) VALUES (?, 1, 1, 0, ?, ?, ?)')
           ->execute([$cid, 'Bangalore', 'INR (₹)', vh_now()]);
        return [
            'inapp_order_alerts'    => true,
            'inapp_security_alerts' => true,
            'email_digest_sim'      => false,
            'sms_alerts_disabled'   => true,
            'preferred_city'        => 'Bangalore',
            'currency'              => 'INR (₹)',
        ];
    }
    return [
        'inapp_order_alerts'    => (bool)$row['inapp_order_alerts'],
        'inapp_security_alerts' => (bool)$row['inapp_security_alerts'],
        'email_digest_sim'      => (bool)$row['email_digest_sim'],
        'sms_alerts_disabled'   => true,
        'preferred_city'        => (string)$row['preferred_city'],
        'currency'              => (string)$row['currency'],
    ];
}

switch ($action) {

case 'update': {
    $name = vh_clean($in['name'] ?? '', 120);
    $phone = vh_normalise_phone((string)($in['phone'] ?? ''));
    $hasAddressInput = array_key_exists('address', $in) || array_key_exists('area', $in);
    $address = $hasAddressInput ? vh_clean($in['address'] ?? '', 600) : (string)($c['address'] ?? '');
    $area = $hasAddressInput ? vh_clean($in['area'] ?? '', 120) : (string)($c['area'] ?? '');
    $err = [];
    if (mb_strlen($name) < 2) $err['name'] = 'Please enter your name.';
    if (!$phone) $err['phone'] = 'Please enter a valid 10-digit mobile number.';
    if ($err) vh_respond(422, ['ok' => false, 'errors' => $err, 'error' => reset($err)]);
    $formattedPhone = '+91 ' . $phone;
    if ($hasAddressInput) {
        $db->prepare('UPDATE customers SET name = ?, phone = ?, address = ?, area = ? WHERE id = ?')->execute([$name, $formattedPhone, $address ?: null, $area ?: null, $c['id']]);
        if ($address !== '') {
            $def = $db->prepare('SELECT id FROM customer_addresses WHERE customer_id = ? AND is_default = 1 ORDER BY id ASC LIMIT 1');
            $def->execute([$c['id']]);
            $defId = $def->fetchColumn();
            if ($defId) {
                $db->prepare('UPDATE customer_addresses SET name = ?, phone = ?, address = ?, area = ?, updated_at = ? WHERE id = ?')
                   ->execute([$name, $formattedPhone, $address, $area, vh_now(), $defId]);
            } else {
                $cnt = $db->prepare('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?');
                $cnt->execute([$c['id']]);
                if ((int)$cnt->fetchColumn() === 0) {
                    $db->prepare('INSERT INTO customer_addresses (customer_id, label, name, phone, address, area, pincode, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
                       ->execute([$c['id'], 'Primary', $name, $formattedPhone, $address, $area, '']);
                }
            }
        }
    } else {
        $db->prepare('UPDATE customers SET name = ?, phone = ? WHERE id = ?')->execute([$name, $formattedPhone, $c['id']]);
    }
    vh_respond(200, ['ok' => true, 'customer' => vh_public_customer(vh_customer())]);
}

case 'password': {
    $cur = (string)($in['current'] ?? ''); $new = (string)($in['password'] ?? '');
    $st = $db->prepare('SELECT password_hash FROM customers WHERE id = ?'); $st->execute([$c['id']]);
    if (!password_verify($cur, (string)$st->fetchColumn())) { $fail(); vh_respond(422, ['ok' => false, 'errors' => ['current' => 'Current password is wrong.'], 'error' => 'Current password is wrong.']); }
    if (strlen($new) < 8) vh_respond(422, ['ok' => false, 'errors' => ['password' => 'New password must be at least 8 characters.'], 'error' => 'New password must be at least 8 characters.']);
    $db->prepare('UPDATE customers SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $c['id']]);
    $db->prepare('INSERT INTO customer_notifications (customer_id, type, title, message, is_read, created_at) VALUES (?, ?, ?, ?, 0, ?)')
       ->execute([$c['id'], 'security', 'Password changed', 'Your account password hash was updated in the database.', vh_now()]);
    session_regenerate_id(true);
    vh_respond(200, ['ok' => true]);
}

case 'orders': {
    $email = strtolower(trim((string)($c['email'] ?? '')));
    $phone = trim((string)($c['phone'] ?? ''));
    $st = $db->prepare('SELECT id, order_no, status, subtotal, discount, delivery_fee, total, coupon_code, payment_method, address, area, is_simulated, created_at, updated_at FROM orders WHERE customer_id = ? OR (? <> \'\' AND LOWER(email) = ?) OR (? <> \'\' AND phone = ?) ORDER BY id DESC LIMIT 50');
    $st->execute([$c['id'], $email, $email, $phone, $phone]);
    $orders = $st->fetchAll();
    $it = $db->prepare('SELECT product_id, name, color, image, unit_price, qty, line_total FROM order_items WHERE order_id = ? ORDER BY id');
    $etaMap = [
        'new'              => 'Pending admin confirmation',
        'confirmed'        => 'Confirmed · Staging dispatch',
        'out_for_delivery' => 'Out for delivery · ~25 mins',
        'delivered'        => 'Delivered',
        'cancelled'        => 'Cancelled',
    ];
    $noteMap = [
        'new'              => 'Order stored in database; awaiting store admin confirmation.',
        'confirmed'        => 'Confirmed in Admin dashboard and queued for dispatch.',
        'out_for_delivery' => 'Status synced with Admin: courier out for delivery.',
        'delivered'        => 'Marked delivered in Admin dashboard.',
        'cancelled'        => 'Order marked cancelled in Admin dashboard.',
    ];
    foreach ($orders as &$o) {
        $it->execute([$o['id']]);
        $o['items'] = $it->fetchAll();
        $o['status_label'] = VH_ORDER_STATUSES[$o['status']] ?? $o['status'];
        $simPrefix = !empty($o['is_simulated']) ? 'Simulated · ' : '';
        $o['eta'] = $simPrefix . ($etaMap[$o['status']] ?? $o['status_label']);
        $o['tracking_note'] = ($noteMap[$o['status']] ?? '') . (!empty($o['is_simulated']) ? ' (No real payment or delivery executed.)' : '');
        $o['simulated'] = !empty($o['is_simulated']);
        unset($o['id'], $o['is_simulated']);
    }
    vh_respond(200, ['ok' => true, 'orders' => $orders]);
}

case 'coupons': {
    vh_respond(200, ['ok' => true, 'coupons' => vh_customer_coupons((int)$c['id'])]);
}

case 'addresses': {
    $cid = (int)$c['id'];
    $op = (string)($in['op'] ?? 'list');
    if ($op === 'add') {
        $label = vh_clean($in['label'] ?? 'Other', 40) ?: 'Other';
        $name = vh_clean($in['name'] ?? $c['name'], 120);
        $phone = vh_normalise_phone((string)($in['phone'] ?? ''));
        $address = vh_clean($in['address'] ?? '', 600);
        $area = vh_clean($in['area'] ?? '', 120);
        $pincode = preg_replace('/\D+/', '', (string)($in['pincode'] ?? ''));
        $err = [];
        if (mb_strlen($name) < 2) $err['name'] = 'Recipient name is required.';
        if (!$phone) $err['phone'] = 'Valid 10-digit mobile number required.';
        if (mb_strlen($address) < 6) $err['address'] = 'Enter street/building details.';
        if (mb_strlen($area) < 2) $err['area'] = 'Enter area / locality.';
        if ($err) vh_respond(422, ['ok' => false, 'errors' => $err, 'error' => reset($err)]);
        $existing = vh_db_addresses($db, $c);
        $makeDefault = !empty($in['is_default']) || empty($existing);
        if ($makeDefault) {
            $db->prepare('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?')->execute([$cid]);
            $db->prepare('UPDATE customers SET address = ?, area = ? WHERE id = ?')->execute([$address, $area, $cid]);
        }
        $db->prepare('INSERT INTO customer_addresses (customer_id, label, name, phone, address, area, pincode, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
           ->execute([$cid, $label, $name, '+91 ' . $phone, $address, $area, substr($pincode, 0, 6), $makeDefault ? 1 : 0]);
    } elseif ($op === 'default') {
        $aid = (int)($in['id'] ?? 0);
        $chk = $db->prepare('SELECT id, address, area FROM customer_addresses WHERE id = ? AND customer_id = ?');
        $chk->execute([$aid, $cid]);
        if ($row = $chk->fetch()) {
            $db->prepare('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?')->execute([$cid]);
            $db->prepare('UPDATE customer_addresses SET is_default = 1, updated_at = ? WHERE id = ? AND customer_id = ?')->execute([vh_now(), $aid, $cid]);
            $db->prepare('UPDATE customers SET address = ?, area = ? WHERE id = ?')->execute([$row['address'], $row['area'], $cid]);
        }
    } elseif ($op === 'delete') {
        $aid = (int)($in['id'] ?? 0);
        $chk = $db->prepare('SELECT is_default FROM customer_addresses WHERE id = ? AND customer_id = ?');
        $chk->execute([$aid, $cid]);
        $wasDef = (bool)$chk->fetchColumn();
        $db->prepare('DELETE FROM customer_addresses WHERE id = ? AND customer_id = ?')->execute([$aid, $cid]);
        if ($wasDef) {
            $next = $db->prepare('SELECT id, address, area FROM customer_addresses WHERE customer_id = ? ORDER BY id ASC LIMIT 1');
            $next->execute([$cid]);
            if ($nr = $next->fetch()) {
                $db->prepare('UPDATE customer_addresses SET is_default = 1 WHERE id = ?')->execute([$nr['id']]);
                $db->prepare('UPDATE customers SET address = ?, area = ? WHERE id = ?')->execute([$nr['address'], $nr['area'], $cid]);
            }
        }
    }
    $freshCustomer = vh_customer() ?: $c;
    vh_respond(200, [
        'ok'        => true,
        'addresses' => vh_db_addresses($db, $freshCustomer),
        'customer'  => vh_public_customer($freshCustomer),
    ]);
}

case 'notifications': {
    $cid = (int)$c['id'];
    $op = (string)($in['op'] ?? 'list');
    if ($op === 'read_all') {
        $db->prepare('UPDATE customer_notifications SET is_read = 1 WHERE customer_id = ?')->execute([$cid]);
    } elseif ($op === 'read') {
        $nid = (int)($in['id'] ?? 0);
        $db->prepare('UPDATE customer_notifications SET is_read = 1 WHERE id = ? AND customer_id = ?')->execute([$nid, $cid]);
    }
    vh_respond(200, ['ok' => true, 'notifications' => vh_db_notifications($db, $cid)]);
}

case 'settings': {
    $cid = (int)$c['id'];
    $op = (string)($in['op'] ?? 'get');
    vh_db_settings($db, $cid);
    if ($op === 'save') {
        $city = vh_clean($in['preferred_city'] ?? 'Bangalore', 60) ?: 'Bangalore';
        $db->prepare('UPDATE customer_settings SET inapp_order_alerts = ?, inapp_security_alerts = ?, email_digest_sim = ?, preferred_city = ?, updated_at = ? WHERE customer_id = ?')
           ->execute([!empty($in['inapp_order_alerts']) ? 1 : 0, !empty($in['inapp_security_alerts']) ? 1 : 0, !empty($in['email_digest_sim']) ? 1 : 0, $city, vh_now(), $cid]);
    }
    vh_respond(200, ['ok' => true, 'settings' => vh_db_settings($db, $cid)]);
}

default:
    vh_respond(404, ['ok' => false, 'error' => 'Unknown action']);
}
