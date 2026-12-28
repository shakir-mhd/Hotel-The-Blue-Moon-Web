<?php
/**
 * Public Endpoint: Submit Contact Inquiry
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
requireMethod('POST');

$input = getJsonInput();
$name = trim((string) ($input['name'] ?? ''));
$email = strtolower(trim((string) ($input['email'] ?? '')));
$phone = trim((string) ($input['phone'] ?? ''));
$subject = trim((string) ($input['subject'] ?? ''));
$message = trim((string) ($input['message'] ?? ''));

if ($name === '' || strlen($name) > 140) {
    jsonResponse(['success' => false, 'error' => 'Please enter your name.'], 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(['success' => false, 'error' => 'Please enter a valid email address.'], 400);
}
if ($subject === '' || strlen($subject) > 250) {
    jsonResponse(['success' => false, 'error' => 'Please enter a subject.'], 400);
}
if (strlen($message) > 3000) {
    jsonResponse(['success' => false, 'error' => 'Message is too long (max 3000 characters).'], 400);
}

try {
    $pdo = getPdo();
    $stmt = $pdo->prepare(
        'INSERT INTO contact_messages (name, email, phone, subject, message) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$name, $email, $phone !== '' ? $phone : null, $subject, $message]);

    jsonResponse(['success' => true, 'message' => 'Inquiry received successfully.'], 201);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'Could not save message right now.'], 500);
}
