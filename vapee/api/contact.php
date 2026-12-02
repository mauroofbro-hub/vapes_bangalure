<?php
/* POST /api/contact.php  — saves a Contact page message */
declare(strict_types=1);
require __DIR__ . '/db.php';

$in = vh_read_request();

$name    = vh_clean($in['name'] ?? '', 120);
$email   = vh_clean($in['email'] ?? '', 190);
$phone   = vh_clean($in['phone'] ?? '', 40);
$subject = vh_clean($in['subject'] ?? '', 40);
$message = vh_clean($in['message'] ?? '', 5000);
$page    = vh_clean($in['page'] ?? '', 120);

$allowedSubjects = ['general', 'order', 'product', 'wholesale', 'delivery'];

if ($name === '' || $message === '') {
    vh_respond(422, ['ok' => false, 'error' => 'Please fill in your name and message.']);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    vh_respond(422, ['ok' => false, 'error' => 'Please enter a valid email address.']);
}
if (!in_array($subject, $allowedSubjects, true)) {
    $subject = 'general';
}

$db = vh_db();
$ipHash = vh_ip_hash();
vh_rate_limit($db, 'contact_messages', $ipHash);

try {
    $stmt = $db->prepare(
        'INSERT INTO contact_messages (name, email, phone, subject, message, page, ip_hash)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$name, $email, $phone !== '' ? $phone : null, $subject, $message, $page ?: null, $ipHash]);
} catch (Throwable $e) {
    error_log('VAPE HOUSE API: contact insert failed — ' . $e->getMessage());
    vh_respond(500, ['ok' => false, 'error' => 'Something went wrong. Please try again.']);
}

vh_respond(200, ['ok' => true, 'message' => 'Thanks! We’ve received your message and will reply within 24 hours.']);
