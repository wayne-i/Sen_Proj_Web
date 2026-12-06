<?php
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (!is_staff()) {
    http_response_code(403);
    echo json_encode(['error' => 'Administrator access is required.']);
    exit;
}

$rooms = $pdo->query("
    SELECT
        r.id,
        r.room_name,
        r.status AS room_status,
        CASE
            WHEN r.status = 'maintenance' THEN 'MAINTENANCE'
            WHEN r.status <> 'available' THEN 'UNAVAILABLE'
            WHEN EXISTS (
                SELECT 1
                FROM resort_bookings b
                WHERE b.room_id = r.id
                  AND b.status = 'checked_in'
                  AND b.check_in <= CURDATE()
                  AND b.check_out > CURDATE()
            ) THEN 'OCCUPIED'
            WHEN EXISTS (
                SELECT 1
                FROM resort_bookings b
                WHERE b.room_id = r.id
                  AND b.status IN ('pending', 'confirmed', 'checked_in')
                  AND b.check_out > CURDATE()
            ) THEN 'RESERVED'
            ELSE 'AVAILABLE'
        END AS availability_status
    FROM booking_rooms r
    ORDER BY r.room_name ASC
")->fetchAll();

$bookings = $pdo->query("
    SELECT
        b.id,
        b.booking_code,
        b.room_id,
        b.check_in,
        b.check_out,
        b.status,
        r.room_name,
        u.full_name AS guest_name
    FROM resort_bookings b
    INNER JOIN booking_rooms r ON r.id = b.room_id
    INNER JOIN booking_users u ON u.id = b.user_id
    ORDER BY b.check_in ASC, b.created_at DESC
")->fetchAll();

$overlapRows = $pdo->query("
    SELECT a.booking_code AS booking_code, b.booking_code AS overlapping_booking_code
    FROM resort_bookings a
    INNER JOIN resort_bookings b
        ON b.room_id = a.room_id
       AND b.id > a.id
       AND a.check_in < b.check_out
       AND a.check_out > b.check_in
    WHERE a.status IN ('pending', 'confirmed', 'checked_in')
      AND b.status IN ('pending', 'confirmed', 'checked_in')
")->fetchAll();

$overlapsByCode = [];
foreach ($overlapRows as $overlap) {
    $overlapsByCode[$overlap['booking_code']][] = $overlap['overlapping_booking_code'];
    $overlapsByCode[$overlap['overlapping_booking_code']][] = $overlap['booking_code'];
}

foreach ($bookings as &$booking) {
    $booking['overlapping_bookings'] = $overlapsByCode[$booking['booking_code']] ?? [];
}
unset($booking);

$attempts = $pdo->query("
    SELECT id, room_name, guest_name, requested_check_in, requested_check_out, attempted_at
    FROM booking_conflict_attempts
    ORDER BY attempted_at DESC
    LIMIT 20
")->fetchAll();

echo json_encode([
    'rooms' => $rooms,
    'bookings' => $bookings,
    'conflict_attempts' => $attempts,
], JSON_UNESCAPED_UNICODE);
