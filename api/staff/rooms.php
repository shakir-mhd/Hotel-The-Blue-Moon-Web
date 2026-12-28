<?php
/**
 * Staff Endpoint: Role-Enforced Room Status Transitions
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
requireMethod('POST');

$user = requireStaffAuth(['manager', 'receptionist', 'keeper']);
requireCsrfToken();

$input = getJsonInput();
$roomNo = trim((string) ($input['room_no'] ?? ''));
$newStatus = strtolower(trim((string) ($input['status'] ?? '')));

if ($roomNo === '' || !in_array($newStatus, ['available', 'occupied', 'maintenance', 'cleaning', 'reserved'], true)) {
    jsonResponse(['success' => false, 'error' => 'Invalid room number or target status.'], 400);
}

try {
    $pdo = getPdo();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT room_no, status FROM room WHERE room_no = ? LIMIT 1 FOR UPDATE');
    $stmt->execute([$roomNo]);
    $room = $stmt->fetch();

    if (!$room) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'error' => 'Room not found.'], 404);
    }

    $currentStatus = $room['status'];
    $role = $user['role'];

    if ($role === 'keeper') {
        $allowedTransition =
            ($currentStatus === 'maintenance' && $newStatus === 'cleaning') ||
            ($currentStatus === 'cleaning' && $newStatus === 'available');

        if (!$allowedTransition) {
            $pdo->rollBack();
            jsonResponse([
                'success' => false,
                'error' => 'Access Denied: Room Keepers can only start cleaning dirty rooms or mark cleaning rooms as available.',
            ], 403);
        }
    } elseif ($role === 'receptionist') {
        if ($currentStatus === 'occupied' || $newStatus === 'occupied' || $newStatus !== 'maintenance') {
            $pdo->rollBack();
            jsonResponse([
                'success' => false,
                'error' => 'Receptionists must use Check-In / Check-Out or queue vacant rooms for housekeeping.',
            ], 403);
        }
    }

    $upd = $pdo->prepare('UPDATE room SET status = ? WHERE room_no = ?');
    $upd->execute([$newStatus, $roomNo]);
    $pdo->commit();

    jsonResponse(['success' => true, 'room_no' => $roomNo, 'status' => $newStatus]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => 'Could not update room status.'], 500);
}
