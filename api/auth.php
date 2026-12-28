<?php
/**
 * Staff Authentication & Session Management API
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    if (!empty($_SESSION['staff']) && !empty($_SESSION['staff']['employee_id'])) {
        try {
            $pdo = getPdo();
            $stmt = $pdo->prepare('SELECT employee_id, name, designation, email, username, is_active FROM employee WHERE employee_id = ? LIMIT 1');
            $stmt->execute([(int) $_SESSION['staff']['employee_id']]);
            $emp = $stmt->fetch();

            if ($emp && (int) $emp['is_active'] === 1) {
                $_SESSION['staff']['name'] = $emp['name'];
                $_SESSION['staff']['designation'] = $emp['designation'];
                $_SESSION['staff']['role'] = normalizeStaffRole($emp['designation']);
                jsonResponse([
                    'authenticated' => true,
                    'user' => $_SESSION['staff'],
                    'csrf_token' => $_SESSION['csrf_token'],
                ]);
            }
        } catch (Throwable $e) {
            // Unauthenticated
        }
    }

    jsonResponse([
        'authenticated' => false,
        'csrf_token' => $_SESSION['csrf_token'],
    ]);
}

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$action = strtolower(trim((string) ($_GET['action'] ?? '')));
$input = getJsonInput();
if ($action === '') {
    $action = strtolower(trim((string) ($input['action'] ?? 'login')));
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    jsonResponse(['success' => true]);
}

if ($action !== 'login') {
    jsonResponse(['success' => false, 'error' => 'Unknown auth action.'], 400);
}

$now = time();
$_SESSION['login_failures'] = array_values(array_filter(
    $_SESSION['login_failures'] ?? [],
    static fn(int $ts): bool => ($now - $ts) < 300
));
if (count($_SESSION['login_failures']) >= 10) {
    jsonResponse(['success' => false, 'error' => 'Too many failed login attempts. Please wait 5 minutes before trying again.'], 429);
}

$username = strtolower(trim((string) ($input['username'] ?? '')));
$password = (string) ($input['password'] ?? '');
$position = trim((string) ($input['position'] ?? ''));

if ($username === '' || $password === '') {
    jsonResponse(['success' => false, 'error' => 'Username and password are required.'], 400);
}

try {
    $pdo = getPdo();
    $stmt = $pdo->prepare(
        'SELECT employee_id, name, designation, email, username, password_hash, is_active
         FROM employee
         WHERE LOWER(username) = ?
         LIMIT 1'
    );
    $stmt->execute([$username]);
    $emp = $stmt->fetch();

    if (!$emp || !password_verify($password, (string) $emp['password_hash'])) {
        $_SESSION['login_failures'][] = $now;
        jsonResponse(['success' => false, 'error' => 'Invalid username or password.'], 401);
    }

    if ((int) $emp['is_active'] !== 1) {
        jsonResponse(['success' => false, 'error' => 'This employee account has been deactivated by management.'], 403);
    }

    $actualRole = normalizeStaffRole((string) $emp['designation']);
    if ($position !== '') {
        $portalRole = normalizeStaffRole($position);
        if ($portalRole !== $actualRole) {
            jsonResponse([
                'success' => false,
                'error' => sprintf(
                    'Access Denied: Your account is registered as "%s", not "%s". Please select your authorized department portal.',
                    $emp['designation'],
                    $position
                ),
            ], 403);
        }
    }

    $prevStmt = $pdo->prepare(
        'SELECT login_time FROM login_history WHERE employee_id = ? ORDER BY login_time DESC, login_id DESC LIMIT 1'
    );
    $prevStmt->execute([(int) $emp['employee_id']]);
    $prevRow = $prevStmt->fetch();

    $logStmt = $pdo->prepare('INSERT INTO login_history (employee_id, login_time) VALUES (?, NOW())');
    $logStmt->execute([(int) $emp['employee_id']]);

    session_regenerate_id(true);
    $_SESSION['login_failures'] = [];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $userPayload = [
        'employee_id' => (int) $emp['employee_id'],
        'name' => $emp['name'],
        'designation' => $emp['designation'],
        'role' => $actualRole,
        'email' => $emp['email'],
        'username' => $emp['username'],
        'last_login_time' => $prevRow['login_time'] ?? date('Y-m-d H:i:s'),
    ];
    $_SESSION['staff'] = $userPayload;

    jsonResponse([
        'success' => true,
        'user' => $userPayload,
        'csrf_token' => $_SESSION['csrf_token'],
    ]);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'Authentication service error.'], 500);
}
