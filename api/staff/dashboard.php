<?php
/**
 * Staff Endpoint: Role-Scoped Dashboard Sync (Principle of Least Privilege)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
requireMethod('GET');

$user = requireStaffAuth(['manager', 'receptionist', 'keeper']);
$role = $user['role'];

try {
    $pdo = getPdo();

    $roomsRaw = $pdo->query('SELECT room_no, room_type, status FROM room ORDER BY room_no')->fetchAll();
    $activeBookingsStmt = $pdo->query(
        "SELECT b.booking_id, b.room_no, b.booking_status, b.check_in_date, b.check_out_date,
                c.name AS guest_name, c.phone AS guest_phone
         FROM booking b
         JOIN customer c ON b.customer_id = c.customer_id
         WHERE b.booking_status IN ('confirmed', 'checked_in')
         ORDER BY (b.booking_status = 'checked_in') DESC, b.booking_id DESC"
    );
    $activeByRoom = [];
    foreach ($activeBookingsStmt->fetchAll() as $ab) {
        if (!isset($activeByRoom[$ab['room_no']])) {
            $activeByRoom[$ab['room_no']] = [
                'booking_id' => (int) $ab['booking_id'],
                'booking_reference' => formatBookingRef((int) $ab['booking_id']),
                'guest_name' => $ab['guest_name'],
                'guest_phone' => $role === 'keeper' ? null : $ab['guest_phone'],
                'check_in_date' => $ab['check_in_date'],
                'check_out_date' => $ab['check_out_date'],
                'booking_status' => $ab['booking_status'],
            ];
        }
    }

    $rooms = array_map(static function (array $r) use ($activeByRoom): array {
        return [
            'room_no' => $r['room_no'],
            'room_type' => $r['room_type'],
            'status' => $r['status'],
            'current_booking' => $activeByRoom[$r['room_no']] ?? null,
        ];
    }, $roomsRaw);

    $pricingRaw = $pdo->query(
        "SELECT rp.room_no, r.room_type, rp.period, rp.price
         FROM room_pricing rp
         JOIN room r ON rp.room_no = r.room_no
         ORDER BY rp.room_no, rp.period"
    )->fetchAll();
    $pricing = array_map(static function (array $p): array {
        $p['price'] = (float) $p['price'];
        return $p;
    }, $pricingRaw);

    $countsRow = $pdo->query(
        "SELECT COUNT(*) AS total_rooms,
                SUM(status = 'available') AS available_rooms,
                SUM(status = 'occupied') AS occupied_rooms,
                SUM(status IN ('maintenance', 'cleaning')) AS maintenance_rooms
         FROM room"
    )->fetch();

    $bookingCount = (int) $pdo->query("SELECT COUNT(*) FROM booking WHERE booking_status != 'cancelled'")->fetchColumn();

    $stats = [
        'total_rooms' => (int) ($countsRow['total_rooms'] ?? 0),
        'available_rooms' => (int) ($countsRow['available_rooms'] ?? 0),
        'occupied_rooms' => (int) ($countsRow['occupied_rooms'] ?? 0),
        'maintenance_rooms' => (int) ($countsRow['maintenance_rooms'] ?? 0),
        'total_bookings' => $bookingCount,
    ];

    if ($role === 'manager') {
        $stats['total_revenue'] = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM invoice")->fetchColumn();
    }

    $payload = [
        'success' => true,
        'role' => $role,
        'stats' => $stats,
        'rooms' => $rooms,
        'pricing' => $pricing,
    ];

    if ($role === 'receptionist' || $role === 'manager') {
        $bookingsRaw = $pdo->query(
            "SELECT b.booking_id, c.name AS guest_name, c.email AS guest_email, c.phone AS guest_phone,
                    b.room_no, r.room_type, b.booking_status, b.check_in_date, b.check_out_date,
                    b.period, b.created_at, i.invoice_id, COALESCE(i.amount, 0) AS invoice_amount
             FROM booking b
             JOIN customer c ON b.customer_id = c.customer_id
             LEFT JOIN room r ON b.room_no = r.room_no
             LEFT JOIN invoice i ON b.booking_id = i.booking_id
             ORDER BY b.booking_id DESC"
        )->fetchAll();

        $payload['bookings'] = array_map(static function (array $b): array {
            $b['booking_id'] = (int) $b['booking_id'];
            $b['booking_reference'] = formatBookingRef($b['booking_id']);
            $b['invoice_id'] = $b['invoice_id'] ? (int) $b['invoice_id'] : null;
            $b['invoice_amount'] = (float) $b['invoice_amount'];
            return $b;
        }, $bookingsRaw);

        $payload['customers'] = $pdo->query(
            "SELECT c.customer_id, c.name, c.national_id, c.email, c.phone, c.address,
                    (SELECT COUNT(*) FROM booking b WHERE b.customer_id = c.customer_id) AS total_bookings
             FROM customer c
             ORDER BY c.customer_id DESC"
        )->fetchAll();
    }

    if ($role === 'manager') {
        $invRaw = $pdo->query(
            "SELECT i.invoice_id, i.booking_id, c.name AS guest_name, c.email AS guest_email,
                    c.phone AS guest_phone, b.room_no, b.check_in_date, b.check_out_date,
                    b.period, i.invoice_date, i.amount
             FROM invoice i
             JOIN booking b ON i.booking_id = b.booking_id
             JOIN customer c ON b.customer_id = c.customer_id
             ORDER BY i.invoice_id DESC"
        )->fetchAll();

        $payload['invoices'] = array_map(static function (array $inv): array {
            $inv['invoice_id'] = (int) $inv['invoice_id'];
            $inv['booking_id'] = (int) $inv['booking_id'];
            $inv['booking_reference'] = formatBookingRef($inv['booking_id']);
            $inv['amount'] = (float) $inv['amount'];
            return $inv;
        }, $invRaw);

        $payload['logins'] = $pdo->query(
            "SELECT lh.login_id, e.name AS employee_name, e.designation, lh.login_time
             FROM login_history lh
             JOIN employee e ON lh.employee_id = e.employee_id
             ORDER BY lh.login_time DESC, lh.login_id DESC
             LIMIT 30"
        )->fetchAll();

        $staffRaw = $pdo->query(
            "SELECT e.employee_id, e.name, e.national_id, e.address, e.designation,
                    e.date_of_birth, e.email, e.phone, e.username, e.is_active,
                    COALESCE(s.basic_salary, 0) AS basic_salary
             FROM employee e
             LEFT JOIN salary s ON e.employee_id = s.employee_id
             ORDER BY e.employee_id ASC"
        )->fetchAll();

        $payload['staff'] = array_map(static function (array $emp): array {
            $emp['employee_id'] = (int) $emp['employee_id'];
            $emp['is_active'] = (int) $emp['is_active'];
            $emp['basic_salary'] = (float) $emp['basic_salary'];
            return $emp;
        }, $staffRaw);
    }

    jsonResponse($payload);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'Failed to synchronize dashboard data.'], 500);
}
