<?php
/**
 * Hotel The Blue Moon - Shared MySQL PDO Configuration, Security & Session Helpers
 * 100% Pure PHP + MySQL PDO (Zero paid dependencies)
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$localConfig = __DIR__ . '/config.local.php';
if (file_exists($localConfig)) {
    require_once $localConfig;
}

if (!defined('DB_HOST')) define('DB_HOST', getenv('BLUE_MOON_DB_HOST') ?: '127.0.0.1');
if (!defined('DB_PORT')) define('DB_PORT', getenv('BLUE_MOON_DB_PORT') ?: '3306');
if (!defined('DB_NAME')) define('DB_NAME', getenv('BLUE_MOON_DB_NAME') ?: 'hotel_blue_moon');
if (!defined('DB_USER')) define('DB_USER', getenv('BLUE_MOON_DB_USER') ?: 'root');
if (!defined('DB_PASS')) define('DB_PASS', getenv('BLUE_MOON_DB_PASS') ?: '');

function getPdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+05:30'");
    return $pdo;
}

function jsonResponse(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getJsonInput(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function requireMethod(string $method): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== strtoupper($method)) {
        jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
    }
}

function normalizeStaffRole(string $designation): string
{
    $d = strtolower(trim($designation));
    if (str_contains($d, 'manager') || str_contains($d, 'admin')) {
        return 'manager';
    }
    if (str_contains($d, 'room') || str_contains($d, 'keeper') || str_contains($d, 'housekeeping')) {
        return 'keeper';
    }
    if (str_contains($d, 'reception')) {
        return 'receptionist';
    }
    return 'staff';
}

function requireStaffAuth(array $allowedRoles = []): array
{
    if (empty($_SESSION['staff']) || empty($_SESSION['staff']['employee_id'])) {
        jsonResponse(['success' => false, 'error' => 'Authentication required. Please sign in.'], 401);
    }

    $user = $_SESSION['staff'];
    $role = normalizeStaffRole((string) ($user['designation'] ?? ''));

    try {
        $pdo = getPdo();
        $stmt = $pdo->prepare('SELECT is_active, designation, name FROM employee WHERE employee_id = ? LIMIT 1');
        $stmt->execute([(int) $user['employee_id']]);
        $row = $stmt->fetch();
        if (!$row || (int) $row['is_active'] !== 1) {
            $_SESSION = [];
            session_destroy();
            jsonResponse(['success' => false, 'error' => 'Account deactivated or removed.'], 401);
        }
        $role = normalizeStaffRole((string) $row['designation']);
        $user['designation'] = $row['designation'];
        $user['name'] = $row['name'];
        $user['role'] = $role;
    } catch (Throwable $e) {
        jsonResponse(['success' => false, 'error' => 'Session verification failed.'], 500);
    }

    if (!empty($allowedRoles) && !in_array($role, $allowedRoles, true)) {
        jsonResponse(['success' => false, 'error' => 'Access denied: Insufficient role privileges.'], 403);
    }

    return $user;
}

function requireCsrfToken(): void
{
    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!$headerToken || !$sessionToken || !hash_equals($sessionToken, $headerToken)) {
        jsonResponse(['success' => false, 'error' => 'Invalid or expired security token (CSRF). Please refresh and retry.'], 403);
    }
}

function formatBookingRef(int $bookingId): string
{
    return sprintf('BMN-%06d-2026', $bookingId);
}

function computeAuthoritativeStayPricing(PDO $pdo, string $roomNo, string $period, string $checkIn, string $checkOut): array
{
    if (!in_array($period, ['night', 'day'], true)) {
        throw new InvalidArgumentException('Invalid stay package period.');
    }

    $inDate = DateTimeImmutable::createFromFormat('!Y-m-d', $checkIn);
    $outDate = DateTimeImmutable::createFromFormat('!Y-m-d', $checkOut);
    if (!$inDate || !$outDate) {
        throw new InvalidArgumentException('Invalid check-in or check-out date format.');
    }

    $diffDays = (int) $inDate->diff($outDate)->format('%r%a');
    if ($period === 'night' && $diffDays < 1) {
        throw new InvalidArgumentException('Check-out date must be at least 1 night after check-in date.');
    }
    if ($period === 'day' && $diffDays < 0) {
        throw new InvalidArgumentException('Check-out date cannot be before check-in date.');
    }

    $units = max(1, $diffDays);

    $stmt = $pdo->prepare('SELECT price FROM room_pricing WHERE room_no = ? AND period = ? LIMIT 1');
    $stmt->execute([$roomNo, $period]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Room pricing not configured for selected room and period.');
    }

    $unitRate = (float) $row['price'];
    $subtotal = round($unitRate * $units, 2);
    $tax = round($subtotal * 0.18, 2);
    $total = round($subtotal + $tax, 2);

    return [
        'units' => $units,
        'unit_rate' => $unitRate,
        'subtotal' => $subtotal,
        'tax' => $tax,
        'total' => $total,
    ];
}
