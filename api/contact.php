<?php
/**
 * Contact form endpoint: validates, stores the message in MySQL and emails a
 * notification (if mail is enabled).
 *
 *   POST {"name", "email", "topic"?, "message", "_honey"?}
 */
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
boot_api();
require_method('POST');

$body = read_json();
if (clean_text($body['_honey'] ?? '', 100) !== '') {
    json_response(['ok' => true]); // bot: pretend success, store nothing
}

$name = clean_text($body['name'] ?? '', 120);
$email = strtolower(clean_text($body['email'] ?? '', 160));
$topic = clean_text($body['topic'] ?? '', 60);
$message = clean_text($body['message'] ?? '', 2000);

$errors = [];
if (mb_strlen($name) < 2) {
    $errors['name'] = 'Please enter your name (at least 2 characters).';
}
if (!valid_email($email)) {
    $errors['email'] = "That email address doesn't look right.";
}
if (mb_strlen($message) < 10) {
    $errors['message'] = 'Please write a message (at least 10 characters).';
}
if ($errors) {
    json_error('Please fix the highlighted fields.', 422, ['errors' => $errors]);
}

if (!rate_limit('contact', 5, 3600)) {
    json_error('You have sent several messages recently. Please try again later or email directly.', 429);
}

db_query(
    'INSERT INTO contact_messages (name, email, topic, message, ip_hash) VALUES (:n, :e, :t, :m, :ip)',
    ['n' => $name, 'e' => $email, 't' => $topic ?: null, 'm' => $message, 'ip' => hash_ip(client_ip())]
);
$id = (int) db()->lastInsertId();

$sent = Mailer::notifyOwner('Portfolio: ' . ($topic ?: 'New message') . ' from ' . $name, [
    'Name' => $name,
    'Email' => $email,
    'Topic' => $topic,
    'Message' => $message,
], $email, $name);
if ($sent) {
    db_query('UPDATE contact_messages SET email_sent = 1 WHERE id = :id', ['id' => $id]);
}

json_response(['ok' => true]);
