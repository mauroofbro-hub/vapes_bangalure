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
        $cfg = require __DIR__ . '/config.php';
    }
    return $cfg;
}

function vh_db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = vh_config();
    if (($c['db_password'] ?? '') === '' || $c['db_password'] === 'PUT_DATABASE_PASSWORD_HERE') {
        error_log('VAPE HOUSE API: database password not set in api/config.php');
        vh_respond(503, ['ok' => false, 'error' => 'Service is not configured yet.']);
    }
    $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $c['db_socket'], $c['db_name']);
    try {
        $pdo = new PDO($dsn, $c['db_user'], $c['db_password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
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
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        $originHost = parse_url($origin, PHP_URL_HOST);
        $siteHost   = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
        if (!$originHost || strcasecmp($originHost, $siteHost) !== 0) {
            vh_respond(403, ['ok' => false, 'error' => 'Forbidden.']);
        }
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
    $limit = (int)(vh_config()['rate_limit'] ?? 5);
    $stmt = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)");
    $stmt->execute([$ipHash]);
    if ((int)$stmt->fetchColumn() >= $limit) {
        vh_respond(429, ['ok' => false, 'error' => 'Too many attempts. Please try again in a few minutes.']);
    }
}
