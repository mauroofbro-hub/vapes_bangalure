<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE CMS — core: config, database, session, login, CSRF
   ------------------------------------------------------------------------- */
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }

define('VH_SITE_ROOT', realpath(__DIR__ . '/../..'));
define('VH_ADMIN_DIR', realpath(__DIR__ . '/..'));
define('VH_UPLOAD_DIR', VH_SITE_ROOT . '/uploads/cms');
define('VH_UPLOAD_URL', '/uploads/cms');

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');

/* ---------- config ---------- */
function vh_cfg(): array {
    static $c = null;
    if ($c === null) {
        $override = getenv('VH_CONFIG');
        if (($override === false || $override === '') && !empty($_SERVER['VH_CONFIG'])) {
            $override = (string)$_SERVER['VH_CONFIG'];
        }
        if ($override !== false && $override !== '' && !preg_match('#^(?:[A-Za-z]:[\\\\/]|/)#', $override)) {
            $root = dirname(VH_SITE_ROOT);
            $candidate = $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $override);
            if (is_file($candidate)) $override = $candidate;
        }
        $file = ($override !== false && $override !== '' && is_file($override)) ? $override : VH_SITE_ROOT . '/api/config.php';
        $c = require $file;
    }
    return $c;
}

/* ---------- database ---------- */
function vh_pdo(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = vh_cfg();
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
    if (($c['db_driver'] ?? 'mysql') === 'sqlite') {
        $dbPath = (string)($c['db_path'] ?? '');
        if ($dbPath === '') {
            throw new RuntimeException('SQLite db_path is not configured.');
        }
        $dir = dirname($dbPath);
        if ($dir !== '' && !is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $pdo = new PDO('sqlite:' . $dbPath, null, null, $opts);
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA foreign_keys = ON;');
    } else {
        $pass = (string)($c['db_password'] ?? '');
        if ($pass === '' || $pass === 'PUT_DATABASE_PASSWORD_HERE' || $pass === 'YOUR_DATABASE_PASSWORD') {
            throw new RuntimeException('The database password has not been set in api/config.php yet.');
        }
        $dsn = !empty($c['db_socket'])
            ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $c['db_socket'], $c['db_name'])
            : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'] ?? 'localhost', (int)($c['db_port'] ?? 3306), $c['db_name']);
        $pdo = new PDO($dsn, $c['db_user'], $pass, $opts);
    }
    vh_migrate($pdo);
    return $pdo;
}
function vh_is_sqlite(): bool { return (vh_cfg()['db_driver'] ?? 'mysql') === 'sqlite'; }
function vh_now(): string { return gmdate('Y-m-d H:i:s'); }

const VH_ADMIN_ROLES = [
    'super_admin' => 'Super Admin',
    'manager'     => 'Store Manager',
    'editor'      => 'Content Editor',
    'viewer'      => 'Read-Only Viewer',
];

function vh_migrate(PDO $db): void {
    vh_store_migrate($db);
    if (vh_is_sqlite()) {
        $db->exec('CREATE TABLE IF NOT EXISTS admin_users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT \'super_admin\', status TEXT NOT NULL DEFAULT \'active\', email TEXT NULL, created_at TEXT NOT NULL, last_login_at TEXT)');
        $db->exec('CREATE TABLE IF NOT EXISTS cms_content (content_key TEXT PRIMARY KEY, value TEXT, is_reset INTEGER NOT NULL DEFAULT 0, updated_at TEXT NOT NULL, updated_by TEXT, published_at TEXT)');
        $db->exec('CREATE TABLE IF NOT EXISTS admin_login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, ip_hash TEXT NOT NULL, created_at TEXT NOT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS admin_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, admin_user TEXT NOT NULL, role TEXT NOT NULL DEFAULT \'super_admin\', action TEXT NOT NULL, target_type TEXT NULL, target_id TEXT NULL, details TEXT NULL, ip_hash TEXT NULL, created_at TEXT NOT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS contact_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, phone TEXT, subject TEXT, message TEXT, page TEXT, ip_hash TEXT, status TEXT DEFAULT \'new\', created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE IF NOT EXISTS newsletter_subscribers (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE, source TEXT, ip_hash TEXT, subscribed INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    } else {
        $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $db->exec("CREATE TABLE IF NOT EXISTS admin_users (id INT UNSIGNED NOT NULL AUTO_INCREMENT, username VARCHAR(60) NOT NULL, password_hash VARCHAR(255) NOT NULL, role VARCHAR(30) NOT NULL DEFAULT 'super_admin', status VARCHAR(20) NOT NULL DEFAULT 'active', email VARCHAR(190) NULL, created_at DATETIME NOT NULL, last_login_at DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY uq_username (username)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS cms_content (content_key VARCHAR(190) NOT NULL, value MEDIUMTEXT NULL, is_reset TINYINT(1) NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL, updated_by VARCHAR(60) NULL, published_at DATETIME NULL, PRIMARY KEY (content_key)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS admin_login_attempts (id INT UNSIGNED NOT NULL AUTO_INCREMENT, ip_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (id), KEY idx_ip_time (ip_hash, created_at)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS admin_audit_logs (id INT UNSIGNED NOT NULL AUTO_INCREMENT, admin_user VARCHAR(60) NOT NULL, role VARCHAR(30) NOT NULL DEFAULT 'super_admin', action VARCHAR(80) NOT NULL, target_type VARCHAR(40) NULL, target_id VARCHAR(120) NULL, details TEXT NULL, ip_hash CHAR(64) NULL, created_at DATETIME NOT NULL, PRIMARY KEY (id), KEY idx_created (created_at)) $t");
        // the website form tables too (same as api/setup.sql) — so no manual SQL is needed
        $db->exec("CREATE TABLE IF NOT EXISTS contact_messages (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(40) NULL, subject VARCHAR(40) NOT NULL, message TEXT NOT NULL, page VARCHAR(120) NULL, ip_hash CHAR(64) NULL, status ENUM('new','read','replied') NOT NULL DEFAULT 'new', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_created (created_at), KEY idx_ip_time (ip_hash, created_at)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS newsletter_subscribers (id INT UNSIGNED NOT NULL AUTO_INCREMENT, email VARCHAR(190) NOT NULL, source VARCHAR(40) NULL, ip_hash CHAR(64) NULL, subscribed TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id), UNIQUE KEY uq_email (email), KEY idx_ip_time (ip_hash, created_at)) $t");
    }
    vh_ensure_column($db, 'admin_users', 'role', "VARCHAR(30) NOT NULL DEFAULT 'super_admin'", "TEXT NOT NULL DEFAULT 'super_admin'");
    vh_ensure_column($db, 'admin_users', 'status', "VARCHAR(20) NOT NULL DEFAULT 'active'", "TEXT NOT NULL DEFAULT 'active'");
    vh_ensure_column($db, 'admin_users', 'email', 'VARCHAR(190) NULL', 'TEXT NULL');
}

/* ---------- session ---------- */
function vh_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('vh_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/admin', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    // idle timeout: 2 hours
    if (isset($_SESSION['seen']) && time() - $_SESSION['seen'] > 7200) { $_SESSION = []; session_regenerate_id(true); }
    $_SESSION['seen'] = time();
}

function vh_csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function vh_csrf_ok(?string $t): bool { return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t); }

function vh_user(): ?string {
    $u = $_SESSION['admin_user'] ?? null;
    if (!$u) return null;
    $rec = vh_user_record($u);
    if (!$rec || ($rec['status'] ?? 'active') !== 'active') {
        unset($_SESSION['admin_user'], $_SESSION['admin_role']);
        return null;
    }
    $_SESSION['admin_role'] = $rec['role'] ?? 'super_admin';
    return $rec['username'];
}

function vh_user_record(?string $username = null): ?array {
    static $cache = [];
    $u = $username ?? ($_SESSION['admin_user'] ?? null);
    if (!$u) return null;
    if (array_key_exists($u, $cache)) return $cache[$u];
    try {
        $st = vh_pdo()->prepare('SELECT id, username, role, status, email, created_at, last_login_at FROM admin_users WHERE username = ?');
        $st->execute([$u]);
        $row = $st->fetch() ?: null;
        $cache[$u] = $row;
        return $row;
    } catch (Throwable $e) {
        return null;
    }
}

function vh_user_role(): string {
    if (!empty($_SESSION['admin_role']) && isset(VH_ADMIN_ROLES[$_SESSION['admin_role']])) {
        return $_SESSION['admin_role'];
    }
    $rec = vh_user_record();
    $role = $rec['role'] ?? 'super_admin';
    return isset(VH_ADMIN_ROLES[$role]) ? $role : 'viewer';
}

function vh_can(string $cap): bool {
    if (!vh_user()) return false;
    $role = vh_user_role();
    if ($role === 'super_admin') return true;
    $matrix = [
        'manager' => ['dashboard', 'orders', 'products', 'categories', 'brands', 'coupons', 'customers', 'customers_pii', 'messages', 'subscribers', 'media', 'posts', 'pages', 'deals_cms', 'faqs', 'seo', 'publish'],
        'editor'  => ['dashboard', 'products', 'categories', 'brands', 'media', 'posts', 'pages', 'deals_cms', 'faqs', 'seo', 'publish'],
        'viewer'  => ['dashboard', 'view_only'],
    ];
    return in_array($cap, $matrix[$role] ?? [], true);
}

function vh_audit(string $action, string $targetType = '', string $targetId = '', string $details = ''): void {
    try {
        $u = $_SESSION['admin_user'] ?? 'system';
        $role = $_SESSION['admin_role'] ?? 'super_admin';
        vh_pdo()->prepare('INSERT INTO admin_audit_logs (admin_user, role, action, target_type, target_id, details, ip_hash, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                mb_substr((string)$u, 0, 60),
                mb_substr((string)$role, 0, 30),
                mb_substr($action, 0, 80),
                mb_substr($targetType, 0, 40),
                mb_substr($targetId, 0, 120),
                mb_substr($details, 0, 1000),
                vh_ip_hash_admin(),
                vh_now(),
            ]);
    } catch (Throwable $e) { /* never break primary request if audit log fails */ }
}

function vh_users_exist(): bool {
    return (int)vh_pdo()->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() > 0;
}

function vh_ip_hash_admin(): string {
    return hash('sha256', (vh_cfg()['ip_salt'] ?? '') . '|admin|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}
function vh_too_many_logins(): bool {
    $since = gmdate('Y-m-d H:i:s', time() - 900);
    $st = vh_pdo()->prepare('SELECT COUNT(*) FROM admin_login_attempts WHERE ip_hash = ? AND created_at > ?');
    $st->execute([vh_ip_hash_admin(), $since]);
    return (int)$st->fetchColumn() >= 8;
}
function vh_log_failed_login(): void {
    vh_pdo()->prepare('INSERT INTO admin_login_attempts (ip_hash, created_at) VALUES (?, ?)')->execute([vh_ip_hash_admin(), vh_now()]);
}

/* ---------- content ---------- */
function vh_manifest(): array {
    static $m = null;
    if ($m === null) $m = json_decode((string)file_get_contents(VH_ADMIN_DIR . '/manifest.json'), true) ?: ['pages' => [], 'global' => [], 'all_files' => []];
    return $m;
}
/** key => field definition (with page/section info) */
function vh_fields(): array {
    static $f = null;
    if ($f !== null) return $f;
    $f = [];
    $m = vh_manifest();
    foreach ($m['global'] as $sec) foreach ($sec['fields'] as $fd) $f[$fd['key']] = $fd + ['page' => 'global', 'section' => $sec['label']];
    foreach ($m['pages'] as $p) foreach ($p['sections'] as $sec) foreach ($sec['fields'] as $fd) $f[$fd['key']] = $fd + ['page' => $p['id'], 'section' => $sec['label']];
    return $f;
}
/** Saved values from the database: key => ['value'=>decoded, 'is_reset'=>bool, 'pending'=>bool] */
function vh_saved(): array {
    $out = [];
    foreach (vh_pdo()->query('SELECT content_key, value, is_reset, updated_at, published_at FROM cms_content') as $r) {
        $v = $r['value'];
        $dec = json_decode((string)$v, true);
        $out[$r['content_key']] = [
            'value'   => is_array($dec) && isset($dec['__img']) ? ['src' => $dec['src'] ?? '', 'alt' => $dec['alt'] ?? ''] : $v,
            'is_reset'=> (bool)$r['is_reset'],
            'pending' => $r['published_at'] === null || $r['updated_at'] > $r['published_at'],
        ];
    }
    return $out;
}
function vh_pending_count(): int {
    return (int)vh_pdo()->query('SELECT COUNT(*) FROM cms_content WHERE published_at IS NULL OR updated_at > published_at')->fetchColumn()
        + vh_store_pending();
}

/**
 * Check that an uploaded file really is an image we accept.
 * Returns the file extension to use (jpg/png/webp/gif/avif) or null.
 * AVIF is also recognised by its file signature, because older servers'
 * file-type databases don't always know AVIF yet.
 */
function vh_detect_image(string $path): ?string {
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif'];
    $head = (string)@file_get_contents($path, false, null, 0, 32);
    // AVIF = ISO-BMFF "ftyp" box with brand avif/avis (or listed as a compatible brand)
    $isAvif = strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp'
        && (in_array(substr($head, 8, 4), ['avif', 'avis'], true) || str_contains(substr($head, 16), 'avif'));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
    if ($isAvif) return 'avif';
    $ext = $allowed[$mime] ?? null;
    if (!$ext || $ext === 'avif') return null;          // "avif" without the real signature → reject
    return @getimagesize($path) ? $ext : null;           // decode check for jpg/png/webp/gif
}

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/customer.php';

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
