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

function vh_store_migrate(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    vh_store_migrate_base($db);
    if (vh_is_sqlite()) {
        $db->exec('CREATE TABLE IF NOT EXISTS customers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT UNIQUE NOT NULL, phone TEXT NULL, address TEXT NULL, area TEXT NULL, password_hash TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'active\', created_at TEXT DEFAULT CURRENT_TIMESTAMP, last_login_at TEXT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS coupons (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE NOT NULL, description TEXT NULL, type TEXT NOT NULL DEFAULT \'percent\', value INTEGER NOT NULL, min_order INTEGER NOT NULL DEFAULT 0, max_discount INTEGER NULL, starts_at TEXT NULL, expires_at TEXT NULL, usage_limit INTEGER NULL, per_customer_limit INTEGER NULL DEFAULT 1, customer_id INTEGER NULL, first_order_only INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE IF NOT EXISTS coupon_redemptions (id INTEGER PRIMARY KEY AUTOINCREMENT, coupon_id INTEGER NOT NULL, order_id INTEGER NOT NULL, customer_id INTEGER NULL, phone TEXT NULL, discount INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT NULL)');
    } else {
        $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $db->exec("CREATE TABLE IF NOT EXISTS customers (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(40) NULL, address TEXT NULL, area VARCHAR(120) NULL, password_hash VARCHAR(255) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, last_login_at DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY uq_email (email)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS coupons (id INT UNSIGNED NOT NULL AUTO_INCREMENT, code VARCHAR(40) NOT NULL, description VARCHAR(200) NULL, type VARCHAR(10) NOT NULL DEFAULT 'percent', value INT NOT NULL, min_order INT NOT NULL DEFAULT 0, max_discount INT NULL, starts_at DATE NULL, expires_at DATE NULL, usage_limit INT NULL, per_customer_limit INT NULL DEFAULT 1, customer_id INT UNSIGNED NULL, first_order_only TINYINT(1) NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), UNIQUE KEY uq_code (code), KEY idx_customer (customer_id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS coupon_redemptions (id INT UNSIGNED NOT NULL AUTO_INCREMENT, coupon_id INT UNSIGNED NOT NULL, order_id INT UNSIGNED NOT NULL, customer_id INT UNSIGNED NULL, phone VARCHAR(40) NULL, discount INT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_coupon (coupon_id), KEY idx_customer (customer_id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS settings (k VARCHAR(60) NOT NULL, v TEXT NULL, PRIMARY KEY (k)) $t");
    }
    // orders: link to customer + coupon
    vh_ensure_column($db, 'orders', 'customer_id', 'INT UNSIGNED NULL', 'INTEGER NULL');
    vh_ensure_column($db, 'orders', 'coupon_code', 'VARCHAR(40) NULL', 'TEXT NULL');
    vh_ensure_column($db, 'orders', 'discount', 'INT NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0');
}

/* ---------- shop settings (admin → Settings; falls back to api/config.php) ---------- */
const VH_SETTING_KEYS = ['store_whatsapp', 'store_phone', 'notify_email', 'delivery_fee', 'free_delivery_over', 'whatsapp_message'];
function vh_settings(): array {
    static $s = null;
    if ($s !== null) return $s;
    $c = vh_cfg();
    $s = [
        'store_whatsapp' => (string)($c['store_whatsapp'] ?? ''),
        'store_phone' => '',
        'notify_email' => (string)($c['notify_email'] ?? ''),
        'delivery_fee' => (int)($c['delivery_fee'] ?? 0),
        'free_delivery_over' => 0,
        'whatsapp_message' => 'Hi Vape House! I have a question.',
    ];
    try {
        foreach (vh_pdo()->query('SELECT k, v FROM settings') as $r) {
            if (in_array($r['k'], VH_SETTING_KEYS, true) && $r['v'] !== null && $r['v'] !== '') {
                $s[$r['k']] = in_array($r['k'], ['delivery_fee', 'free_delivery_over'], true) ? (int)$r['v'] : $r['v'];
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
/** Public site settings → js/site-config.js (loaded on every page). */
function vh_write_site_config(): void {
    $s = vh_settings();
    $pub = [
        'whatsapp' => preg_replace('/\D+/', '', $s['store_whatsapp']),
        'whatsappMessage' => $s['whatsapp_message'],
        'phone' => $s['store_phone'],
        'deliveryFee' => max(0, (int)$s['delivery_fee']),
        'freeDeliveryOver' => max(0, (int)$s['free_delivery_over']),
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
    $cat = (string)($in['category'] ?? '');
    if (!isset(VH_CATEGORIES[$cat])) { $e['category'] = 'Choose a category.'; $cat = 'disposable'; }
    $p['category'] = $cat; $p['categoryLabel'] = VH_CATEGORIES[$cat];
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
    $a['date'] = vh_txt($in['date'] ?? '', 30) ?: date('M d, Y');
    $a['read'] = vh_txt($in['read'] ?? '', 30) ?: '4 min read';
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

/** Public product list = published snapshot + live stock. */
function vh_write_products_file(): void {
    $all = [];
    foreach (vh_pdo()->query("SELECT * FROM products WHERE status = 'published' AND published_data IS NOT NULL ORDER BY sort_order, id") as $r) {
        $p = json_decode($r['published_data'], true);
        if (!$p) continue;
        $p['inStock'] = $r['stock'] === null || (int)$r['stock'] > 0;
        if (!$p['inStock']) { $p['badge'] = 'Out of Stock'; $p['badgeType'] = 'none'; }
        $p['listed'] = (bool)$r['listed'];
        $all[] = $p;
    }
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
