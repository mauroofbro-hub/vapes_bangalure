<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE — customer accounts (shop login) + coupon rules
   Customer sessions are completely separate from the admin login.
   ------------------------------------------------------------------------- */
declare(strict_types=1);
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }

function vh_customer_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('vh_customer');
    session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
}

/** The logged-in customer (fresh from the database) or null. */
function vh_customer(): ?array {
    if (empty($_SESSION['customer_id'])) return null;
    $st = vh_pdo()->prepare("SELECT id, name, email, phone, address, area, status, created_at FROM customers WHERE id = ?");
    $st->execute([(int)$_SESSION['customer_id']]);
    $c = $st->fetch();
    if (!$c || $c['status'] !== 'active') { unset($_SESSION['customer_id']); return null; }
    return $c;
}

function vh_public_customer(array $c): array {
    return ['name' => $c['name'], 'email' => $c['email'], 'phone' => $c['phone'] ?? '', 'address' => $c['address'] ?? '', 'area' => $c['area'] ?? '', 'since' => $c['created_at']];
}

function vh_normalise_phone(string $in): ?string {
    $d = preg_replace('/\D+/', '', $in);
    if (strlen($d) === 12 && str_starts_with($d, '91')) $d = substr($d, 2);
    if (strlen($d) === 11 && str_starts_with($d, '0')) $d = substr($d, 1);
    return preg_match('/^[6-9]\d{9}$/', $d) ? $d : null;
}

/* =========================================================================
   COUPONS
   ========================================================================= */
function vh_coupon_label(array $c): string {
    $off = $c['type'] === 'fixed' ? '₹' . number_format((int)$c['value']) . ' off' : (int)$c['value'] . '% off';
    if ($c['type'] === 'percent' && $c['max_discount']) $off .= ' (up to ₹' . number_format((int)$c['max_discount']) . ')';
    if ((int)$c['min_order'] > 0) $off .= ' on orders over ₹' . number_format((int)$c['min_order']);
    return $off;
}

/**
 * Check a coupon for a cart. Returns ['ok'=>true,'coupon'=>row,'discount'=>int,'label'=>str]
 * or ['ok'=>false,'error'=>message].
 */
function vh_coupon_quote(string $code, int $subtotal, ?array $customer, string $phoneDigits = ''): array {
    $db = vh_pdo();
    $code = strtoupper(trim($code));
    if ($code === '') return ['ok' => false, 'error' => 'Enter a coupon code.'];
    $st = $db->prepare('SELECT * FROM coupons WHERE code = ?');
    $st->execute([$code]);
    $c = $st->fetch();
    $bad = ['ok' => false, 'error' => 'This coupon code isn’t valid.'];
    if (!$c || !(int)$c['active']) return $bad;
    $today = date('Y-m-d');
    if ($c['starts_at'] && substr((string)$c['starts_at'], 0, 10) > $today) return ['ok' => false, 'error' => 'This coupon isn’t active yet.'];
    if ($c['expires_at'] && substr((string)$c['expires_at'], 0, 10) < $today) return ['ok' => false, 'error' => 'This coupon has expired.'];

    if ($c['customer_id']) {
        if (!$customer) return ['ok' => false, 'error' => 'Please log in to use this coupon — it’s linked to your account.'];
        if ((int)$customer['id'] !== (int)$c['customer_id']) return $bad;
    }
    if ($subtotal < (int)$c['min_order']) {
        return ['ok' => false, 'error' => 'Add ₹' . number_format((int)$c['min_order'] - $subtotal) . ' more to use this coupon (minimum order ₹' . number_format((int)$c['min_order']) . ').'];
    }

    // usage counts ignore cancelled orders
    $used = $db->prepare("SELECT COUNT(*) FROM coupon_redemptions r JOIN orders o ON o.id = r.order_id WHERE r.coupon_id = ? AND o.status <> 'cancelled'");
    $used->execute([$c['id']]);
    if ($c['usage_limit'] !== null && (int)$used->fetchColumn() >= (int)$c['usage_limit']) return ['ok' => false, 'error' => 'This coupon has been fully used.'];

    $cid = $customer ? (int)$customer['id'] : 0;
    $phone = $phoneDigits !== '' ? '+91 ' . $phoneDigits : '';
    if ($c['per_customer_limit'] !== null && ($cid || $phone !== '')) {
        $mine = $db->prepare("SELECT COUNT(*) FROM coupon_redemptions r JOIN orders o ON o.id = r.order_id WHERE r.coupon_id = ? AND o.status <> 'cancelled' AND (r.customer_id = ? OR (r.phone IS NOT NULL AND r.phone = ?))");
        $mine->execute([$c['id'], $cid ?: -1, $phone ?: '-']);
        if ((int)$mine->fetchColumn() >= (int)$c['per_customer_limit']) return ['ok' => false, 'error' => 'You’ve already used this coupon.'];
    }
    if ((int)$c['first_order_only']) {
        if (!$cid && $phone === '') return ['ok' => false, 'error' => 'This coupon is for first orders — enter your mobile number first.'];
        $prev = $db->prepare("SELECT COUNT(*) FROM orders WHERE status <> 'cancelled' AND (customer_id = ? OR phone = ?)");
        $prev->execute([$cid ?: -1, $phone ?: '-']);
        if ((int)$prev->fetchColumn() > 0) return ['ok' => false, 'error' => 'This coupon is only for your first order.'];
    }

    if ($c['type'] === 'fixed') $discount = min((int)$c['value'], $subtotal);
    else {
        $discount = (int)floor($subtotal * (int)$c['value'] / 100);
        if ($c['max_discount']) $discount = min($discount, (int)$c['max_discount']);
    }
    if ($discount <= 0) return $bad;
    return ['ok' => true, 'coupon' => $c, 'discount' => $discount, 'label' => vh_coupon_label($c)];
}

/** Coupons a customer can see in their account (assigned to them + public, active, not expired). */
function vh_customer_coupons(int $customerId): array {
    $today = date('Y-m-d');
    $st = vh_pdo()->prepare('SELECT * FROM coupons WHERE active = 1 AND (customer_id = ? OR customer_id IS NULL) ORDER BY customer_id DESC, id DESC LIMIT 30');
    $st->execute([$customerId]);
    $out = [];
    foreach ($st->fetchAll() as $c) {
        if ($c['expires_at'] && substr((string)$c['expires_at'], 0, 10) < $today) continue;
        if ($c['starts_at'] && substr((string)$c['starts_at'], 0, 10) > $today) continue;
        // only show public coupons that have a description (so internal codes stay private)
        if (!$c['customer_id'] && trim((string)$c['description']) === '') continue;
        $out[] = ['code' => $c['code'], 'label' => vh_coupon_label($c), 'description' => $c['description'] ?? '', 'personal' => (bool)$c['customer_id'], 'expires' => $c['expires_at'] ? substr((string)$c['expires_at'], 0, 10) : null];
    }
    return $out;
}
