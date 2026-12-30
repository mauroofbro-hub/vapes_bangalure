<?php
/* POST /api/subscribe.php  — saves a newsletter sign-up */
declare(strict_types=1);
require __DIR__ . '/db.php';

$in = vh_read_request();

$email  = mb_strtolower(vh_clean($in['email'] ?? '', 190));
$source = vh_clean($in['source'] ?? '', 40);

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    vh_respond(422, ['ok' => false, 'error' => 'Please enter a valid email address.']);
}

$db = vh_db();
$ipHash = vh_ip_hash();
vh_rate_limit($db, 'newsletter_subscribers', $ipHash);

try {
    // New email → insert. Existing email → mark subscribed again (no duplicate rows).
    $isSqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $sql = $isSqlite
        ? 'INSERT INTO newsletter_subscribers (email, source, ip_hash) VALUES (?, ?, ?) ON CONFLICT(email) DO UPDATE SET subscribed = 1'
        : 'INSERT INTO newsletter_subscribers (email, source, ip_hash) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE subscribed = 1';
    $stmt = $db->prepare($sql);
    $stmt->execute([$email, $source ?: null, $ipHash]);
} catch (Throwable $e) {
    error_log('VAPE HOUSE API: subscribe insert failed — ' . $e->getMessage());
    vh_respond(500, ['ok' => false, 'error' => 'Something went wrong. Please try again.']);
}

vh_respond(200, ['ok' => true, 'message' => 'You’re subscribed! Watch your inbox for deals and new arrivals.']);
