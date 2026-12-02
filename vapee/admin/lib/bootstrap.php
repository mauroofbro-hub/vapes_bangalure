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
        $file = getenv('VH_CONFIG') ?: VH_SITE_ROOT . '/api/config.php';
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
        $pdo = new PDO('sqlite:' . $c['db_path'], null, null, $opts);
    } else {
        if (($c['db_password'] ?? '') === '' || $c['db_password'] === 'PUT_DATABASE_PASSWORD_HERE') {
            throw new RuntimeException('The database password has not been set in api/config.php yet.');
        }
        $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $c['db_socket'], $c['db_name']);
        $pdo = new PDO($dsn, $c['db_user'], $c['db_password'], $opts);
    }
    vh_migrate($pdo);
    return $pdo;
}
function vh_is_sqlite(): bool { return (vh_cfg()['db_driver'] ?? 'mysql') === 'sqlite'; }
function vh_now(): string { return gmdate('Y-m-d H:i:s'); }

function vh_migrate(PDO $db): void {
    vh_store_migrate($db);
    if (vh_is_sqlite()) {
        $db->exec('CREATE TABLE IF NOT EXISTS admin_users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, created_at TEXT NOT NULL, last_login_at TEXT)');
        $db->exec('CREATE TABLE IF NOT EXISTS cms_content (content_key TEXT PRIMARY KEY, value TEXT, is_reset INTEGER NOT NULL DEFAULT 0, updated_at TEXT NOT NULL, updated_by TEXT, published_at TEXT)');
        $db->exec('CREATE TABLE IF NOT EXISTS admin_login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, ip_hash TEXT NOT NULL, created_at TEXT NOT NULL)');
        $db->exec('CREATE TABLE IF NOT EXISTS contact_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, phone TEXT, subject TEXT, message TEXT, page TEXT, ip_hash TEXT, status TEXT DEFAULT \'new\', created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE IF NOT EXISTS newsletter_subscribers (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE, source TEXT, ip_hash TEXT, subscribed INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        return;
    }
    $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $db->exec("CREATE TABLE IF NOT EXISTS admin_users (id INT UNSIGNED NOT NULL AUTO_INCREMENT, username VARCHAR(60) NOT NULL, password_hash VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, last_login_at DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY uq_username (username)) $t");
    $db->exec("CREATE TABLE IF NOT EXISTS cms_content (content_key VARCHAR(190) NOT NULL, value MEDIUMTEXT NULL, is_reset TINYINT(1) NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL, updated_by VARCHAR(60) NULL, published_at DATETIME NULL, PRIMARY KEY (content_key)) $t");
    $db->exec("CREATE TABLE IF NOT EXISTS admin_login_attempts (id INT UNSIGNED NOT NULL AUTO_INCREMENT, ip_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (id), KEY idx_ip_time (ip_hash, created_at)) $t");
    // the website form tables too (same as api/setup.sql) — so no manual SQL is needed
    $db->exec("CREATE TABLE IF NOT EXISTS contact_messages (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(40) NULL, subject VARCHAR(40) NOT NULL, message TEXT NOT NULL, page VARCHAR(120) NULL, ip_hash CHAR(64) NULL, status ENUM('new','read','replied') NOT NULL DEFAULT 'new', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_created (created_at), KEY idx_ip_time (ip_hash, created_at)) $t");
    $db->exec("CREATE TABLE IF NOT EXISTS newsletter_subscribers (id INT UNSIGNED NOT NULL AUTO_INCREMENT, email VARCHAR(190) NOT NULL, source VARCHAR(40) NULL, ip_hash CHAR(64) NULL, subscribed TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id), UNIQUE KEY uq_email (email), KEY idx_ip_time (ip_hash, created_at)) $t");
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

function vh_user(): ?string { return $_SESSION['admin_user'] ?? null; }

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
