<?php
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (!logged_in() || ($_SESSION['role'] ?? '') !== 'guest') {
    http_response_code(403);
    echo json_encode(['error' => 'Sign in as a client to view reservation schedules.']);
    exit;
}

$stmt = $pdo->prepare("
    SELECT r.room_name, b.check_in, b.check_out, b.status
    FROM resort_bookings b
    INNER JOIN booking_rooms r ON r.id = b.room_id
    WHERE b.user_id <> ?
    ORDER BY b.check_in ASC, r.room_name ASC
");
$stmt->execute([$_SESSION['user_id']]);

echo json_encode(
    ['reservations' => $stmt->fetchAll()],
    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
);
