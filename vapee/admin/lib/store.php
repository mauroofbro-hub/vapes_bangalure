<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE CMS — products, blog articles & orders storage
   The live site keeps reading js/products-data.js and js/blog-data.js;
   Publish regenerates those files from the database.
   ------------------------------------------------------------------------- */
declare(strict_types=1);
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }

const VH_CATEGORIES = [
    'disposable'  => 'Disposable Vapes',
    'reusable'    => 'Reusable Kits',
    'salts'       => 'Nicotine Salts',
    'pods'        => 'Pods',
    'accessories' => 'Accessories',
    'bundles'     => 'Bundle Deals',
];
const VH_BLOG_CATEGORIES = [
    'guides'   => 'Vaping Guides',
    'insights' => 'Product Insights',
    'tips'     => 'Tips & Maintenance',
    'updates'  => 'Industry Updates',
];
const VH_ORDER_STATUSES = [
    'new'              => 'New',
    'confirmed'        => 'Confirmed',
    'out_for_delivery' => 'Out for delivery',
    'delivered'        => 'Delivered',
    'cancelled'        => 'Cancelled',
];

/* ---------- tables ---------- */
/** Add a column to an existing table if it isn't there yet (for upgrades). */
function vh_ensure_column(PDO $db, string $table, string $col, string $mysqlDef, string $sqliteDef): void {
    if (vh_is_sqlite()) {
        $cols = array_column($db->query("PRAGMA table_info($table)")->fetchAll(), 'name');
        if (!in_array($col, $cols, true)) $db->exec("ALTER TABLE $table ADD COLUMN $col $sqliteDef");
    } else {
        $st = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $st->execute([$table, $col]);
        if (!(int)$st->fetchColumn()) $db->exec("ALTER TABLE $table ADD COLUMN $col $mysqlDef");
    }
}

function vh_record_migration(PDO $db, string $version): void {
    $now = gmdate('Y-m-d H:i:s');
    if (vh_is_sqlite()) {
        $db->prepare('INSERT OR IGNORE INTO schema_migrations (version, applied_at) VALUES (?, ?)')->execute([$version, $now]);
    } else {
        $db->prepare('INSERT IGNORE INTO schema_migrations (version, applied_at) VALUES (?, ?)')->execute([$version, $now]);
    }
}

function vh_store_migrate(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    vh_store_migrate_base($db);
    if (vh_is_sqlite()) {
        $db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version TEXT PRIMARY KEY, applied_at TEXT NOT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS customers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT UNIQUE NOT NULL, phone TEXT NULL, address TEXT NULL, area TEXT NULL, password_hash TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'active\', created_at TEXT DEFAULT CURRENT_TIMESTAMP, last_login_at TEXT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS customer_addresses (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, label TEXT NOT NULL DEFAULT \'Home\', name TEXT NOT NULL, phone TEXT NOT NULL, address TEXT NOT NULL, area TEXT NOT NULL, pincode TEXT NULL, is_default INTEGER NOT NULL DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE IF NOT EXISTS customer_notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, type TEXT NOT NULL DEFAULT \'order\', title TEXT NOT NULL, message TEXT NOT NULL, is_read INTEGER NOT NULL DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE IF NOT EXISTS customer_settings (customer_id INTEGER PRIMARY KEY, inapp_order_alerts INTEGER NOT NULL DEFAULT 1, inapp_security_alerts INTEGER NOT NULL DEFAULT 1, email_digest_sim INTEGER NOT NULL DEFAULT 0, preferred_city TEXT NOT NULL DEFAULT \'Bangalore\', currency TEXT NOT NULL DEFAULT \'INR (₹)\', updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE IF NOT EXISTS coupons (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE NOT NULL, description TEXT NULL, type TEXT NOT NULL DEFAULT \'percent\', value INTEGER NOT NULL, min_order INTEGER NOT NULL DEFAULT 0, max_discount INTEGER NULL, starts_at TEXT NULL, expires_at TEXT NULL, usage_limit INTEGER NULL, per_customer_limit INTEGER NULL DEFAULT 1, customer_id INTEGER NULL, first_order_only INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE IF NOT EXISTS coupon_redemptions (id INTEGER PRIMARY KEY AUTOINCREMENT, coupon_id INTEGER NOT NULL, order_id INTEGER NOT NULL, customer_id INTEGER NULL, phone TEXT NULL, discount INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS categories (slug TEXT PRIMARY KEY, name TEXT NOT NULL, description TEXT NULL, image TEXT NULL, sort_order INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1, updated_at TEXT NOT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS brands (slug TEXT PRIMARY KEY, name TEXT UNIQUE NOT NULL, description TEXT NULL, image TEXT NULL, sort_order INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1, updated_at TEXT NOT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS faqs (id INTEGER PRIMARY KEY AUTOINCREMENT, question TEXT NOT NULL, answer TEXT NOT NULL, category TEXT NOT NULL DEFAULT \'General\', sort_order INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1, updated_at TEXT NOT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS media_items (path TEXT PRIMARY KEY, filename TEXT NOT NULL, folder TEXT NOT NULL DEFAULT \'uploads\', mime TEXT NULL, size_bytes INTEGER NOT NULL DEFAULT 0, width INTEGER NOT NULL DEFAULT 0, height INTEGER NOT NULL DEFAULT 0, alt_text TEXT NULL, updated_at TEXT NOT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS seo_meta (page_id TEXT PRIMARY KEY, meta_title TEXT NULL, meta_description TEXT NULL, canonical_url TEXT NULL, og_title TEXT NULL, og_description TEXT NULL, og_image TEXT NULL, robots TEXT NOT NULL DEFAULT \'index, follow\', updated_at TEXT NOT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS page_sections (page_id TEXT NOT NULL, section_key TEXT NOT NULL, visible INTEGER NOT NULL DEFAULT 1, sort_order INTEGER NOT NULL DEFAULT 0, layout_json TEXT NULL, updated_at TEXT NOT NULL, PRIMARY KEY (page_id, section_key))');
        $db->exec('CREATE INDEX IF NOT EXISTS idx_ca_customer ON customer_addresses(customer_id)');
        $db->exec('CREATE INDEX IF NOT EXISTS idx_cn_customer ON customer_notifications(customer_id)');
    } else {
        $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $db->exec("CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(80) NOT NULL, applied_at DATETIME NOT NULL, PRIMARY KEY (version)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS customers (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(40) NULL, address TEXT NULL, area VARCHAR(120) NULL, password_hash VARCHAR(255) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, last_login_at DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY uq_email (email)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS customer_addresses (id INT UNSIGNED NOT NULL AUTO_INCREMENT, customer_id INT UNSIGNED NOT NULL, label VARCHAR(40) NOT NULL DEFAULT 'Home', name VARCHAR(120) NOT NULL, phone VARCHAR(40) NOT NULL, address TEXT NOT NULL, area VARCHAR(120) NOT NULL, pincode VARCHAR(16) NULL, is_default TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_ca_customer (customer_id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS customer_notifications (id INT UNSIGNED NOT NULL AUTO_INCREMENT, customer_id INT UNSIGNED NOT NULL, type VARCHAR(30) NOT NULL DEFAULT 'order', title VARCHAR(190) NOT NULL, message TEXT NOT NULL, is_read TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_cn_customer (customer_id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS customer_settings (customer_id INT UNSIGNED NOT NULL, inapp_order_alerts TINYINT(1) NOT NULL DEFAULT 1, inapp_security_alerts TINYINT(1) NOT NULL DEFAULT 1, email_digest_sim TINYINT(1) NOT NULL DEFAULT 0, preferred_city VARCHAR(60) NOT NULL DEFAULT 'Bangalore', currency VARCHAR(20) NOT NULL DEFAULT 'INR (₹)', updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (customer_id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS coupons (id INT UNSIGNED NOT NULL AUTO_INCREMENT, code VARCHAR(40) NOT NULL, description VARCHAR(200) NULL, type VARCHAR(10) NOT NULL DEFAULT 'percent', value INT NOT NULL, min_order INT NOT NULL DEFAULT 0, max_discount INT NULL, starts_at DATE NULL, expires_at DATE NULL, usage_limit INT NULL, per_customer_limit INT NULL DEFAULT 1, customer_id INT UNSIGNED NULL, first_order_only TINYINT(1) NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), UNIQUE KEY uq_code (code), KEY idx_customer (customer_id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS coupon_redemptions (id INT UNSIGNED NOT NULL AUTO_INCREMENT, coupon_id INT UNSIGNED NOT NULL, order_id INT UNSIGNED NOT NULL, customer_id INT UNSIGNED NULL, phone VARCHAR(40) NULL, discount INT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_coupon (coupon_id), KEY idx_customer (customer_id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS settings (k VARCHAR(60) NOT NULL, v TEXT NULL, PRIMARY KEY (k)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS categories (slug VARCHAR(60) NOT NULL, name VARCHAR(100) NOT NULL, description TEXT NULL, image VARCHAR(300) NULL, sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, updated_at DATETIME NOT NULL, PRIMARY KEY (slug)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS brands (slug VARCHAR(60) NOT NULL, name VARCHAR(100) NOT NULL, description TEXT NULL, image VARCHAR(300) NULL, sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, updated_at DATETIME NOT NULL, PRIMARY KEY (slug), UNIQUE KEY uq_brand_name (name)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS faqs (id INT UNSIGNED NOT NULL AUTO_INCREMENT, question VARCHAR(300) NOT NULL, answer TEXT NOT NULL, category VARCHAR(60) NOT NULL DEFAULT 'General', sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, updated_at DATETIME NOT NULL, PRIMARY KEY (id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS media_items (path VARCHAR(300) NOT NULL, filename VARCHAR(190) NOT NULL, folder VARCHAR(60) NOT NULL DEFAULT 'uploads', mime VARCHAR(60) NULL, size_bytes INT UNSIGNED NOT NULL DEFAULT 0, width INT UNSIGNED NOT NULL DEFAULT 0, height INT UNSIGNED NOT NULL DEFAULT 0, alt_text VARCHAR(240) NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (path)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS seo_meta (page_id VARCHAR(60) NOT NULL, meta_title VARCHAR(180) NULL, meta_description VARCHAR(320) NULL, canonical_url VARCHAR(300) NULL, og_title VARCHAR(180) NULL, og_description VARCHAR(320) NULL, og_image VARCHAR(300) NULL, robots VARCHAR(60) NOT NULL DEFAULT 'index, follow', updated_at DATETIME NOT NULL, PRIMARY KEY (page_id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS page_sections (page_id VARCHAR(60) NOT NULL, section_key VARCHAR(80) NOT NULL, visible TINYINT(1) NOT NULL DEFAULT 1, sort_order INT NOT NULL DEFAULT 0, layout_json TEXT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (page_id, section_key)) $t");
    }
    // orders: link to customer + coupon + simulation flag
    vh_ensure_column($db, 'orders', 'customer_id', 'INT UNSIGNED NULL', 'INTEGER NULL');
    vh_ensure_column($db, 'orders', 'coupon_code', 'VARCHAR(40) NULL', 'TEXT NULL');
    vh_ensure_column($db, 'orders', 'discount', 'INT NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0');
    vh_ensure_column($db, 'orders', 'is_simulated', 'TINYINT(1) NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0');
    if (vh_is_sqlite()) {
        $db->exec('CREATE INDEX IF NOT EXISTS idx_orders_customer ON orders(customer_id)');
    }

    vh_record_migration($db, '20261201_01_core_store');
    vh_record_migration($db, '20261202_02_customer_profile_sync');
    vh_repair_catalog_consistency($db);
}

/** One-time idempotent repair of catalog brand/image mismatches while preserving all admin uploads. */
function vh_repair_catalog_consistency(PDO $db): void {
    $chk = $db->prepare("SELECT 1 FROM schema_migrations WHERE version = '20261202_03_catalog_consistency'");
    $chk->execute();
    if ($chk->fetchColumn()) return;

    $brandFixes = [
        'caliburn-g3-lite'   => 'Elf Bar', // ELFBAR MoonNight 40000 had legacy template brand 'Caliburn'
        'elf-bar-ep8000'     => 'Elf Bar', // Elf Bar EP8000 specs state Elf Bar
        'sikary-zero-30000'  => 'Sikary',  // Sikary ZERO 30000 specs state Sikary
    ];

    foreach ($db->query('SELECT id, data, published_data FROM products')->fetchAll() as $r) {
        $changed = false;
        foreach (['data', 'published_data'] as $col) {
            if (empty($r[$col])) continue;
            $d = json_decode($r[$col], true);
            if (!is_array($d)) continue;
            if (isset($brandFixes[$r['id']]) && ($d['brand'] ?? '') !== $brandFixes[$r['id']]) {
                $d['brand'] = $brandFixes[$r['id']];
                $changed = true;
            }
            if (!empty($d['image']) && !preg_match('#^(?:https?:)?/#', (string)$d['image'])) {
                $d['image'] = '/' . ltrim((string)$d['image'], '/');
                $changed = true;
            }
            if (!empty($d['fullImage']) && !preg_match('#^(?:https?:)?/#', (string)$d['fullImage'])) {
                $d['fullImage'] = '/' . ltrim((string)$d['fullImage'], '/');
                $changed = true;
            }
            if (!empty($d['category']) && isset(VH_CATEGORIES[$d['category']]) && ($d['categoryLabel'] ?? '') !== VH_CATEGORIES[$d['category']]) {
                $d['categoryLabel'] = VH_CATEGORIES[$d['category']];
                $changed = true;
            }
            if (!empty($d['originalPrice']) && (int)$d['originalPrice'] > (int)($d['price'] ?? 0) && (int)($d['price'] ?? 0) > 0 && ($d['category'] ?? '') !== 'bundles') {
                $disc = round(100 - ((int)$d['price'] * 100 / (int)$d['originalPrice'])) . '% OFF';
                if (($d['discount'] ?? '') !== $disc) {
                    $d['discount'] = $disc;
                    $changed = true;
                }
            }
            if ($changed) {
                $r[$col] = vh_json($d);
            }
        }
        if ($changed) {
            $db->prepare('UPDATE products SET data = ?, published_data = ? WHERE id = ?')
               ->execute([$r['data'], $r['published_data'], $r['id']]);
        }
    }
    vh_record_migration($db, '20261202_03_catalog_consistency');
}

/* ---------- shop settings (admin → Settings; falls back to api/config.php) ---------- */
const VH_SETTING_KEYS = [
    'store_whatsapp', 'store_phone', 'notify_email', 'delivery_fee', 'free_delivery_over', 'whatsapp_message',
    'site_logo', 'site_favicon', 'support_email', 'business_address',
    'social_instagram', 'social_twitter', 'social_youtube', 'social_facebook',
    'brand_ink', 'brand_purple', 'brand_lime',
    'announcement_enabled', 'announcement_text', 'footer_copyright', 'footer_disclaimer',
    'email_order_alerts', 'email_contact_alerts',
    'maintenance_mode', 'maintenance_message', 'commercial_enabled', 'deals_cms_json',
];
function vh_settings(bool $fresh = false): array {
    static $s = null;
    if ($s !== null && !$fresh) return $s;
    $c = vh_cfg();
    $s = [
        'store_whatsapp' => (string)($c['store_whatsapp'] ?? ''),
        'store_phone' => '',
        'notify_email' => (string)($c['notify_email'] ?? ''),
        'delivery_fee' => (int)($c['delivery_fee'] ?? 0),
        'free_delivery_over' => 0,
        'whatsapp_message' => 'Hi Vape House! I have a question.',
        'site_logo' => '/assets/footer/noxi_logo.png',
        'site_favicon' => '',
        'support_email' => (string)($c['notify_email'] ?? ''),
        'business_address' => 'Indiranagar, Bangalore, Karnataka',
        'social_instagram' => '',
        'social_twitter' => '',
        'social_youtube' => '',
        'social_facebook' => '',
        'brand_ink' => '#0B0D12',
        'brand_purple' => '#8B00FF',
        'brand_lime' => '#A3FF12',
        'announcement_enabled' => '1',
        'announcement_text' => '25 Minutes Delivery in Bangalore | 100% Authentic Products | Discreet & Secure Packaging',
        'footer_copyright' => '© ' . date('Y') . ' VAPE HOUSE. All rights reserved.',
        'footer_disclaimer' => '18+ Adult Customers Only.',
        'email_order_alerts' => '1',
        'email_contact_alerts' => '1',
        'maintenance_mode' => '0',
        'maintenance_message' => 'We are performing scheduled maintenance and will be back online shortly.',
        'commercial_enabled' => !empty($c['commercial_enabled']) ? '1' : '0',
        'deals_cms_json' => '',
    ];
    try {
        foreach (vh_pdo()->query('SELECT k, v FROM settings') as $r) {
            if (in_array($r['k'], VH_SETTING_KEYS, true) && $r['v'] !== null) {
                if (in_array($r['k'], ['delivery_fee', 'free_delivery_over'], true)) {
                    $s[$r['k']] = $r['v'] === '' ? 0 : (int)$r['v'];
                } elseif ($r['v'] !== '' || in_array($r['k'], ['maintenance_mode', 'commercial_enabled', 'announcement_enabled', 'email_order_alerts', 'email_contact_alerts', 'store_whatsapp', 'store_phone', 'notify_email'], true)) {
                    $s[$r['k']] = $r['v'];
                }
            }
        }
    } catch (Throwable $e) { /* settings table not ready yet */ }
    return $s;
}
function vh_delivery_fee(int $subtotal): int {
    $s = vh_settings();
    if ($s['free_delivery_over'] > 0 && $subtotal >= $s['free_delivery_over']) return 0;
    return max(0, (int)$s['delivery_fee']);
}
function vh_deals_cms(): array {
    $s = vh_settings();
    $defaults = [
        'heroBadge' => 'OFFERS & DEALS',
        'heroTitle' => 'Big Savings on Your Favourite Vapes',
        'heroSubtitle' => 'Exclusive offers, bundle deals and limited-time discounts on top vape products.',
        'heroImage' => '/assets/deals/hero_deals_banner.png',
        'showBenefits' => true,
        'showFlashDeals' => true,
        'showBundles' => true,
        'showMoreOffers' => true,
        'showNewsletter' => true,
        'showCountdown' => true,
        'countdownHours' => 6,
        'complianceNoticeEnabled' => false,
        'complianceNoticeText' => 'Age verification (18+) applies. Promotional pricing is limited to eligible catalog items.',
        'maxDiscountCap' => 60,
        'columnsDesktop' => 4,
    ];
    $dec = $s['deals_cms_json'] ? json_decode((string)$s['deals_cms_json'], true) : null;
    return is_array($dec) ? array_merge($defaults, $dec) : $defaults;
}
/** Public site settings → js/site-config.js (loaded on every page). */
function vh_write_site_config(): void {
    $s = vh_settings(true);
    $headerEmail = 'infovapes@gmail.com';
    try {
        $st = vh_pdo()->prepare("SELECT value, is_reset FROM cms_content WHERE content_key = 'global.topbar.email'");
        $st->execute();
        $row = $st->fetch();
        if ($row && empty($row['is_reset']) && !empty($row['value'])) {
            $headerEmail = (string)$row['value'];
        }
    } catch (Throwable $e) {}
    $pub = [
        'commercialEnabled' => $s['commercial_enabled'] === '1',
        'whatsapp' => preg_replace('/\D+/', '', $s['store_whatsapp']),
        'whatsappMessage' => $s['whatsapp_message'],
        'phone' => $s['store_phone'],
        'headerEmail' => $headerEmail,
        'deliveryFee' => max(0, (int)$s['delivery_fee']),
        'freeDeliveryOver' => max(0, (int)$s['free_delivery_over']),
        'logo' => $s['site_logo'],
        'favicon' => $s['site_favicon'],
        'maintenanceMode' => $s['maintenance_mode'] === '1',
        'maintenanceMessage' => $s['maintenance_message'],
        'brandColors' => ['ink' => $s['brand_ink'], 'purple' => $s['brand_purple'], 'lime' => $s['brand_lime']],
        'dealsCms' => vh_deals_cms(),
    ];
    vh_atomic_write(VH_SITE_ROOT . '/js/site-config.js',
        "/* VAPE HOUSE — public shop settings. Generated by the admin (Settings) — don't edit by hand. */\n"
        . 'window.VH_SHOP = ' . json_encode($pub, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n");
}

function vh_store_migrate_base(PDO $db): void {
    if (vh_is_sqlite()) {
        $db->exec('CREATE TABLE IF NOT EXISTS products (id TEXT PRIMARY KEY, sort_order INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT \'published\', listed INTEGER NOT NULL DEFAULT 1, stock INTEGER NULL, data TEXT NOT NULL, published_data TEXT NULL, updated_at TEXT NOT NULL, published_at TEXT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS blog_posts (slug TEXT PRIMARY KEY, sort_order INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT \'published\', data TEXT NOT NULL, published_data TEXT NULL, updated_at TEXT NOT NULL, published_at TEXT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS orders (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT UNIQUE NOT NULL, customer_name TEXT NOT NULL, phone TEXT NOT NULL, email TEXT NULL, address TEXT NOT NULL, area TEXT NULL, notes TEXT NULL, payment_method TEXT NOT NULL, subtotal INTEGER NOT NULL, delivery_fee INTEGER NOT NULL DEFAULT 0, total INTEGER NOT NULL, status TEXT NOT NULL DEFAULT \'new\', admin_note TEXT NULL, ip_hash TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE IF NOT EXISTS order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, product_id TEXT NOT NULL, name TEXT NOT NULL, color TEXT NULL, image TEXT NULL, unit_price INTEGER NOT NULL, qty INTEGER NOT NULL, line_total INTEGER NOT NULL)');
        return;
    }
    $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $db->exec("CREATE TABLE IF NOT EXISTS products (id VARCHAR(100) NOT NULL, sort_order INT NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'published', listed TINYINT(1) NOT NULL DEFAULT 1, stock INT NULL, data MEDIUMTEXT NOT NULL, published_data MEDIUMTEXT NULL, updated_at DATETIME NOT NULL, published_at DATETIME NULL, PRIMARY KEY (id), KEY idx_sort (sort_order)) $t");
    $db->exec("CREATE TABLE IF NOT EXISTS blog_posts (slug VARCHAR(120) NOT NULL, sort_order INT NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'published', data MEDIUMTEXT NOT NULL, published_data MEDIUMTEXT NULL, updated_at DATETIME NOT NULL, published_at DATETIME NULL, PRIMARY KEY (slug)) $t");
    $db->exec("CREATE TABLE IF NOT EXISTS orders (id INT UNSIGNED NOT NULL AUTO_INCREMENT, order_no VARCHAR(24) NOT NULL, customer_name VARCHAR(120) NOT NULL, phone VARCHAR(40) NOT NULL, email VARCHAR(190) NULL, address TEXT NOT NULL, area VARCHAR(120) NULL, notes TEXT NULL, payment_method VARCHAR(40) NOT NULL, subtotal INT NOT NULL, delivery_fee INT NOT NULL DEFAULT 0, total INT NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'new', admin_note TEXT NULL, ip_hash CHAR(64) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id), UNIQUE KEY uq_order_no (order_no), KEY idx_status (status), KEY idx_ip_time (ip_hash, created_at)) $t");
    $db->exec("CREATE TABLE IF NOT EXISTS order_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, order_id INT UNSIGNED NOT NULL, product_id VARCHAR(100) NOT NULL, name VARCHAR(200) NOT NULL, color VARCHAR(80) NULL, image VARCHAR(300) NULL, unit_price INT NOT NULL, qty INT NOT NULL, line_total INT NOT NULL, PRIMARY KEY (id), KEY idx_order (order_id)) $t");
}

function vh_json(array $v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

/* ---------- first-time import from the current site files ---------- */
function vh_read_js_array(string $file, string $marker): ?array {
    $src = (string)@file_get_contents($file);
    $at = strpos($src, $marker);
    if ($at === false) return null;
    $start = strpos($src, '[', $at);
    if ($start === false) return null;
    // find the bracket that closes the array (skipping over strings)
    $end = null;
    $depth = 0; $inStr = false; $esc = false; $len = strlen($src);
    for ($i = $start; $i < $len; $i++) {
        $c = $src[$i];
        if ($inStr) { if ($esc) $esc = false; elseif ($c === '\\') $esc = true; elseif ($c === '"') $inStr = false; continue; }
        if ($c === '"') { $inStr = true; continue; }
        if ($c === '[' || $c === '{') $depth++;
        elseif ($c === ']' || $c === '}') { $depth--; if ($depth === 0) { $end = $i; break; } }
    }
    if ($end === null) return null;
    $json = substr($src, $start, $end - $start + 1);
    $data = json_decode($json, true);
    return is_array($data) ? $data : null;
}

function vh_seed_store(): void {
    $db = vh_pdo();
    vh_store_migrate($db);
    $now = vh_now();

    if ((int)$db->query('SELECT COUNT(*) FROM products')->fetchColumn() === 0) {
        $items = vh_read_js_array(VH_SITE_ROOT . '/js/products-data.js', 'PRODUCTS_DATA');
        if ($items) {
            // bundles from the Offers & Deals page become real, orderable products (not listed in Collections)
            $items[] = vh_bundle('bundle-elfbar-combo-pack', 'ElfBar Combo Pack', 'Elf Bar', 4700, 5500, '/assets/deals/bundle_elfbar.png');
            $items[] = vh_bundle('bundle-caliburn-value-pack', 'Caliburn Value Pack', 'Caliburn', 4500, 5500, '/assets/deals/bundle_caliburn.png');
            $st = $db->prepare('INSERT INTO products (id, sort_order, status, listed, stock, data, published_data, updated_at, published_at) VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?)');
            foreach ($items as $i => $p) {
                $listed = ($p['category'] ?? '') === 'bundles' ? 0 : 1;
                unset($p['inStock'], $p['listed']);
                $json = vh_json($p);
                $st->execute([$p['id'], ($i + 1) * 10, 'published', $listed, $json, $json, $now, $now]);
            }
        }
    }

    if ((int)$db->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn() === 0) {
        $posts = vh_read_js_array(VH_SITE_ROOT . '/js/blog-data.js', 'VH_ARTICLES');
        if ($posts) {
            $st = $db->prepare('INSERT INTO blog_posts (slug, sort_order, status, data, published_data, updated_at, published_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($posts as $i => $a) {
                $edit = $a;
                foreach ($edit['sections'] as &$s) { $s['body'] = vh_html_to_body($s['html'] ?? ''); unset($s['html']); }
                unset($s);
                $st->execute([$a['slug'], ($i + 1) * 10, 'published', vh_json($edit), vh_json($a), $now, $now]);
            }
        }
    }

    vh_seed_taxonomy_and_cms();
}

function vh_seed_taxonomy_and_cms(): void {
    $db = vh_pdo();
    $now = vh_now();
    if ((int)$db->query('SELECT COUNT(*) FROM categories')->fetchColumn() === 0) {
        $i = 10;
        $st = $db->prepare('INSERT INTO categories (slug, name, description, image, sort_order, active, updated_at) VALUES (?, ?, ?, ?, ?, 1, ?)');
        foreach (VH_CATEGORIES as $slug => $name) {
            $st->execute([$slug, $name, $name . ' curated collection at Vape House.', '', $i, $now]);
            $i += 10;
        }
    }
    if ((int)$db->query('SELECT COUNT(*) FROM brands')->fetchColumn() === 0) {
        $seen = [];
        $sort = 10;
        $st = $db->prepare('INSERT INTO brands (slug, name, description, image, sort_order, active, updated_at) VALUES (?, ?, ?, ?, ?, 1, ?)');
        foreach ($db->query("SELECT data FROM products WHERE status <> 'deleted'")->fetchAll() as $r) {
            $d = json_decode((string)$r['data'], true);
            $b = trim((string)($d['brand'] ?? ''));
            if ($b === '') continue;
            $slug = vh_slugify($b);
            if ($slug === '' || isset($seen[$slug])) continue;
            $seen[$slug] = true;
            $st->execute([$slug, $b, 'Authentic ' . $b . ' products.', '', $sort, $now]);
            $sort += 10;
        }
    }
    if ((int)$db->query('SELECT COUNT(*) FROM faqs')->fetchColumn() === 0) {
        $seedFaqs = [
            ['How fast is delivery in Bangalore?', 'We offer express dispatch across key Bangalore neighbourhoods, typically within 25 to 60 minutes once confirmed.', 'Delivery'],
            ['Are all products 100% authentic?', 'Yes. Every device and e-liquid is sourced from verified distributors with manufacturer authenticity verification codes.', 'Products'],
            ['How can I confirm or track my order?', 'Log in to My Account to view live order tracking, or tap Confirm on WhatsApp right after checkout.', 'Orders'],
            ['Who can purchase from Vape House?', 'Our storefront and products are strictly intended for adult customers aged 18+ only.', 'Compliance'],
        ];
        $st = $db->prepare('INSERT INTO faqs (question, answer, category, sort_order, active, updated_at) VALUES (?, ?, ?, ?, 1, ?)');
        foreach ($seedFaqs as $idx => $f) {
            $st->execute([$f[0], $f[1], $f[2], ($idx + 1) * 10, $now]);
        }
    }
    if ((int)$db->query('SELECT COUNT(*) FROM seo_meta')->fetchColumn() === 0) {
        $pages = [
            'index'          => ['VAPE HOUSE | Premium Vape Collection & Fast Delivery', 'Explore authentic disposable vapes, pod systems, nicotine salts and fast delivery in Bangalore.', '/'],
            'collections'    => ['Vape Collection | VAPE HOUSE Bangalore', 'Browse authentic disposable vapes, reusable pod kits, nicotine salts and replacement pods.', '/collections'],
            'deals'          => ['Offers & Deals | VAPE HOUSE Bangalore', 'Exclusive bundle deals, flash discounts and curated offers on vape devices and accessories.', '/deals'],
            'blog'           => ['Blog - Vape Insights, Guides & Updates | VAPE HOUSE', 'Buying guides, flavour insights and device maintenance articles from Vape House.', '/blog'],
            'about'          => ['About Us | VAPE HOUSE Bangalore', 'Learn about Vape House Bangalore, product authenticity standards and customer support.', '/about'],
            'contact'        => ['Contact Us | VAPE HOUSE Bangalore', 'Reach Vape House support via contact form, phone or WhatsApp.', '/contact'],
            'privacy-policy' => ['Privacy Policy | VAPE HOUSE Bangalore', 'How Vape House collects, uses and safeguards customer account and order data.', '/privacy-policy'],
            'terms'          => ['Terms & Conditions | VAPE HOUSE Bangalore', 'Terms of service, age requirements and policies for Vape House.', '/terms'],
        ];
        $st = $db->prepare('INSERT INTO seo_meta (page_id, meta_title, meta_description, canonical_url, og_title, og_description, og_image, robots, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($pages as $pid => [$title, $desc, $canon]) {
            $st->execute([$pid, $title, $desc, $canon, $title, $desc, '/assets/hero-showcase.png', 'index, follow', $now]);
        }
    }
}

function vh_bundle(string $id, string $name, string $brand, int $price, int $orig, string $img): array {
    return [
        'id' => $id, 'slug' => $id, 'name' => $name, 'brand' => $brand,
        'category' => 'bundles', 'categoryLabel' => 'Bundle Deals',
        'price' => $price, 'originalPrice' => $orig, 'discount' => '', 'rating' => 4.8,
        'reviewsCount' => '', 'positiveReviews' => '', 'badge' => 'Bundle', 'badgeType' => 'lime',
        'image' => $img, 'fullImage' => $img, 'glowColor' => 'purple',
        'tagline' => '1 Device + 2 Pods', 'shortDescription' => '1 Device + 2 Pods bundle deal.', 'longDescription' => '',
        'bulletFeatures' => [], 'features' => [], 'flavours' => [], 'colours' => [], 'thumbnails' => [$img],
        'specs' => [], 'additionalInfo' => [], 'reviews' => [],
    ];
}

/* ---------- blog text <-> html ---------- */
function vh_html_to_body(string $html): string {
    $t = preg_replace('#<li[^>]*>\s*(.*?)\s*</li>#si', "- $1\n", $html);
    $t = preg_replace('#</?ul[^>]*>#i', "\n", $t);
    $t = preg_replace('#</p>#i', "\n\n", $t);
    $t = preg_replace('#<(strong|b)>(.*?)</\1>#si', '**$2**', $t);
    $t = preg_replace('#<br\s*/?>#i', "\n", $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $lines = array_map(fn($l) => trim(preg_replace('/[ \t]+/', ' ', $l)), explode("\n", $t));
    $t = implode("\n", $lines);
    return trim(preg_replace("/\n{3,}/", "\n\n", $t));
}
function vh_body_to_html(string $body): string {
    $inline = function (string $s): string {
        $s = htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $s);
    };
    $out = [];
    foreach (preg_split("/\n\s*\n/", str_replace("\r", '', trim($body))) as $block) {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn($l) => $l !== ''));
        if (!$lines) continue;
        if (count(array_filter($lines, fn($l) => str_starts_with($l, '- '))) === count($lines)) {
            $out[] = '<ul>' . implode('', array_map(fn($l) => '<li>' . $inline(substr($l, 2)) . '</li>', $lines)) . '</ul>';
        } else {
            $out[] = '<p>' . $inline(implode(' ', $lines)) . '</p>';
        }
    }
    return implode("\n", $out);
}

/* ---------- reading ---------- */
function vh_products(bool $withDeleted = false): array {
    $rows = vh_pdo()->query('SELECT * FROM products ORDER BY sort_order, id')->fetchAll();
    if (!$withDeleted) $rows = array_values(array_filter($rows, fn($r) => $r['status'] !== 'deleted'));
    foreach ($rows as &$r) { $r['d'] = json_decode($r['data'], true) ?: []; }
    return $rows;
}
function vh_product(string $id): ?array {
    $st = vh_pdo()->prepare('SELECT * FROM products WHERE id = ?'); $st->execute([$id]);
    $r = $st->fetch();
    if (!$r || $r['status'] === 'deleted') return null;
    $r['d'] = json_decode($r['data'], true) ?: [];
    return $r;
}
function vh_posts(): array {
    $rows = vh_pdo()->query("SELECT * FROM blog_posts WHERE status <> 'deleted' ORDER BY sort_order, slug")->fetchAll();
    foreach ($rows as &$r) { $r['d'] = json_decode($r['data'], true) ?: []; }
    return $rows;
}
function vh_post(string $slug): ?array {
    $st = vh_pdo()->prepare("SELECT * FROM blog_posts WHERE slug = ? AND status <> 'deleted'"); $st->execute([$slug]);
    $r = $st->fetch();
    if (!$r) return null;
    $r['d'] = json_decode($r['data'], true) ?: [];
    return $r;
}
function vh_store_pending(): int {
    $n = 0;
    foreach (['products', 'blog_posts'] as $t) {
        $n += (int)vh_pdo()->query("SELECT COUNT(*) FROM $t WHERE published_at IS NULL OR updated_at > published_at")->fetchColumn();
    }
    return $n;
}

/* ---------- cleaning admin input ---------- */
function vh_txt($v, int $max = 300): string {
    $v = strip_tags((string)$v);
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr(trim($v), 0, $max);
}
function vh_img_ok(string $src): bool {
    return $src === '' || (bool)preg_match('#^/?(assets|uploads/cms)/[A-Za-z0-9_\-./]+\.(png|jpe?g|webp|avif|gif|svg)$#i', $src) && !str_contains($src, '..');
}
function vh_slugify(string $s): string { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-'); }

/** Validate + normalise a product coming from the admin editor. Returns [product, errors]. */
function vh_clean_product(array $in): array {
    $e = [];
    $p = [];
    $p['name'] = vh_txt($in['name'] ?? '', 150);
    if ($p['name'] === '') $e['name'] = 'Name is required.';
    $slug = vh_slugify((string)($in['slug'] ?? '') ?: $p['name']);
    if ($slug === '') $e['slug'] = 'Enter a web address (letters, numbers and dashes).';
    $p['id'] = $slug; $p['slug'] = $slug;
    $p['brand'] = vh_txt($in['brand'] ?? '', 60);
    $catMap = vh_category_map();
    $cat = (string)($in['category'] ?? '');
    if (!isset($catMap[$cat])) { $e['category'] = 'Choose a category.'; $cat = array_key_first($catMap) ?: 'disposable'; }
    $p['category'] = $cat; $p['categoryLabel'] = $catMap[$cat];
    $p['price'] = max(0, (int)($in['price'] ?? 0));
    if ($p['price'] <= 0) $e['price'] = 'Price must be more than 0.';
    $p['originalPrice'] = max(0, (int)($in['originalPrice'] ?? 0));
    $p['discount'] = $p['originalPrice'] > $p['price'] ? round(100 - $p['price'] * 100 / $p['originalPrice']) . '% OFF' : '';
    $p['rating'] = round(min(5, max(0, (float)($in['rating'] ?? 0))), 1);
    $p['reviewsCount'] = vh_txt($in['reviewsCount'] ?? '', 40);
    $p['positiveReviews'] = vh_txt($in['positiveReviews'] ?? '', 60);
    $p['badge'] = vh_txt($in['badge'] ?? '', 30);
    $p['badgeType'] = in_array($in['badgeType'] ?? '', ['none', 'lime', 'blue'], true) ? $in['badgeType'] : 'none';
    foreach (['image' => 'Card image', 'fullImage' => 'Main image'] as $k => $label) {
        $v = trim((string)($in[$k] ?? ''));
        if (!vh_img_ok($v)) { $e[$k] = "$label: please use the Upload button."; $v = ''; }
        $p[$k] = $v;
    }
    if ($p['image'] === '') $e['image'] = $e['image'] ?? 'Add a card image.';
    if ($p['fullImage'] === '') $p['fullImage'] = $p['image'];
    $p['glowColor'] = in_array($in['glowColor'] ?? '', ['green', 'cyan', 'purple', 'orange', 'blue'], true) ? $in['glowColor'] : 'green';
    $p['tagline'] = vh_txt($in['tagline'] ?? '', 200);
    $p['shortDescription'] = vh_txt($in['shortDescription'] ?? '', 600);
    $p['longDescription'] = vh_txt($in['longDescription'] ?? '', 4000);
    $p['bulletFeatures'] = array_values(array_filter(array_map(fn($x) => vh_txt($x, 200), (array)($in['bulletFeatures'] ?? []))));
    $p['features'] = array_values(array_filter(array_map(fn($x) => ['icon' => in_array($x['icon'] ?? '', ['battery', 'flavour', 'shield'], true) ? $x['icon'] : 'shield', 'label' => vh_txt($x['label'] ?? '', 60)], (array)($in['features'] ?? [])), fn($x) => $x['label'] !== ''));
    $p['flavours'] = array_values(array_filter(array_map(fn($x) => vh_txt($x, 40), (array)($in['flavours'] ?? []))));
    $p['colours'] = array_values(array_filter(array_map(fn($x) => ['name' => vh_txt($x['name'] ?? '', 40), 'hex' => preg_match('/^#[0-9A-Fa-f]{6}$/', $x['hex'] ?? '') ? strtoupper($x['hex']) : '#111827'], (array)($in['colours'] ?? [])), fn($x) => $x['name'] !== ''));
    $thumbs = [];
    foreach ((array)($in['thumbnails'] ?? []) as $t) { $t = trim((string)$t); if ($t !== '' && vh_img_ok($t)) $thumbs[] = $t; }
    $p['thumbnails'] = $thumbs ?: [$p['fullImage']];
    foreach (['specs', 'additionalInfo'] as $k) {
        $p[$k] = [];
        foreach ((array)($in[$k] ?? []) as $row) {
            $kk = vh_txt($row['key'] ?? '', 60); $vv = vh_txt($row['value'] ?? '', 200);
            if ($kk !== '') $p[$k][$kk] = $vv;
        }
    }
    $p['reviews'] = [];
    foreach ((array)($in['reviews'] ?? []) as $r) {
        $text = vh_txt($r['text'] ?? '', 1000);
        if ($text === '' && vh_txt($r['title'] ?? '') === '') continue;
        $p['reviews'][] = [
            'author' => vh_txt($r['author'] ?? '', 60) ?: 'Customer', 'location' => vh_txt($r['location'] ?? '', 60),
            'verified' => !empty($r['verified']), 'rating' => max(1, min(5, (int)($r['rating'] ?? 5))),
            'date' => vh_txt($r['date'] ?? '', 30), 'title' => vh_txt($r['title'] ?? '', 120), 'text' => $text,
        ];
    }
    return [$p, $e];
}

function vh_clean_post(array $in): array {
    $e = [];
    $a = [];
    $a['title'] = vh_txt($in['title'] ?? '', 160);
    if ($a['title'] === '') $e['title'] = 'Title is required.';
    $a['slug'] = vh_slugify((string)($in['slug'] ?? '') ?: $a['title']);
    if ($a['slug'] === '') $e['slug'] = 'Enter a web address.';
    if (!empty($in['legacyId'])) $a['legacyId'] = vh_txt($in['legacyId'], 40);
    $a['category'] = isset(VH_BLOG_CATEGORIES[$in['category'] ?? '']) ? $in['category'] : 'guides';
    $a['tag'] = vh_txt($in['tag'] ?? '', 40) ?: VH_BLOG_CATEGORIES[$a['category']];
    $a['excerpt'] = vh_txt($in['excerpt'] ?? '', 300);
    $a['author'] = vh_txt($in['author'] ?? '', 80) ?: 'Vape House Editorial';
    $a['date'] = vh_txt($in['date'] ?? '', 30) ?: date('M d, Y');
    $a['read'] = vh_txt($in['read'] ?? '', 30) ?: '4 min read';
    $a['seoTitle'] = vh_txt($in['seoTitle'] ?? '', 160);
    $a['seoDescription'] = vh_txt($in['seoDescription'] ?? '', 300);
    $a['canonicalUrl'] = mb_substr(trim((string)($in['canonicalUrl'] ?? '')), 0, 240);
    $ogImg = trim((string)($in['ogImage'] ?? ''));
    $a['ogImage'] = ($ogImg !== '' && vh_img_ok($ogImg)) ? $ogImg : '';
    $img = trim((string)($in['image'] ?? ''));
    if (!vh_img_ok($img) || $img === '') { $e['image'] = 'Add a cover image (use Upload).'; $img = ''; }
    $a['image'] = $img;
    $a['lead'] = vh_txt($in['lead'] ?? '', 800);
    $a['sections'] = [];
    foreach ((array)($in['sections'] ?? []) as $s) {
        $t = vh_txt($s['title'] ?? '', 120); $b = vh_txt($s['body'] ?? '', 6000);
        if ($t !== '' || $b !== '') $a['sections'][] = ['title' => $t, 'body' => $b];
    }
    if (!$a['sections']) $e['sections'] = 'Add at least one section.';
    $a['quote'] = vh_txt($in['quote'] ?? '', 300);
    $a['takeaways'] = array_values(array_filter(array_map(fn($x) => vh_txt($x, 120), (array)($in['takeaways'] ?? []))));
    $href = trim((string)($in['shop']['href'] ?? '/collections'));
    if (!preg_match('#^/[A-Za-z0-9_\-./?=&]*$#', $href)) $href = '/collections';
    $a['shop'] = ['label' => vh_txt($in['shop']['label'] ?? '', 80) ?: 'Shop now', 'href' => $href];
    return [$a, $e];
}

/* ---------- writing the site data files ---------- */
function vh_atomic_write(string $path, string $content): void {
    $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $content, LOCK_EX) === false || !@rename($tmp, $path)) {
        @unlink($tmp);
        throw new RuntimeException('Could not write ' . basename($path) . ' — check folder permissions.');
    }
}

/** Shared published catalog reader from the single DB source. */
function vh_catalog_products_from_db(): array {
    $all = [];
    $seen = [];
    foreach (vh_pdo()->query("SELECT * FROM products WHERE status = 'published' AND published_data IS NOT NULL ORDER BY sort_order, id") as $r) {
        $p = json_decode($r['published_data'], true);
        if (!$p || empty($p['id'])) continue;
        $key = strtolower((string)$p['id']);
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $p['inStock'] = $r['stock'] === null || (int)$r['stock'] > 0;
        if (!$p['inStock']) { $p['badge'] = 'Out of Stock'; $p['badgeType'] = 'none'; }
        $p['listed'] = (bool)$r['listed'];
        $catMap = vh_category_map();
        if (!empty($p['category']) && isset($catMap[$p['category']])) {
            $p['categoryLabel'] = $catMap[$p['category']];
        }
        foreach (['image', 'fullImage'] as $ik) {
            if (!empty($p[$ik]) && !preg_match('#^(?:https?:)?/#', (string)$p[$ik])) {
                $p[$ik] = '/' . ltrim((string)$p[$ik], '/');
            }
        }
        $all[] = $p;
    }
    return $all;
}

/** Public product list = published snapshot + live stock. */
function vh_write_products_file(): void {
    $all = vh_catalog_products_from_db();
    $listed = array_values(array_filter($all, fn($p) => $p['listed']));
    $opts = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    $js = "// VAPE HOUSE - Products (" . count($listed) . " in the catalogue)\n"
        . "// Generated by the admin dashboard on " . gmdate('Y-m-d H:i') . " UTC — edit products in /admin, not here.\n\n"
        . "const PRODUCTS_DATA = " . json_encode($listed, $opts) . ";\n\n"
        . "// Every orderable product, including bundles that aren't listed in the catalogue\n"
        . "const ALL_PRODUCTS_DATA = " . json_encode($all, $opts) . ";\n\n"
        . "if (typeof window !== \"undefined\") {\n  window.PRODUCTS_DATA = PRODUCTS_DATA;\n  window.ALL_PRODUCTS_DATA = ALL_PRODUCTS_DATA;\n}\n"
        . "if (typeof module !== \"undefined\" && module.exports) {\n  module.exports = { PRODUCTS_DATA, ALL_PRODUCTS_DATA };\n}\n";
    vh_atomic_write(VH_SITE_ROOT . '/js/products-data.js', $js);
}

function vh_write_blog_file(): void {
    $posts = [];
    foreach (vh_pdo()->query("SELECT published_data FROM blog_posts WHERE status = 'published' AND published_data IS NOT NULL ORDER BY sort_order, slug") as $r) {
        $a = json_decode($r['published_data'], true);
        if ($a) $posts[] = $a;
    }
    $opts = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    $js = "/* VAPE HOUSE — Blog articles. Generated by the admin dashboard on " . gmdate('Y-m-d H:i') . " UTC — edit articles in /admin. */\n"
        . "window.VH_ARTICLES = " . json_encode($posts, $opts) . ";\n\n"
        . "window.VH_CATEGORY_LABELS = " . json_encode(VH_BLOG_CATEGORIES, $opts) . ";\n";
    vh_atomic_write(VH_SITE_ROOT . '/js/blog-data.js', $js);
}

/** Publish products + blog: snapshot edits, drop deleted rows, rewrite the data files. */
function vh_publish_store(): array {
    $db = vh_pdo();
    $now = vh_now();
    $changed = [];
    $pp = (int)$db->query('SELECT COUNT(*) FROM products WHERE published_at IS NULL OR updated_at > published_at')->fetchColumn();
    $bp = (int)$db->query('SELECT COUNT(*) FROM blog_posts WHERE published_at IS NULL OR updated_at > published_at')->fetchColumn();

    if ($pp) {
        $db->exec("DELETE FROM products WHERE status = 'deleted'");
        $db->prepare("UPDATE products SET published_data = data, published_at = ? WHERE published_at IS NULL OR updated_at > published_at")->execute([$now]);
        vh_write_products_file();
        $changed[] = 'js/products-data.js';
    }
    if ($bp) {
        $db->exec("DELETE FROM blog_posts WHERE status = 'deleted'");
        foreach ($db->query("SELECT slug, data FROM blog_posts WHERE published_at IS NULL OR updated_at > published_at")->fetchAll() as $r) {
            $a = json_decode($r['data'], true) ?: [];
            foreach ($a['sections'] as &$s) { $s['html'] = vh_body_to_html($s['body'] ?? ''); unset($s['body']); }
            unset($s);
            $db->prepare('UPDATE blog_posts SET published_data = ?, published_at = ? WHERE slug = ?')->execute([vh_json($a), $now, $r['slug']]);
        }
        vh_write_blog_file();
        $changed[] = 'js/blog-data.js';
    }
    return $changed;
}

/* ---------- categories, brands, FAQs, SEO & media ---------- */
function vh_categories(bool $onlyActive = false): array {
    $sql = $onlyActive ? 'SELECT * FROM categories WHERE active = 1 ORDER BY sort_order, name' : 'SELECT * FROM categories ORDER BY sort_order, name';
    try { return vh_pdo()->query($sql)->fetchAll(); } catch (Throwable $e) { return []; }
}
function vh_category_map(): array {
    $map = [];
    foreach (vh_categories() as $c) $map[$c['slug']] = $c['name'];
    return $map ?: VH_CATEGORIES;
}
function vh_brands(bool $onlyActive = false): array {
    $sql = $onlyActive ? 'SELECT * FROM brands WHERE active = 1 ORDER BY sort_order, name' : 'SELECT * FROM brands ORDER BY sort_order, name';
    try { return vh_pdo()->query($sql)->fetchAll(); } catch (Throwable $e) { return []; }
}
function vh_faqs(bool $onlyActive = false): array {
    $sql = $onlyActive ? 'SELECT * FROM faqs WHERE active = 1 ORDER BY sort_order, id' : 'SELECT * FROM faqs ORDER BY sort_order, id';
    try { return vh_pdo()->query($sql)->fetchAll(); } catch (Throwable $e) { return []; }
}
function vh_seo_all(): array {
    try {
        $out = [];
        foreach (vh_pdo()->query('SELECT * FROM seo_meta ORDER BY page_id') as $r) $out[$r['page_id']] = $r;
        return $out;
    } catch (Throwable $e) { return []; }
}
function vh_page_sections(string $pageId): array {
    try {
        $st = vh_pdo()->prepare('SELECT * FROM page_sections WHERE page_id = ? ORDER BY sort_order');
        $st->execute([$pageId]);
        $out = [];
        foreach ($st->fetchAll() as $r) $out[$r['section_key']] = $r;
        return $out;
    } catch (Throwable $e) { return []; }
}

/** Collect every referenced image URL => list of labels using it. */
function vh_media_usages(): array {
    $db = vh_pdo();
    $usages = [];
    $add = static function (?string $url, string $label) use (&$usages): void {
        $u = trim((string)$url);
        if ($u === '' || preg_match('#^https?://#i', $u)) return;
        $u = '/' . ltrim($u, '/');
        $usages[$u][] = $label;
    };
    foreach ($db->query("SELECT id, data FROM products WHERE status <> 'deleted'") as $r) {
        $d = json_decode((string)$r['data'], true) ?: [];
        $name = $d['name'] ?? $r['id'];
        $add($d['image'] ?? '', 'Product: ' . $name);
        $add($d['fullImage'] ?? '', 'Product main: ' . $name);
        foreach ((array)($d['thumbnails'] ?? []) as $t) $add($t, 'Product gallery: ' . $name);
    }
    foreach ($db->query("SELECT slug, data FROM blog_posts WHERE status <> 'deleted'") as $r) {
        $d = json_decode((string)$r['data'], true) ?: [];
        $add($d['image'] ?? '', 'Blog: ' . ($d['title'] ?? $r['slug']));
        $add($d['ogImage'] ?? '', 'Blog OG: ' . ($d['title'] ?? $r['slug']));
    }
    foreach (vh_categories() as $c) $add($c['image'] ?? '', 'Category: ' . $c['name']);
    foreach (vh_brands() as $b) $add($b['image'] ?? '', 'Brand: ' . $b['name']);
    foreach (vh_seo_all() as $pid => $s) $add($s['og_image'] ?? '', 'SEO OG: ' . $pid);
    $st = vh_settings();
    $add($st['site_logo'] ?? '', 'Site Logo');
    $add($st['site_favicon'] ?? '', 'Site Favicon');
    $dc = vh_deals_cms();
    $add($dc['heroImage'] ?? '', 'Deals Banner');
    foreach (vh_saved() as $k => $s) {
        if (!$s['is_reset'] && is_array($s['value']) && !empty($s['value']['src'])) {
            $add($s['value']['src'], 'CMS: ' . $k);
        }
    }
    return $usages;
}

/** Sync uploads/cms and assets image files into media_items non-destructively. */
function vh_media_sync(): array {
    $db = vh_pdo();
    $now = vh_now();
    $existing = [];
    foreach ($db->query('SELECT * FROM media_items') as $r) $existing[$r['path']] = $r;

    $dirs = [
        ['dir' => VH_UPLOAD_DIR, 'prefix' => '/uploads/cms', 'folder' => 'uploads'],
        ['dir' => VH_SITE_ROOT . '/assets', 'prefix' => '/assets', 'folder' => 'assets'],
    ];
    $foundPaths = [];
    $stmt = vh_is_sqlite()
        ? $db->prepare('INSERT INTO media_items (path, filename, folder, mime, size_bytes, width, height, alt_text, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT(path) DO UPDATE SET filename=excluded.filename, folder=excluded.folder, mime=excluded.mime, size_bytes=excluded.size_bytes, width=excluded.width, height=excluded.height, updated_at=excluded.updated_at')
        : $db->prepare('INSERT INTO media_items (path, filename, folder, mime, size_bytes, width, height, alt_text, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE filename=VALUES(filename), folder=VALUES(folder), mime=VALUES(mime), size_bytes=VALUES(size_bytes), width=VALUES(width), height=VALUES(height), updated_at=VALUES(updated_at)');

    foreach ($dirs as $cfg) {
        if (!is_dir($cfg['dir'])) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cfg['dir'], FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) continue;
            $ext = strtolower($file->getExtension());
            if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'avif', 'gif', 'svg'], true)) continue;
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($cfg['dir'])));
            $webPath = $cfg['prefix'] . $rel;
            $foundPaths[$webPath] = true;
            $size = (int)$file->getSize();
            $info = $ext === 'svg' ? false : @getimagesize($file->getPathname());
            $w = $info ? (int)$info[0] : 0;
            $h = $info ? (int)$info[1] : 0;
            $mime = $info && !empty($info['mime']) ? $info['mime'] : ('image/' . ($ext === 'jpg' ? 'jpeg' : ($ext === 'svg' ? 'svg+xml' : $ext)));
            $alt = $existing[$webPath]['alt_text'] ?? pathinfo($file->getFilename(), PATHINFO_FILENAME);
            $stmt->execute([$webPath, $file->getFilename(), $cfg['folder'], $mime, $size, $w, $h, $alt, $now]);
        }
    }
    return $db->query('SELECT * FROM media_items ORDER BY folder DESC, updated_at DESC, filename')->fetchAll();
}

/** Website Health & Integrity Check for Admin Dashboard. */
function vh_site_health(): array {
    $products = vh_products(true);
    $active = array_filter($products, fn($r) => $r['status'] !== 'deleted');
    $incomplete = [];
    $brokenImgs = [];
    $seenNames = [];
    $dupNames = [];

    foreach ($active as $r) {
        $d = $r['d'];
        $nameKey = mb_strtolower(trim((string)($d['name'] ?? '')));
        if ($nameKey !== '') {
            if (isset($seenNames[$nameKey])) $dupNames[] = ['id' => $r['id'], 'name' => $d['name']];
            $seenNames[$nameKey] = true;
        }
        $missing = [];
        if (empty($d['image'])) $missing[] = 'image';
        if (empty($d['brand'])) $missing[] = 'brand';
        if (empty($d['shortDescription'])) $missing[] = 'description';
        if (empty($d['price']) || (int)$d['price'] <= 0) $missing[] = 'price';
        if ($missing) $incomplete[] = ['id' => $r['id'], 'name' => $d['name'] ?? $r['id'], 'missing' => $missing];

        foreach (['image', 'fullImage'] as $k) {
            $src = trim((string)($d[$k] ?? ''));
            if ($src !== '' && str_starts_with($src, '/') && !is_file(VH_SITE_ROOT . $src)) {
                $brokenImgs[] = ['source' => 'Product: ' . ($d['name'] ?? $r['id']), 'url' => $src];
            }
        }
    }
    foreach (vh_posts() as $bp) {
        $d = $bp['d'];
        $src = trim((string)($d['image'] ?? ''));
        if ($src !== '' && str_starts_with($src, '/') && !is_file(VH_SITE_ROOT . $src)) {
            $brokenImgs[] = ['source' => 'Blog: ' . ($d['title'] ?? $bp['slug']), 'url' => $src];
        }
    }
    $st = vh_settings();
    $warnings = [];
    if (preg_replace('/\D+/', '', (string)$st['store_whatsapp']) === '') $warnings[] = 'Store WhatsApp number is empty — WhatsApp CTAs have no recipient.';
    if ($st['maintenance_mode'] === '1') $warnings[] = 'Maintenance Mode is currently ON — visitors see maintenance notice.';
    if (!is_file(VH_SITE_ROOT . '/robots.txt')) $warnings[] = 'robots.txt is not generated yet (SEO → Generate robots.txt).';
    if (!is_file(VH_SITE_ROOT . '/sitemap.xml')) $warnings[] = 'sitemap.xml is not generated yet (SEO → Generate sitemap.xml).';

    return [
        'incomplete_products' => $incomplete,
        'duplicate_products'  => $dupNames,
        'broken_images'       => $brokenImgs,
        'config_warnings'     => $warnings,
        'pending_publish'     => vh_pending_count(),
    ];
}
