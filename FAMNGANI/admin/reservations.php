
<?php

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/admin_feedback.php';

require_admin();

// 1. PROCESS RESERVATION ACTIONS

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $bookingId = (int) ($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? 'status';

    if ($action === 'edit' && $bookingId > 0) {
        $roomId = (int) ($_POST['room_id'] ?? 0);
        $checkIn = trim($_POST['check_in'] ?? '');
        $checkOut = trim($_POST['check_out'] ?? '');
        $guests = filter_var($_POST['guests'] ?? null, FILTER_VALIDATE_INT);
        $specialRequest = trim($_POST['special_request'] ?? '');
        $checkInDate = DateTime::createFromFormat('!Y-m-d', $checkIn);
        $checkOutDate = DateTime::createFromFormat('!Y-m-d', $checkOut);
        $validDates = $checkInDate &&
            $checkOutDate &&
            $checkInDate->format('Y-m-d') === $checkIn &&
            $checkOutDate->format('Y-m-d') === $checkOut &&
            $checkOutDate > $checkInDate;

        if (
            !$validDates ||
            $guests === false ||
            $guests < 1 ||
            $guests > 255 ||
            input_text_length($specialRequest) > 5000 ||
            input_contains_number($specialRequest)
        ) {
            set_admin_flash('danger', 'Check the room, dates, and guest count before saving the reservation.');
        } else {
            try {
                $pdo->beginTransaction();
                $bookingStmt = $pdo->prepare("
                    SELECT b.room_id, b.status, b.total_amount, p.payment_status
                    FROM resort_bookings b
                    LEFT JOIN booking_payments p ON p.booking_id = b.id
                    WHERE b.id = ?
                    FOR UPDATE
                ");
                $bookingStmt->execute([$bookingId]);
                $currentBooking = $bookingStmt->fetch();

                if (!$currentBooking) {
                    $pdo->rollBack();
                    set_admin_flash('danger', 'The selected reservation could not be found.');
                } else {
                    $roomStmt = $pdo->prepare("
                        SELECT room_name, capacity, price_per_night, status
                        FROM booking_rooms
                        WHERE id = ?
                        FOR UPDATE
                    ");
                    $roomStmt->execute([$roomId]);
                    $room = $roomStmt->fetch();

                    if (!$room || $guests > (int) $room['capacity']) {
                        $pdo->rollBack();
                        set_admin_flash('danger', 'Choose a room that can accommodate the guest count.');
                    } elseif ($room['status'] !== 'available' && $roomId !== (int) $currentBooking['room_id']) {
                        $pdo->rollBack();
                        set_admin_flash('danger', 'Choose an available room for the reservation.');
                    } elseif ($currentBooking['status'] === 'checked_in' && $roomId !== (int) $currentBooking['room_id']) {
                        $pdo->rollBack();
                        set_admin_flash('danger', 'A checked-in reservation cannot be moved to another room.');
                    } else {
                        $availabilityStmt = $pdo->prepare("
                            SELECT id
                            FROM resort_bookings
                            WHERE room_id = ?
                              AND id <> ?
                              AND status IN ('pending', 'confirmed', 'checked_in')
                              AND check_in < ?
                              AND check_out > ?
                        ");
                        $availabilityStmt->execute([$roomId, $bookingId, $checkOut, $checkIn]);
                        $conflicts = $availabilityStmt->fetchAll();

                        if ($conflicts) {
                            $pdo->rollBack();
                            set_admin_flash('danger', 'The selected room is already reserved for those dates.');
                        } else {
                            $nights = (int) $checkInDate->diff($checkOutDate)->days;
                            $total = round($nights * (float) $room['price_per_night'], 2);

                            if ($nights > 65535 || $total > 9999999999.99) {
                                $pdo->rollBack();
                                set_admin_flash('danger', 'The requested stay exceeds the supported booking limits.');
                            } elseif (
                                $currentBooking['payment_status'] === 'paid' &&
                                $total !== round((float) $currentBooking['total_amount'], 2)
                            ) {
                                $pdo->rollBack();
                                set_admin_flash('danger', 'This reservation has a paid payment record; its total cannot be changed.');
                            } else {
                                $updateStmt = $pdo->prepare("
                                    UPDATE resort_bookings
                                    SET room_id = ?,
                                        check_in = ?,
                                        check_out = ?,
                                        guests = ?,
                                        nights = ?,
                                        total_amount = ?,
                                        special_request = ?
                                    WHERE id = ?
                                ");
                                $updateStmt->execute([
                                    $roomId,
                                    $checkIn,
                                    $checkOut,
                                    $guests,
                                    $nights,
                                    $total,
                                    $specialRequest,
                                    $bookingId,
                                ]);
                                $paymentStmt = $pdo->prepare("
                                    UPDATE booking_payments
                                    SET amount = ?
                                    WHERE booking_id = ?
                                      AND payment_status IN ('unpaid', 'pending')
                                ");
                                $paymentStmt->execute([$total, $bookingId]);
                                $pdo->commit();
                                set_admin_flash('success', 'Reservation details updated and total recalculated.');
                            }
                        }
                    }
                }
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Admin reservation update failed: ' . $error->getMessage());
                set_admin_flash('danger', 'Reservation details could not be updated. Please try again.');
            }
        }
    } elseif ($action === 'cancel' && $bookingId > 0) {
        $stmt = $pdo->prepare("
            UPDATE resort_bookings
            SET status = 'cancelled'
            WHERE id = ?
              AND status IN ('pending', 'confirmed')
        ");
        $stmt->execute([$bookingId]);
        set_admin_flash(
            $stmt->rowCount() > 0 ? 'success' : 'warning',
            $stmt->rowCount() > 0
                ? 'Reservation cancelled; its history has been preserved.'
                : 'Only pending or confirmed reservations can be cancelled.'
        );
    } elseif ($action === 'status') {
        $status = $_POST['status'] ?? '';
        $allowedStatuses = ['pending', 'confirmed', 'checked_in', 'checked_out', 'cancelled'];

        if ($bookingId > 0 && in_array($status, $allowedStatuses, true)) {
            if ($status === 'cancelled') {
                $stmt = $pdo->prepare("
                    UPDATE resort_bookings
                    SET status = 'cancelled'
                    WHERE id = ?
                      AND status IN ('pending', 'confirmed')
                ");
                $stmt->execute([$bookingId]);
                set_admin_flash(
                    $stmt->rowCount() > 0 ? 'success' : 'warning',
                    $stmt->rowCount() > 0
                        ? 'Reservation cancelled; its history has been preserved.'
                        : 'Only pending or confirmed reservations can be cancelled.'
                );
            } elseif (in_array($status, ['pending', 'confirmed', 'checked_in'], true)) {
                try {
                    $pdo->beginTransaction();
                    $bookingStmt = $pdo->prepare("
                        SELECT room_id, status, check_in, check_out
                        FROM resort_bookings
                        WHERE id = ?
                        FOR UPDATE
                    ");
                    $bookingStmt->execute([$bookingId]);
                    $booking = $bookingStmt->fetch();

                    if (!$booking) {
                        $pdo->rollBack();
                        set_admin_flash('warning', 'The reservation could not be found.');
                    } elseif (in_array($booking['status'], ['pending', 'confirmed', 'checked_in'], true)) {
                        $stmt = $pdo->prepare('UPDATE resort_bookings SET status = ? WHERE id = ?');
                        $stmt->execute([$status, $bookingId]);
                        $pdo->commit();
                        set_admin_flash('success', 'Reservation status updated.');
                    } else {
                        $roomStmt = $pdo->prepare("
                            SELECT status
                            FROM booking_rooms
                            WHERE id = ?
                            FOR UPDATE
                        ");
                        $roomStmt->execute([$booking['room_id']]);
                        $roomStatus = $roomStmt->fetchColumn();

                        if ($roomStatus !== 'available') {
                            $pdo->rollBack();
                            set_admin_flash('danger', 'The room must be available before this reservation can be reactivated.');
                        } else {
                            $availabilityStmt = $pdo->prepare("
                                SELECT id
                                FROM resort_bookings
                                WHERE room_id = ?
                                  AND id <> ?
                                  AND status IN ('pending', 'confirmed', 'checked_in')
                                  AND check_in < ?
                                  AND check_out > ?
                            ");
                            $availabilityStmt->execute([
                                $booking['room_id'],
                                $bookingId,
                                $booking['check_out'],
                                $booking['check_in'],
                            ]);

                            if ($availabilityStmt->fetch()) {
                                $pdo->rollBack();
                                set_admin_flash('danger', 'The room is already reserved for those dates; this reservation cannot be reactivated.');
                            } else {
                                $stmt = $pdo->prepare('UPDATE resort_bookings SET status = ? WHERE id = ?');
                                $stmt->execute([$status, $bookingId]);
                                $pdo->commit();
                                set_admin_flash('success', 'Reservation status updated.');
                            }
                        }
                    }
                } catch (Throwable $error) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Reservation status update failed: ' . $error->getMessage());
                    set_admin_flash('danger', 'Reservation status could not be updated. Please try again.');
                }
            } else {
                $stmt = $pdo->prepare('UPDATE resort_bookings SET status = ? WHERE id = ?');
                $stmt->execute([$status, $bookingId]);
                set_admin_flash('success', 'Reservation status updated.');
            }
        } else {
            set_admin_flash('danger', 'Choose a valid reservation status.');
        }
    } else {
        set_admin_flash('danger', 'Invalid reservation action.');
    }

    header('Location: reservations.php');
    exit;
}

$editingReservationId = filter_var(
    $_GET['edit'] ?? 0,
    FILTER_VALIDATE_INT
);
$editingReservationId = $editingReservationId === false ? 0 : $editingReservationId;

// 2. FETCH RESERVATION RECORDS

$sql = "
    SELECT
        b.*,
        u.full_name,
        u.email,
        r.room_name
    FROM resort_bookings b
    INNER JOIN booking_users u ON u.id = b.user_id
    INNER JOIN booking_rooms r ON r.id = b.room_id
    ORDER BY b.created_at DESC
";

$stmt = $pdo->query($sql);

$reservations = $stmt->fetchAll();
$rooms = $pdo->query("
    SELECT id, room_name, capacity, status
    FROM booking_rooms
    ORDER BY room_name ASC
")->fetchAll();

// 3. PAGE SETTINGS

$adminTitle = 'Reservations';

require __DIR__ . '/_layout_top.php';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    
    RESERVATION MANAGEMENT TABLE

<div class="content-card">

    <h5>Reservation List</h5>

    <p class="text-secondary small">
        Edit booking details, update reservation status, or cancel eligible reservations.
    </p>

    <div class="table-responsive">

        <table class="table align-middle">

            <thead>

                <tr>
                    <th>Booking Code</th>
                    <th>Guest</th>
                    <th>Room</th>
                    <th>Stay</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>

            </thead>

            <tbody>

                <?php if (!empty($reservations)): ?>

                    <?php foreach ($reservations as $reservation): ?>

                        <tr>

                            <!-- Booking Code -->
                            <td>

                                <strong>
                                    <?= e($reservation['booking_code']) ?>
                                </strong>

                            </td>

                            <!-- Guest Information -->
                            <td>

                                <strong>
                                    <?= e($reservation['full_name']) ?>
                                </strong>

                                <div class="small text-secondary">
                                    <?= e($reservation['email']) ?>
                                </div>

                            </td>

                            <!-- Room -->
                            <td>
                                <?= e($reservation['room_name']) ?>
                            </td>

                            <!-- Check-in and Check-out -->
                            <td>

                                <?= e(format_display_date($reservation['check_in'])) ?>

                                <span class="text-secondary">–</span>

                                <?= e(format_display_date($reservation['check_out'])) ?>

                            </td>

                            <!-- Total Amount -->
                            <td>

                                <strong>
                                    <?= money($reservation['total_amount']) ?>
                                </strong>

                            </td>

                            <!-- Reservation Status -->
                            <td>

                                <?php

                                $status = $reservation['status'];

                                $statusBadges = [
                                    'pending'     => 'text-bg-warning',
                                    'confirmed'   => 'text-bg-success',
                                    'checked_in'  => 'text-bg-primary',
                                    'checked_out' => 'text-bg-secondary',
                                    'cancelled'   => 'text-bg-danger'
                                ];

                                $badgeClass = $statusBadges[$status]
                                    ?? 'text-bg-secondary';

                                $statusLabel = ucwords(
                                    str_replace('_', ' ', $status)
                                );

                                ?>

                                <span class="badge <?= e($badgeClass) ?>">
                                    <?= e($statusLabel) ?>
                                </span>

                            </td>

                            <!-- Update Reservation Status -->
                            <td>

                                <details
                                    class="mb-2"
                                    id="edit-reservation-<?= (int) $reservation['id'] ?>"
                                    <?= $editingReservationId === (int) $reservation['id'] ? 'open' : '' ?>
                                >
                                    <summary
                                        class="btn btn-sm btn-outline-primary w-100 text-start"
                                        style="list-style: none"
                                    >
                                        <i class="fa-solid fa-pen-to-square me-1"></i>
                                        Edit reservation
                                    </summary>
                                    <form method="POST" class="d-grid gap-1 mt-2">
                                        <input type="hidden" name="action" value="edit">
                                        <input type="hidden" name="id" value="<?= (int) $reservation['id'] ?>">
                                        <select class="form-select form-select-sm" name="room_id" required>
                                            <?php foreach ($rooms as $room): ?>
                                                <option
                                                    value="<?= (int) $room['id'] ?>"
                                                    <?= (int) $room['id'] === (int) $reservation['room_id'] ? 'selected' : '' ?>
                                                >
                                                    <?= e($room['room_name']) ?><?= $room['status'] === 'available' ? '' : ' (inactive)' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input class="form-control form-control-sm" type="date" name="check_in" value="<?= e($reservation['check_in']) ?>" required>
                                        <input class="form-control form-control-sm" type="date" name="check_out" value="<?= e($reservation['check_out']) ?>" required>
                                        <input class="form-control form-control-sm" type="number" name="guests" min="1" max="255" step="1" inputmode="numeric" value="<?= (int) $reservation['guests'] ?>" required>
                                        <textarea class="form-control form-control-sm" name="special_request" rows="2" maxlength="5000" placeholder="Special request" data-text-only><?= e($reservation['special_request']) ?></textarea>
                                        <button type="submit" class="btn btn-sm btn-outline-dark">Save details</button>
                                    </form>
                                </details>

                                <?php if (in_array($reservation['status'], ['pending', 'confirmed'], true)): ?>
                                    <form method="POST" class="mb-2" onsubmit="return confirm('Cancel this reservation? Its history and payment record will be kept.');">
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="id" value="<?= (int) $reservation['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
                                    </form>
                                <?php endif; ?>

                                <form
                                    method="POST"
                                    class="d-flex gap-1"
                                >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="status"
                                    >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int) $reservation['id'] ?>"
                                    >

                                    <select
                                        class="form-select form-select-sm"
                                        name="status"
                                    >

                                        <?php

                                        $allowedStatuses = [
                                            'pending',
                                            'confirmed',
                                            'checked_in',
                                            'checked_out',
                                            'cancelled'
                                        ];

                                        foreach ($allowedStatuses as $statusOption):

                                        ?>

                                            <option
                                                value="<?= e($statusOption) ?>"
                                                <?= $statusOption === $reservation['status'] ? 'selected' : '' ?>
                                            >

                                                <?= e(
                                                    ucwords(
                                                        str_replace(
                                                            '_',
                                                            ' ',
                                                            $statusOption
                                                        )
                                                    )
                                                ) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <button
                                        type="submit"
                                        class="btn btn-sm btn-dark"
                                    >
                                        Save
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td
                            colspan="7"
                            class="text-center text-secondary py-4"
                        >
                            No reservations found.
                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>
</body>
</html>

<?php require __DIR__ . '/_layout_bottom.php'; ?>