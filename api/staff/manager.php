<?php
/**
 * Executive Endpoint: General Manager Only CRUD & Financial Reporting
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
requireMethod('POST');

$user = requireStaffAuth(['manager']);
requireCsrfToken();

$input = getJsonInput();
$action = strtolower(trim((string) ($input['action'] ?? '')));

try {
    $pdo = getPdo();

    if ($action === 'add_employee') {
        $name = trim((string) ($input['name'] ?? ''));
        $designation = trim((string) ($input['designation'] ?? ''));
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $nic = trim((string) ($input['national_id'] ?? ''));
        $dob = trim((string) ($input['date_of_birth'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ''));
        $salary = (float) ($input['basic_salary'] ?? 50000);
        $address = trim((string) ($input['address'] ?? 'Colombo, Sri Lanka'));

        if ($name === '' || $designation === '' || $username === '' || strlen($password) < 6 || $nic === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '') {
            jsonResponse(['success' => false, 'error' => 'Required fields missing or password shorter than 6 characters.'], 400);
        }
        if ($salary < 0) {
            jsonResponse(['success' => false, 'error' => 'Basic salary cannot be negative.'], 400);
        }

        $pdo->beginTransaction();
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare(
            'INSERT INTO employee (name, national_id, address, designation, date_of_birth, email, phone, username, password_hash, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $stmt->execute([
            $name, $nic, $address !== '' ? $address : 'Colombo, Sri Lanka', $designation,
            $dob !== '' ? $dob : null, $email, $phone, $username, $hash,
        ]);
        $empId = (int) $pdo->lastInsertId();

        $pdo->prepare('INSERT INTO salary (employee_id, basic_salary) VALUES (?, ?)')->execute([$empId, $salary]);
        $pdo->commit();

        jsonResponse(['success' => true, 'employee_id' => $empId, 'message' => 'Employee added successfully.'], 201);
    }

    if ($action === 'update_employee') {
        $empId = (int) ($input['employee_id'] ?? 0);
        $name = trim((string) ($input['name'] ?? ''));
        $designation = trim((string) ($input['designation'] ?? ''));
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $nic = trim((string) ($input['national_id'] ?? ''));
        $dob = trim((string) ($input['date_of_birth'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ''));
        $salary = isset($input['basic_salary']) ? (float) $input['basic_salary'] : null;
        $address = trim((string) ($input['address'] ?? ''));

        if ($empId <= 0 || $name === '' || $designation === '' || $username === '' || $nic === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(['success' => false, 'error' => 'Invalid employee profile fields.'], 400);
        }
        if ($password !== '' && strlen($password) < 6) {
            jsonResponse(['success' => false, 'error' => 'New password must be at least 6 characters.'], 400);
        }
        if ($salary !== null && $salary < 0) {
            jsonResponse(['success' => false, 'error' => 'Basic salary cannot be negative.'], 400);
        }

        $pdo->beginTransaction();
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare(
                'UPDATE employee SET name=?, national_id=?, address=?, designation=?, date_of_birth=?, email=?, phone=?, username=?, password_hash=?
                 WHERE employee_id=?'
            );
            $stmt->execute([$name, $nic, $address, $designation, $dob !== '' ? $dob : null, $email, $phone, $username, $hash, $empId]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE employee SET name=?, national_id=?, address=?, designation=?, date_of_birth=?, email=?, phone=?, username=?
                 WHERE employee_id=?'
            );
            $stmt->execute([$name, $nic, $address, $designation, $dob !== '' ? $dob : null, $email, $phone, $username, $empId]);
        }

        if ($salary !== null) {
            $pdo->prepare(
                'INSERT INTO salary (employee_id, basic_salary) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE basic_salary = VALUES(basic_salary)'
            )->execute([$empId, $salary]);
        }
        $pdo->commit();

        jsonResponse(['success' => true, 'message' => 'Employee profile updated successfully.']);
    }

    if ($action === 'remove_employee') {
        $empId = (int) ($input['employee_id'] ?? 0);
        if ($empId <= 0) {
            jsonResponse(['success' => false, 'error' => 'Employee ID is required.'], 400);
        }
        if ($empId === 1 || $empId === (int) $user['employee_id']) {
            jsonResponse(['success' => false, 'error' => 'Cannot deactivate root General Manager or current active session user.'], 403);
        }

        $pdo->prepare('UPDATE employee SET is_active = 0 WHERE employee_id = ?')->execute([$empId]);
        jsonResponse(['success' => true, 'message' => 'Employee deactivated successfully.']);
    }

    if ($action === 'update_salary') {
        $empId = (int) ($input['employee_id'] ?? 0);
        $salary = (float) ($input['basic_salary'] ?? -1);
        if ($empId <= 0 || $salary < 0) {
            jsonResponse(['success' => false, 'error' => 'Valid employee ID and non-negative salary required.'], 400);
        }

        $pdo->prepare(
            'INSERT INTO salary (employee_id, basic_salary) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE basic_salary = VALUES(basic_salary)'
        )->execute([$empId, $salary]);

        jsonResponse(['success' => true, 'message' => 'Basic salary updated successfully.']);
    }

    if ($action === 'update_pricing') {
        $roomNo = trim((string) ($input['room_no'] ?? ''));
        $period = strtolower(trim((string) ($input['period'] ?? '')));
        $price = (float) ($input['price'] ?? 0);

        if ($roomNo === '' || !in_array($period, ['night', 'day'], true) || $price < 1000) {
            jsonResponse(['success' => false, 'error' => 'Valid room, stay period, and rate (>= LKR 1,000) required.'], 400);
        }

        $stmt = $pdo->prepare('UPDATE room_pricing SET price = ? WHERE room_no = ? AND period = ?');
        $stmt->execute([$price, $roomNo, $period]);
        if ($stmt->rowCount() === 0) {
            $exists = $pdo->prepare('SELECT 1 FROM room_pricing WHERE room_no = ? AND period = ?');
            $exists->execute([$roomNo, $period]);
            if (!$exists->fetch()) {
                jsonResponse(['success' => false, 'error' => 'Room pricing tier not found.'], 404);
            }
        }

        jsonResponse(['success' => true, 'message' => 'Room pricing updated successfully.']);
    }

    if ($action === 'manage_customer') {
        $mode = strtolower(trim((string) ($input['mode'] ?? 'add')));
        $custId = (int) ($input['customer_id'] ?? 0);
        $name = trim((string) ($input['name'] ?? ''));
        $nic = trim((string) ($input['national_id'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $address = trim((string) ($input['address'] ?? 'Colombo, Sri Lanka'));

        if ($name === '' || $nic === '' || $phone === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(['success' => false, 'error' => 'Valid guest name, NIC/Passport, phone, and email required.'], 400);
        }

        if ($mode === 'add') {
            $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
            $stmt = $pdo->prepare(
                'INSERT INTO customer (name, national_id, address, email, phone, username, password_hash)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$name, $nic, $address !== '' ? $address : 'Standard Guest', $email, $phone, $email, $hash]);
            $newId = (int) $pdo->lastInsertId();
            jsonResponse(['success' => true, 'customer_id' => $newId, 'message' => 'Guest registered successfully.'], 201);
        } elseif ($mode === 'update' && $custId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE customer SET name = ?, national_id = ?, address = ?, email = ?, phone = ? WHERE customer_id = ?'
            );
            $stmt->execute([$name, $nic, $address, $email, $phone, $custId]);
            jsonResponse(['success' => true, 'message' => 'Guest details updated successfully.']);
        }

        jsonResponse(['success' => false, 'error' => 'Invalid guest operation parameters.'], 400);
    }

    if ($action === 'monthly_report') {
        $year = (int) ($input['year'] ?? (int) date('Y'));
        $month = (int) ($input['month'] ?? (int) date('n'));
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            jsonResponse(['success' => false, 'error' => 'Invalid report year or month.'], 400);
        }

        $start = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $startDt = new DateTimeImmutable($start, new DateTimeZone('Asia/Colombo'));
        $endDt = $startDt->modify('+1 month');
        $end = $endDt->format('Y-m-d H:i:s');

        $earnStmt = $pdo->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM invoice WHERE invoice_date >= ? AND invoice_date < ?'
        );
        $earnStmt->execute([$start, $end]);
        $totalEarnings = (float) $earnStmt->fetchColumn();
        $subtotal = round($totalEarnings / 1.18, 2);
        $taxAmount = round($totalEarnings - $subtotal, 2);

        $bkStmt = $pdo->prepare(
            "SELECT COUNT(*) AS total_bookings, COUNT(DISTINCT customer_id) AS unique_customers
             FROM booking
             WHERE created_at >= ? AND created_at < ? AND booking_status != 'cancelled'"
        );
        $bkStmt->execute([$start, $end]);
        $bkCounts = $bkStmt->fetch();

        $popStmt = $pdo->prepare(
            "SELECT room_no FROM booking
             WHERE created_at >= ? AND created_at < ? AND booking_status != 'cancelled'
             GROUP BY room_no ORDER BY COUNT(*) DESC LIMIT 1"
        );
        $popStmt->execute([$start, $end]);
        $popularRoom = $popStmt->fetchColumn();

        jsonResponse([
            'success' => true,
            'year' => $year,
            'month' => $month,
            'month_name' => $startDt->format('F Y'),
            'total_earnings' => $totalEarnings,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total_bookings' => (int) ($bkCounts['total_bookings'] ?? 0),
            'unique_customers' => (int) ($bkCounts['unique_customers'] ?? 0),
            'most_booked_room' => $popularRoom ?: 'None',
            'generated_at' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Colombo')))->format(DateTimeInterface::ATOM),
        ]);
    }

    jsonResponse(['success' => false, 'error' => 'Unsupported manager action.'], 400);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    if ($e->getCode() === '23000') {
        jsonResponse(['success' => false, 'error' => 'Duplicate National ID, Email, or Username already exists in records.'], 409);
    }
    jsonResponse(['success' => false, 'error' => 'Database error executing manager operation.'], 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => 'Unexpected server error.'], 500);
}
