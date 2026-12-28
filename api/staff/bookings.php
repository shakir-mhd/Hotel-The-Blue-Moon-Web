<?php
/**
 * Staff Endpoint: Reservation Status Transitions & Walk-In Check-in
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
requireMethod('POST');

$user = requireStaffAuth(['manager', 'receptionist']);
requireCsrfToken();

$input = getJsonInput();
$action = strtolower(trim((string) ($input['action'] ?? '')));

try {
    $pdo = getPdo();

    if ($action === 'update_status') {
        $bookingId = (int) ($input['booking_id'] ?? 0);
        $newStatus = strtolower(trim((string) ($input['new_status'] ?? '')));

        if ($bookingId <= 0 || !in_array($newStatus, ['confirmed', 'checked_in', 'checked_out', 'cancelled'], true)) {
            jsonResponse(['success' => false, 'error' => 'Invalid booking ID or status.'], 400);
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT booking_id, room_no, booking_status FROM booking WHERE booking_id = ? LIMIT 1 FOR UPDATE');
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch();

        if (!$booking) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'error' => 'Booking not found.'], 404);
        }

        $roomNo = $booking['room_no'];

        if ($newStatus === 'checked_in') {
            $rStmt = $pdo->prepare('SELECT status FROM room WHERE room_no = ? LIMIT 1 FOR UPDATE');
            $rStmt->execute([$roomNo]);
            $rRow = $rStmt->fetch();
            if ($rRow && $rRow['status'] === 'occupied') {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'error' => "Room {$roomNo} is currently occupied."], 409);
            }
            $pdo->prepare("UPDATE room SET status = 'occupied' WHERE room_no = ?")->execute([$roomNo]);
        } elseif ($newStatus === 'checked_out') {
            $pdo->prepare("UPDATE room SET status = 'maintenance' WHERE room_no = ?")->execute([$roomNo]);
        } elseif ($newStatus === 'cancelled') {
            $pdo->prepare("UPDATE room SET status = 'available' WHERE room_no = ? AND status = 'reserved'")->execute([$roomNo]);
        }

        $pdo->prepare('UPDATE booking SET booking_status = ? WHERE booking_id = ?')->execute([$newStatus, $bookingId]);
        $pdo->commit();

        jsonResponse([
            'success' => true,
            'booking_id' => $bookingId,
            'room_no' => $roomNo,
            'new_status' => $newStatus,
        ]);
    }

    if ($action === 'walkin') {
        $name = trim((string) ($input['name'] ?? ''));
        $nic = trim((string) ($input['national_id'] ?? ''));
        $address = trim((string) ($input['address'] ?? 'Hotel Walk-in Guest')) ?: 'Hotel Walk-in Guest';
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ''));
        $roomNo = trim((string) ($input['room_no'] ?? ''));
        $checkIn = trim((string) ($input['check_in'] ?? ''));
        $checkOut = trim((string) ($input['check_out'] ?? ''));
        $period = strtolower(trim((string) ($input['period'] ?? 'night')));

        if ($name === '' || $nic === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $roomNo === '' || $checkIn === '' || $checkOut === '') {
            jsonResponse(['success' => false, 'error' => 'Please complete all required guest and stay fields.'], 400);
        }

        $pdo->beginTransaction();

        $rStmt = $pdo->prepare('SELECT room_no, status FROM room WHERE room_no = ? LIMIT 1 FOR UPDATE');
        $rStmt->execute([$roomNo]);
        $rRow = $rStmt->fetch();
        if (!$rRow) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'error' => 'Selected room does not exist.'], 404);
        }
        if ($rRow['status'] !== 'available') {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'error' => "Room {$roomNo} is not available for immediate walk-in check-in."], 409);
        }

        $overlapStmt = $pdo->prepare(
            "SELECT 1 FROM booking
             WHERE room_no = ? AND booking_status IN ('confirmed', 'checked_in')
               AND check_in_date < ? AND check_out_date > ?
             LIMIT 1"
        );
        $overlapStmt->execute([$roomNo, $checkOut, $checkIn]);
        if ($overlapStmt->fetch()) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'error' => "Room {$roomNo} already has an overlapping active reservation for these dates."], 409);
        }

        $bill = computeAuthoritativeStayPricing($pdo, $roomNo, $period, $checkIn, $checkOut);

        $cStmt = $pdo->prepare('SELECT customer_id FROM customer WHERE email = ? OR national_id = ? LIMIT 1 FOR UPDATE');
        $cStmt->execute([$email, $nic]);
        $cRow = $cStmt->fetch();

        if ($cRow) {
            $customerId = (int) $cRow['customer_id'];
            $pdo->prepare('UPDATE customer SET name = ?, phone = ?, address = ? WHERE customer_id = ?')
                ->execute([$name, $phone, $address, $customerId]);
        } else {
            $randomHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
            $pdo->prepare(
                'INSERT INTO customer (name, national_id, address, email, phone, username, password_hash)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$name, $nic, $address, $email, $phone, $email, $randomHash]);
            $customerId = (int) $pdo->lastInsertId();
        }

        $pdo->prepare(
            "INSERT INTO booking (customer_id, room_no, booking_status, check_in_date, check_out_date, period)
             VALUES (?, ?, 'checked_in', ?, ?, ?)"
        )->execute([$customerId, $roomNo, $checkIn, $checkOut, $period]);
        $bookingId = (int) $pdo->lastInsertId();

        $pdo->prepare("UPDATE room SET status = 'occupied' WHERE room_no = ?")->execute([$roomNo]);

        $pdo->prepare('INSERT INTO invoice (booking_id, invoice_date, amount) VALUES (?, NOW(), ?)')
            ->execute([$bookingId, $bill['total']]);
        $invoiceId = (int) $pdo->lastInsertId();

        $pdo->commit();

        jsonResponse([
            'success' => true,
            'booking_id' => $bookingId,
            'booking_reference' => formatBookingRef($bookingId),
            'invoice_id' => $invoiceId,
            'room_no' => $roomNo,
            'amount' => $bill['total'],
        ], 201);
    }

    jsonResponse(['success' => false, 'error' => 'Invalid booking action.'], 400);
} catch (InvalidArgumentException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => 'Database error processing booking action.'], 500);
}
