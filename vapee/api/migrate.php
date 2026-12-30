<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE — CLI Database Migration & Local Dev Seeder
   Usage:
     php vapee/api/migrate.php          # run schema migrations & non-destructive product/blog import
     php vapee/api/migrate.php --seed   # also seed isolated local dev test admin, customer, coupon & simulated orders
   NEVER executable via HTTP.
   ------------------------------------------------------------------------- */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

$root = dirname(__DIR__, 2);

// Load .env.local automatically when invoked from CLI unless already set
$envFile = $root . DIRECTORY_SEPARATOR . '.env.local';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if ($k === '') continue;
        if (preg_match('/^(["\'])(.*)\1$/', $v, $m)) $v = $m[2];
        if (getenv($k) === false || getenv($k) === '') {
            putenv("$k=$v");
            $_SERVER[$k] = $v;
            $_ENV[$k] = $v;
        }
    }
}

if (getenv('VH_CONFIG') === false || getenv('VH_CONFIG') === '') {
    $localCfg = __DIR__ . DIRECTORY_SEPARATOR . 'config.local.php';
    if (is_file($localCfg)) {
        putenv('VH_CONFIG=' . $localCfg);
        $_SERVER['VH_CONFIG'] = $localCfg;
    }
}

require_once __DIR__ . '/../admin/lib/bootstrap.php';

$db = vh_pdo();
vh_seed_store();

$cfg = vh_cfg();
$dbPathStr = (string)($cfg['db_path'] ?? '');
if ($dbPathStr !== '' && str_contains(str_replace('\\', '/', $dbPathStr), '.local-db/vapehouse-dev.sqlite')) {
    vh_write_products_file();
    vh_write_site_config();
}

// Ensure contact & newsletter tables also exist on SQLite via shared migration helper
if (vh_is_sqlite()) {
    $db->exec("CREATE TABLE IF NOT EXISTS contact_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, phone TEXT, subject TEXT, message TEXT, page TEXT, ip_hash TEXT, status TEXT DEFAULT 'new', created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS newsletter_subscribers (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE, source TEXT, ip_hash TEXT, subscribed INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
}

$productCount = (int)$db->query('SELECT COUNT(*) FROM products')->fetchColumn();
$blogCount = (int)$db->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn();
$migrations = $db->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);

fwrite(STDOUT, "[OK] Database ready (" . $db->getAttribute(PDO::ATTR_DRIVER_NAME) . ")\n");
fwrite(STDOUT, "     Applied migrations: " . implode(', ', $migrations) . "\n");
fwrite(STDOUT, "     Catalog imported (non-destructive): $productCount products, $blogCount blog articles\n");

$doSeed = in_array('--seed', $argv ?? [], true);
if (!$doSeed) {
    exit(0);
}

$cfg = vh_cfg();
if (($cfg['app_env'] ?? '') !== 'development' || empty($cfg['simulate_transactions'])) {
    fwrite(STDERR, "[ABORT] --seed is restricted to local development environment with simulate_transactions enabled.\n");
    exit(1);
}

$now = vh_now();

// 1. Admin test account (only if admin_users is empty)
if ((int)$db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() === 0) {
    $db->prepare('INSERT INTO admin_users (username, password_hash, created_at) VALUES (?, ?, ?)')
       ->execute(['localadmin', password_hash('AdminTest#2026!', PASSWORD_DEFAULT), $now]);
    fwrite(STDOUT, "[SEED] Admin user created: username=localadmin\n");
}

// 2. Local persistent test customer account
$testEmail = 'test.buyer@vapehouse.local';
$st = $db->prepare('SELECT id FROM customers WHERE email = ?');
$st->execute([$testEmail]);
$custId = (int)$st->fetchColumn();

if (!$custId) {
    $db->prepare('INSERT INTO customers (name, email, phone, address, area, password_hash, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
       ->execute([
           'Rohan Nair',
           $testEmail,
           '+91 98450 11223',
           'Flat 302, Cedar Park, 12th Main, Indiranagar',
           'Indiranagar',
           password_hash('BuyerPass#2026!', PASSWORD_DEFAULT),
           'active',
           $now,
       ]);
    $custId = (int)$db->lastInsertId();
    fwrite(STDOUT, "[SEED] Customer created: email=$testEmail\n");
}

if ((int)$db->query("SELECT COUNT(*) FROM customer_addresses WHERE customer_id = $custId")->fetchColumn() === 0) {
    $insAddr = $db->prepare('INSERT INTO customer_addresses (customer_id, label, name, phone, address, area, pincode, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $insAddr->execute([$custId, 'Home', 'Rohan Nair', '+91 98450 11223', 'Flat 302, Cedar Park, 12th Main', 'Indiranagar', '560038', 1]);
    $insAddr->execute([$custId, 'Office', 'Rohan Nair', '+91 98450 11223', 'Tower B, Embassy GolfLinks, Domlur', 'Domlur', '560071', 0]);
    fwrite(STDOUT, "[SEED] Customer saved addresses seeded (2)\n");
}

if ((int)$db->query("SELECT COUNT(*) FROM customer_settings WHERE customer_id = $custId")->fetchColumn() === 0) {
    $db->prepare('INSERT INTO customer_settings (customer_id, inapp_order_alerts, inapp_security_alerts, email_digest_sim, preferred_city, currency) VALUES (?, 1, 1, 0, ?, ?)')
       ->execute([$custId, 'Bangalore', 'INR (₹)']);
}

if ((int)$db->query("SELECT COUNT(*) FROM customer_notifications WHERE customer_id = $custId")->fetchColumn() === 0) {
    $insNotif = $db->prepare('INSERT INTO customer_notifications (customer_id, type, title, message, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?)');
    $insNotif->execute([$custId, 'order', 'Order #VHLOCAL1002 is Out for delivery', 'Simulated delivery status synced from local Admin dashboard.', 0, $now]);
    $insNotif->execute([$custId, 'security', 'Local Test Account Ready', 'Stored persistently in isolated local SQLite DB with bcrypt password hashing.', 1, $now]);
}

// 3. Public local coupon for testing checkout
$chkCoupon = $db->prepare("SELECT id FROM coupons WHERE code = 'LOCAL10'");
$chkCoupon->execute();
if (!$chkCoupon->fetchColumn()) {
    $db->prepare("INSERT INTO coupons (code, description, type, value, min_order, max_discount, per_customer_limit, active) VALUES ('LOCAL10', '10% off test orders over ₹1,000', 'percent', 10, 1000, 500, 5, 1)")
       ->execute();
    fwrite(STDOUT, "[SEED] Coupon created: LOCAL10\n");
}

// 4. Two initial simulated orders linked to test customer + existing real products (so Admin <-> Account sync works out of the box)
$prodRows = $db->query("SELECT id, published_data FROM products WHERE status = 'published' AND listed = 1 AND published_data IS NOT NULL ORDER BY sort_order, id LIMIT 2")->fetchAll();
if ($prodRows && (int)$db->query("SELECT COUNT(*) FROM orders WHERE order_no IN ('VHLOCAL1001', 'VHLOCAL1002')")->fetchColumn() === 0) {
    $p1 = json_decode((string)$prodRows[0]['published_data'], true);
    $p2 = json_decode((string)($prodRows[1]['published_data'] ?? $prodRows[0]['published_data']), true);

    $seedOrders = [
        ['order_no' => 'VHLOCAL1001', 'status' => 'delivered',        'p' => $p1, 'date' => gmdate('Y-m-d H:i:s', time() - 86400 * 3)],
        ['order_no' => 'VHLOCAL1002', 'status' => 'out_for_delivery', 'p' => $p2, 'date' => gmdate('Y-m-d H:i:s', time() - 3600 * 2)],
    ];

    foreach ($seedOrders as $so) {
        $prod = $so['p'];
        if (!$prod) continue;
        $price = (int)($prod['price'] ?? 1500);
        $db->prepare('INSERT INTO orders (order_no, customer_name, phone, email, address, area, notes, payment_method, subtotal, delivery_fee, total, status, admin_note, customer_id, is_simulated, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, 1, ?, ?)')
           ->execute([
               $so['order_no'], 'Rohan Nair', '+91 98450 11223', $testEmail,
               'Flat 302, Cedar Park, 12th Main, Indiranagar', 'Indiranagar',
               'Simulated test order (no payment/delivery)', 'Cash on delivery',
               $price, $price, $so['status'], 'Seeded local test order', $custId, $so['date'], $so['date'],
           ]);
        $oid = (int)$db->lastInsertId();
        $db->prepare('INSERT INTO order_items (order_id, product_id, name, color, image, unit_price, qty, line_total) VALUES (?, ?, ?, ?, ?, ?, 1, ?)')
           ->execute([$oid, $prod['id'], $prod['name'], $prod['colours'][0]['name'] ?? null, $prod['image'] ?? '', $price, $price]);
    }
    fwrite(STDOUT, "[SEED] Simulated orders seeded: VHLOCAL1001 (delivered), VHLOCAL1002 (out_for_delivery)\n");
}

fwrite(STDOUT, "[DONE] Local database migration & seed complete.\n");
