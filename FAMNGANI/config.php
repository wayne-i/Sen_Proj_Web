<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = getenv('HOTEL_DB_HOST') ?: 'localhost';
$db   = getenv('HOTEL_DB_NAME') ?: 'aling_mameng_hotel';
$user = getenv('HOTEL_DB_USER') ?: 'root';
$pass = getenv('HOTEL_DB_PASSWORD') ?: '';

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$db};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {
    http_response_code(500);
    exit('Database connection failed. Check config.php and make sure MySQL is running.');
}

// Escape HTML
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function format_display_date(string $value): string {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        throw new InvalidArgumentException('Expected a date in YYYY-MM-DD format.');
    }

    return $date->format('F j, Y');
}

function format_display_datetime(string $value): string {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    if (!$date || $date->format('Y-m-d H:i:s') !== $value) {
        throw new InvalidArgumentException('Expected a date and time in YYYY-MM-DD HH:MM:SS format.');
    }

    return $date->format('F j, Y g:i A');
}

// Currency format
function money($amount): string {
    return '₱' . number_format((float)$amount, 2);
}

function input_text_length(string $value): int {
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    $matches = [];
    $length = preg_match_all('/./us', $value, $matches);

    return $length === false ? PHP_INT_MAX : $length;
}

function input_contains_number(string $value): bool {
    return preg_match('/\p{N}/u', $value) !== 0;
}

function input_is_digits_only(string $value): bool {
    return preg_match('/^[0-9]*$/D', $value) === 1;
}

function record_booking_conflict_attempt(
    PDO $pdo,
    int $roomId,
    string $roomName,
    int $userId,
    string $guestName,
    string $checkIn,
    string $checkOut
): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO booking_conflict_attempts (
                room_id,
                room_name,
                user_id,
                guest_name,
                requested_check_in,
                requested_check_out
            )
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$roomId, $roomName, $userId, $guestName, $checkIn, $checkOut]);
    } catch (PDOException $error) {
        error_log('Failed to record room booking conflict attempt: ' . $error->getMessage());
    }
}

function set_app_flash(string $type, string $message): void {
    $_SESSION['app_flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

// Check login
function logged_in(): bool {
    return isset($_SESSION['user_id']);
}

// Check administrator
function is_admin(): bool {
    return logged_in() && ($_SESSION['role'] ?? '') === 'admin';
}

// Check employee
function is_employee(): bool {
    return logged_in() && ($_SESSION['role'] ?? '') === 'employee';
}

// Check admin or employee
function is_staff(): bool {
    return is_admin() || is_employee();
}

// Require login
function require_login(): void {
    if (!logged_in()) {
        header('Location: login.php');
        exit;
    }
}

// Require administrator only
function require_admin(): void {
    if (!is_admin()) {
        header('Location: ../login.php');
        exit;
    }
}

// Allow administrator and employee
function require_staff(): void {
    if (!is_staff()) {
        header('Location: ../login.php');
        exit;
    }
}
