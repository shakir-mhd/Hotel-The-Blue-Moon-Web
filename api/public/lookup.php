<?php
/**
 * Public Endpoint: Guest Reservation & Invoice Lookup
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
requireMethod('POST');

$input = getJsonInput();
$ref = trim((string) ($input['reference'] ?? ''));
$contact = trim((string) ($input['contact'] ?? ''));

if ($ref === '' || $contact === '') {
    jsonResponse(['found' => false, 'message' => 'Booking reference and email/phone are required.'], 400);
}

$digits = preg_replace('/[^0-9]/', '', $ref);
if (preg_match('/^BMN-(\d+)/i', $ref, $m)) {
    $bookingId = (int) $m[1];
} elseif ($digits !== '') {
    $bookingId = (int) $digits;
} else {
    jsonResponse(['found' => false, 'message' => 'Invalid booking reference format.']);
}

if ($bookingId <= 0) {
    jsonResponse(['found' => false, 'message' => 'Invalid booking reference number.']);
}

try {
    $pdo = getPdo();
    $stmt = $pdo->prepare(
        "SELECT b.booking_id, b.booking_status AS status, b.room_no, r.room_type,
                b.check_in_date, b.check_out_date, b.period,
                c.name AS guest_name, c.email AS guest_email, c.phone AS guest_phone,
                i.invoice_id, i.invoice_date, i.amount AS invoice_amount
         FROM booking b
         JOIN customer c ON b.customer_id = c.customer_id
         JOIN room r ON b.room_no = r.room_no
         LEFT JOIN invoice i ON b.booking_id = i.booking_id
         WHERE b.booking_id = ?
         LIMIT 1"
    );
    $stmt->execute([$bookingId]);
    $row = $stmt->fetch();

    if (!$row) {
        jsonResponse(['found' => false, 'message' => 'No reservation found matching that reference and email/phone number.']);
    }

    $contactLower = strtolower($contact);
    $contactDigits = preg_replace('/[^0-9]/', '', $contact);
    $dbEmailLower = strtolower((string) $row['guest_email']);
    $dbPhoneDigits = preg_replace('/[^0-9]/', '', (string) $row['guest_phone']);

    $emailMatch = ($contactLower === $dbEmailLower);
    $phoneMatch = ($contactDigits !== '' && strlen($contactDigits) >= 7 && $contactDigits === $dbPhoneDigits);

    if (!$emailMatch && !$phoneMatch) {
        jsonResponse(['found' => false, 'message' => 'No reservation found matching that reference and email/phone number.']);
    }

    jsonResponse([
        'found' => true,
        'booking_id' => (int) $row['booking_id'],
        'booking_reference' => formatBookingRef((int) $row['booking_id']),
        'status' => $row['status'],
        'room_no' => $row['room_no'],
        'room_type' => $row['room_type'],
        'check_in_date' => $row['check_in_date'],
        'check_out_date' => $row['check_out_date'],
        'period' => $row['period'],
        'guest_name' => $row['guest_name'],
        'guest_email' => $row['guest_email'],
        'guest_phone' => $row['guest_phone'],
        'invoice_id' => $row['invoice_id'] ? (int) $row['invoice_id'] : null,
        'invoice_date' => $row['invoice_date'],
        'invoice_amount' => (float) ($row['invoice_amount'] ?? 0),
    ]);
} catch (Throwable $e) {
    jsonResponse(['found' => false, 'message' => 'Lookup service temporarily unavailable.'], 500);
}
