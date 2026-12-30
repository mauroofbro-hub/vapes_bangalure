<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE — shared helpers for the API (not called directly)
   ------------------------------------------------------------------------- */
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'db.php') { http_response_code(404); exit; }

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function vh_respond(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function vh_config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $override = getenv('VH_CONFIG');
        if (($override === false || $override === '') && !empty($_SERVER['VH_CONFIG'])) {
            $override = (string)$_SERVER['VH_CONFIG'];
        }
        if ($override !== false && $override !== '' && !preg_match('#^(?:[A-Za-z]:[\\\\/]|/)#', $override)) {
            $root = dirname(__DIR__, 2);
            $candidate = $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $override);
            if (is_file($candidate)) $override = $candidate;
        }
        $path = ($override !== false && $override !== '' && is_file($override)) ? $override : (__DIR__ . '/config.php');
        $cfg = require $path;
    }
    return $cfg;
}

function vh_commercial_enabled(): bool {
    static $cached = null;
    if ($cached !== null) return $cached;
    $fallback = (bool)(vh_config()['commercial_enabled'] ?? true);
    try {
        $st = vh_db()->prepare("SELECT v FROM settings WHERE k = 'commercial_enabled'");
        $st->execute();
        $v = $st->fetchColumn();
        if ($v === '1' || $v === '0') {
            $cached = ($v === '1');
            return $cached;
        }
    } catch (Throwable $e) { /* settings table optional on read */ }
    $cached = $fallback;
    return $cached;
}

function vh_is_local_simulation(): bool {
    if (PHP_SAPI !== 'cli-server') return false;
    if (getenv('VH_LOCAL_DEV') !== '1' && ($_SERVER['VH_LOCAL_DEV'] ?? '') !== '1') return false;
    $addr = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($addr, ['127.0.0.1', '::1'], true)) return false;
    $c = vh_config();
    return !empty($c['simulate_transactions']) || getenv('VH_SIMULATE_TRANSACTIONS') === '1';
}

function vh_db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = vh_config();
    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    try {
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
            $pdo->exec("CREATE TABLE IF NOT EXISTS contact_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, phone TEXT, subject TEXT, message TEXT, page TEXT, ip_hash TEXT, status TEXT DEFAULT 'new', created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
            $pdo->exec("CREATE TABLE IF NOT EXISTS newsletter_subscribers (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE, source TEXT, ip_hash TEXT, subscribed INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
        } else {
            $pass = (string)($c['db_password'] ?? '');
            if ($pass === '' || $pass === 'PUT_DATABASE_PASSWORD_HERE' || $pass === 'YOUR_DATABASE_PASSWORD') {
                error_log('VAPE HOUSE API: database password not set in api/config.php');
                vh_respond(503, ['ok' => false, 'error' => 'Service is not configured yet.']);
            }
            $dsn = !empty($c['db_socket'])
                ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $c['db_socket'], $c['db_name'])
                : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'] ?? 'localhost', (int)($c['db_port'] ?? 3306), $c['db_name']);
            $pdo = new PDO($dsn, $c['db_user'], $pass, $opts);
        }
    } catch (Throwable $e) {
        error_log('VAPE HOUSE API: DB connection failed — ' . $e->getMessage());
        vh_respond(503, ['ok' => false, 'error' => 'Could not connect right now. Please try again shortly.']);
    }
    return $pdo;
}

/** Only accept JSON POSTs coming from this same website. */
function vh_read_request(): array {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        vh_respond(405, ['ok' => false, 'error' => 'Method not allowed.']);
    }
    $siteHost = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if ($origin !== '') {
        $originHost = parse_url($origin, PHP_URL_HOST);
        if (!$originHost || strcasecmp($originHost, $siteHost) !== 0) {
            vh_respond(403, ['ok' => false, 'error' => 'Forbidden.']);
        }
    } elseif ($referer !== '') {
        $refHost = parse_url($referer, PHP_URL_HOST);
        if (!$refHost || strcasecmp($refHost, $siteHost) !== 0) {
            vh_respond(403, ['ok' => false, 'error' => 'Forbidden.']);
        }
    }
    $ct = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    if ($ct !== '' && strpos($ct, 'application/json') === false) {
        vh_respond(415, ['ok' => false, 'error' => 'JSON request required.']);
    }
    $raw = file_get_contents('php://input', false, null, 0, 20000);
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) {
        vh_respond(400, ['ok' => false, 'error' => 'Invalid request.']);
    }
    // Honeypot: real visitors never fill this hidden field
    if (!empty($data['website'])) {
        vh_respond(200, ['ok' => true]);
    }
    return $data;
}

function vh_clean(?string $v, int $max): string {
    $v = trim((string)$v);
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr($v, 0, $max);
}

function vh_ip_hash(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return hash('sha256', vh_config()['ip_salt'] . '|' . $ip);
}

/** Simple spam limit: N submissions per visitor per 10 minutes, per table. */
function vh_rate_limit(PDO $db, string $table, string $ipHash): void {
    $allowedTables = ['contact_messages', 'newsletter_subscribers'];
    if (!in_array($table, $allowedTables, true)) {
        throw new InvalidArgumentException('Invalid rate limit table.');
    }
    $limit = (int)(vh_config()['rate_limit'] ?? 5);
    $isSqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $sql = $isSqlite
        ? "SELECT COUNT(*) FROM {$table} WHERE ip_hash = ? AND created_at > datetime('now', '-10 minutes')"
        : "SELECT COUNT(*) FROM {$table} WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)";
    $stmt = $db->prepare($sql);
    $stmt->execute([$ipHash]);
    if ((int)$stmt->fetchColumn() >= $limit) {
        vh_respond(429, ['ok' => false, 'error' => 'Too many attempts. Please try again in a few minutes.']);
    }
}
