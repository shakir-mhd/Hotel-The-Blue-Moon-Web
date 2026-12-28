<?php
/**
 * Public Endpoint: Create Online Guest Reservation (Server-Side Tariff + Anti-Overbooking Lock)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
requireMethod('POST');

$input = getJsonInput();
$name = trim((string) ($input['name'] ?? ''));
$email = strtolower(trim((string) ($input['email'] ?? '')));
$phone = trim((string) ($input['phone'] ?? ''));
$roomType = strtolower(trim((string) ($input['room_type'] ?? 'single')));
$checkIn = trim((string) ($input['check_in'] ?? ''));
$checkOut = trim((string) ($input['check_out'] ?? ''));
$period = strtolower(trim((string) ($input['period'] ?? 'night')));

if ($name === '' || strlen($name) > 140) {
    jsonResponse(['success' => false, 'error' => 'Please enter a valid full name.'], 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(['success' => false, 'error' => 'Please enter a valid email address.'], 400);
}
if (!preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)) {
    jsonResponse(['success' => false, 'error' => 'Please enter a valid phone number.'], 400);
}
if (!in_array($roomType, ['single', 'double', 'suite', 'family'], true)) {
    jsonResponse(['success' => false, 'error' => 'Invalid room category selected.'], 400);
}
if (!in_array($period, ['night', 'day'], true)) {
    jsonResponse(['success' => false, 'error' => 'Invalid stay period selected.'], 400);
}

$todayStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
if ($checkIn < $todayStr) {
    jsonResponse(['success' => false, 'error' => 'Check-in date cannot be in the past.'], 400);
}

try {
    $pdo = getPdo();
    $pdo->beginTransaction();

    $roomStmt = $pdo->prepare(
        "SELECT r.room_no
         FROM room r
         WHERE r.room_type = ?
           AND NOT EXISTS (
               SELECT 1
               FROM booking b
               WHERE b.room_no = r.room_no
                 AND b.booking_status IN ('pending', 'confirmed', 'checked_in')
                 AND b.check_in_date < ?
                 AND b.check_out_date > ?
           )
         ORDER BY (r.status = 'available') DESC, r.room_no ASC
         LIMIT 1
         FOR UPDATE"
    );
    $roomStmt->execute([$roomType, $checkOut, $checkIn]);
    $roomRow = $roomStmt->fetch();

    if (!$roomRow) {
        $pdo->rollBack();
        jsonResponse([
            'success' => false,
            'error' => 'No rooms of the selected category are available for those dates. Please pick different dates or another room type.',
        ], 409);
    }

    $roomNo = $roomRow['room_no'];
    $bill = computeAuthoritativeStayPricing($pdo, $roomNo, $period, $checkIn, $checkOut);

    $custStmt = $pdo->prepare('SELECT customer_id FROM customer WHERE email = ? LIMIT 1 FOR UPDATE');
    $custStmt->execute([$email]);
    $custRow = $custStmt->fetch();

    if ($custRow) {
        $customerId = (int) $custRow['customer_id'];
        $updCust = $pdo->prepare('UPDATE customer SET name = ?, phone = ? WHERE customer_id = ?');
        $updCust->execute([$name, $phone, $customerId]);
    } else {
        $generatedNic = 'NIC-' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT) . 'V';
        $randomHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
        $insCust = $pdo->prepare(
            'INSERT INTO customer (name, national_id, address, email, phone, username, password_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insCust->execute([$name, $generatedNic, 'Online Web Reservation Guest', $email, $phone, $email, $randomHash]);
        $customerId = (int) $pdo->lastInsertId();
    }

    $insBooking = $pdo->prepare(
        "INSERT INTO booking (customer_id, room_no, booking_status, check_in_date, check_out_date, period)
         VALUES (?, ?, 'pending', ?, ?, ?)"
    );
    $insBooking->execute([$customerId, $roomNo, $checkIn, $checkOut, $period]);
    $bookingId = (int) $pdo->lastInsertId();

    $insInvoice = $pdo->prepare('INSERT INTO invoice (booking_id, invoice_date, amount) VALUES (?, NOW(), ?)');
    $insInvoice->execute([$bookingId, $bill['total']]);
    $invoiceId = (int) $pdo->lastInsertId();

    $pdo->commit();

    jsonResponse([
        'success' => true,
        'booking_id' => $bookingId,
        'booking_reference' => formatBookingRef($bookingId),
        'invoice_id' => $invoiceId,
        'room_no' => $roomNo,
        'subtotal' => $bill['subtotal'],
        'tax' => $bill['tax'],
        'amount' => $bill['total'],
    ], 201);
} catch (InvalidArgumentException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => 'Could not complete reservation right now.'], 500);
}
