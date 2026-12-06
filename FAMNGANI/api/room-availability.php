<?php
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$respond = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
};

$roomId = filter_var($_GET['room_id'] ?? null, FILTER_VALIDATE_INT);
$excludeBookingId = filter_var($_GET['exclude_booking_id'] ?? 0, FILTER_VALIDATE_INT);
$checkIn = $_GET['check_in'] ?? '';
$checkOut = $_GET['check_out'] ?? '';

if (
    $roomId === false ||
    $roomId < 1 ||
    $excludeBookingId === false ||
    $excludeBookingId < 0 ||
    !is_string($checkIn) ||
    !is_string($checkOut)
) {
    $respond(['error' => 'Choose a valid room and date range.'], 400);
}

if ($excludeBookingId > 0) {
    if (!logged_in()) {
        $respond(['error' => 'Sign in to check an existing reservation.'], 403);
    }

    $ownBookingStmt = $pdo->prepare("
        SELECT b.id
        FROM resort_bookings b
        LEFT JOIN booking_payments p ON p.booking_id = b.id
        WHERE b.id = ?
          AND b.user_id = ?
          AND b.status = 'pending'
          AND COALESCE(p.payment_status, 'unpaid') = 'unpaid'
    ");
    $ownBookingStmt->execute([$excludeBookingId, $_SESSION['user_id']]);
    if ($ownBookingStmt->fetchColumn() === false) {
        $respond(['error' => 'This reservation cannot be edited.'], 403);
    }
}

$checkInDate = DateTime::createFromFormat('!Y-m-d', $checkIn);
$checkOutDate = DateTime::createFromFormat('!Y-m-d', $checkOut);
if (
    !$checkInDate ||
    !$checkOutDate ||
    $checkInDate->format('Y-m-d') !== $checkIn ||
    $checkOutDate->format('Y-m-d') !== $checkOut ||
    $checkInDate < new DateTime('today') ||
    $checkOutDate <= $checkInDate
) {
    $respond(['error' => 'Choose valid check-in and check-out dates.'], 400);
}

$roomStmt = $pdo->prepare('
    SELECT id, room_name, room_type, capacity, price_per_night, status
    FROM booking_rooms
    WHERE id = ?
');
$roomStmt->execute([$roomId]);
$room = $roomStmt->fetch();

if (!$room) {
    $respond(['error' => 'The selected room could not be found.'], 404);
}

$conflictSql = "
    SELECT check_in, check_out, status
    FROM resort_bookings
    WHERE room_id = ?
      AND status IN ('pending', 'confirmed', 'checked_in')
";
$conflictParams = [$roomId];
if ($excludeBookingId > 0) {
    $conflictSql .= ' AND id <> ?';
    $conflictParams[] = $excludeBookingId;
}
$conflictSql .= ' AND check_in < ? AND check_out > ? ORDER BY check_in ASC';
$conflictParams[] = $checkOut;
$conflictParams[] = $checkIn;

$conflictStmt = $pdo->prepare($conflictSql);
$conflictStmt->execute($conflictParams);
$conflicts = $conflictStmt->fetchAll();

if ($room['status'] === 'maintenance') {
    $availabilityStatus = 'MAINTENANCE';
} elseif ($room['status'] !== 'available') {
    $availabilityStatus = 'UNAVAILABLE';
} elseif ($conflicts) {
    $availabilityStatus = in_array('checked_in', array_column($conflicts, 'status'), true)
        ? 'OCCUPIED'
        : 'UNAVAILABLE';
} else {
    $availabilityStatus = 'AVAILABLE';
}

$isAvailable = $room['status'] === 'available' && !$conflicts;

$respond([
    'available' => $isAvailable,
    'status' => $availabilityStatus,
    'room' => [
        'id' => (int) $room['id'],
        'room_name' => $room['room_name'],
        'room_type' => $room['room_type'],
        'capacity' => (int) $room['capacity'],
        'price_per_night' => (string) $room['price_per_night'],
    ],
    'conflicts' => array_map(static function (array $conflict): array {
        return [
            'check_in' => $conflict['check_in'],
            'check_out' => $conflict['check_out'],
            'status' => strtoupper(str_replace('_', ' ', $conflict['status'])),
        ];
    }, $conflicts),
]);
