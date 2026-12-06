<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/admin_feedback.php';
require_once __DIR__ . '/../includes/room_images.php';

require_admin();

if (!isset($_SESSION['archive_delete_token'])) {
    $_SESSION['archive_delete_token'] = bin2hex(random_bytes(32));
}
$archiveDeleteToken = $_SESSION['archive_delete_token'];

function delete_archived_payment_proof(?string $proofPath): void
{
    $prefix = 'uploads/payment-proofs/';
    if (!str_starts_with((string) $proofPath, $prefix)) {
        return;
    }

    $storageDirectory = realpath(dirname(__DIR__) . '/uploads/payment-proofs');
    $proofFile = realpath(dirname(__DIR__) . '/' . $proofPath);
    if (
        $storageDirectory !== false &&
        $proofFile !== false &&
        str_starts_with($proofFile, $storageDirectory . DIRECTORY_SEPARATOR) &&
        is_file($proofFile)
    ) {
        unlink($proofFile);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $type = $_POST['type'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete' && $id > 0) {
        $submittedToken = $_POST['csrf_token'] ?? '';
        if (!is_string($submittedToken) || !hash_equals($archiveDeleteToken, $submittedToken)) {
            set_admin_flash('danger', 'The delete request could not be verified. Reload the page and try again.');
        } elseif ($type === 'room') {
            $roomStmt = $pdo->prepare("
                SELECT image_path
                FROM booking_rooms
                WHERE id = ?
                  AND status = 'inactive'
            ");
            $roomStmt->execute([$id]);
            $imagePath = $roomStmt->fetchColumn();

            if ($imagePath === false) {
                set_admin_flash('warning', 'The room is no longer archived.');
            } else {
                $bookingStmt = $pdo->prepare('SELECT COUNT(*) FROM resort_bookings WHERE room_id = ?');
                $bookingStmt->execute([$id]);
                if ((int) $bookingStmt->fetchColumn() > 0) {
                    set_admin_flash('danger', 'This room has reservation history and cannot be permanently deleted.');
                } else {
                    $deleteStmt = $pdo->prepare("
                        DELETE FROM booking_rooms
                        WHERE id = ?
                          AND status = 'inactive'
                    ");
                    $deleteStmt->execute([$id]);

                    if ($deleteStmt->rowCount() > 0) {
                        if ($imagePath !== null && $imagePath !== '') {
                            $imageUseStmt = $pdo->prepare('SELECT COUNT(*) FROM booking_rooms WHERE image_path = ?');
                            $imageUseStmt->execute([$imagePath]);
                            if ((int) $imageUseStmt->fetchColumn() === 0) {
                                delete_room_image($imagePath);
                            }
                        }
                        set_admin_flash('success', 'Room permanently deleted.');
                    } else {
                        set_admin_flash('warning', 'The room is no longer archived.');
                    }
                }
            }
        } elseif ($type === 'facility') {
            $stmt = $pdo->prepare("
                DELETE FROM facilities
                WHERE id = ?
                  AND status = 'inactive'
            ");
            $stmt->execute([$id]);
            $deleted = $stmt->rowCount() > 0;
            set_admin_flash($deleted ? 'success' : 'warning', $deleted ? 'Facility permanently deleted.' : 'The facility is no longer archived.');
        } elseif ($type === 'employee') {
            $employeeStmt = $pdo->prepare("
                SELECT email
                FROM resort_employees
                WHERE id = ?
                  AND employment_status = 'inactive'
            ");
            $employeeStmt->execute([$id]);
            $email = $employeeStmt->fetchColumn();

            if ($email === false) {
                set_admin_flash('warning', 'The employee is no longer archived.');
            } else {
                $userId = false;
                if ($email !== null && $email !== '') {
                    $userStmt = $pdo->prepare("
                        SELECT id
                        FROM booking_users
                        WHERE role = 'employee'
                          AND email = ?
                        LIMIT 1
                    ");
                    $userStmt->execute([$email]);
                    $userId = $userStmt->fetchColumn();
                }

                $hasBookings = false;
                if ($userId !== false) {
                    $bookingStmt = $pdo->prepare('SELECT COUNT(*) FROM resort_bookings WHERE user_id = ?');
                    $bookingStmt->execute([$userId]);
                    $hasBookings = (int) $bookingStmt->fetchColumn() > 0;
                }

                if ($hasBookings) {
                    set_admin_flash('danger', 'This employee login is referenced by reservation history and cannot be deleted.');
                } else {
                    $pdo->beginTransaction();
                    if ($userId !== false) {
                        $deleteUserStmt = $pdo->prepare("
                            DELETE FROM booking_users
                            WHERE id = ?
                              AND role = 'employee'
                        ");
                        $deleteUserStmt->execute([$userId]);
                    }
                    $deleteEmployeeStmt = $pdo->prepare("
                        DELETE FROM resort_employees
                        WHERE id = ?
                          AND employment_status = 'inactive'
                    ");
                    $deleteEmployeeStmt->execute([$id]);
                    $pdo->commit();
                    set_admin_flash('success', 'Employee record and any matching login permanently deleted.');
                }
            }
        } elseif ($type === 'guest') {
            $bookingStmt = $pdo->prepare('SELECT COUNT(*) FROM resort_bookings WHERE user_id = ?');
            $bookingStmt->execute([$id]);
            if ((int) $bookingStmt->fetchColumn() > 0) {
                set_admin_flash('danger', 'This guest has reservation history and cannot be permanently deleted.');
            } else {
                $stmt = $pdo->prepare("
                    DELETE FROM booking_users
                    WHERE id = ?
                      AND role = 'guest'
                      AND active = 0
                ");
                $stmt->execute([$id]);
                $deleted = $stmt->rowCount() > 0;
                set_admin_flash($deleted ? 'success' : 'warning', $deleted ? 'Guest permanently deleted.' : 'The guest is no longer archived.');
            }
        } elseif ($type === 'reservation') {
            $paymentStmt = $pdo->prepare('SELECT id FROM booking_payments WHERE booking_id = ?');
            $paymentStmt->execute([$id]);
            if ($paymentStmt->fetchColumn() !== false) {
                set_admin_flash('danger', 'This reservation still has a payment record. Permanently delete it first (archive it under Payments if needed).');
            } else {
                $stmt = $pdo->prepare("
                    DELETE FROM resort_bookings
                    WHERE id = ?
                      AND status = 'cancelled'
                ");
                $stmt->execute([$id]);
                $deleted = $stmt->rowCount() > 0;
                set_admin_flash($deleted ? 'success' : 'warning', $deleted ? 'Reservation permanently deleted.' : 'The reservation is no longer cancelled.');
            }
        } elseif ($type === 'payment') {
            $paymentStmt = $pdo->prepare("
                SELECT proof_image
                FROM booking_payments
                WHERE id = ?
                  AND archived_at IS NOT NULL
            ");
            $paymentStmt->execute([$id]);
            $proofPath = $paymentStmt->fetchColumn();

            if ($proofPath === false) {
                set_admin_flash('warning', 'The payment is no longer archived.');
            } else {
                $stmt = $pdo->prepare("
                    DELETE FROM booking_payments
                    WHERE id = ?
                      AND archived_at IS NOT NULL
                ");
                $stmt->execute([$id]);

                if ($stmt->rowCount() > 0) {
                    if ($proofPath !== null && $proofPath !== '') {
                        $proofUseStmt = $pdo->prepare('SELECT COUNT(*) FROM booking_payments WHERE proof_image = ?');
                        $proofUseStmt->execute([$proofPath]);
                        if ((int) $proofUseStmt->fetchColumn() === 0) {
                            delete_archived_payment_proof($proofPath);
                        }
                    }
                    set_admin_flash('success', 'Payment permanently deleted; any unshared proof image was removed.');
                } else {
                    set_admin_flash('warning', 'The payment is no longer archived.');
                }
            }
        } else {
            set_admin_flash('danger', 'Invalid archive item.');
        }
    } elseif ($action === 'restore' && $id > 0) {
        if ($type === 'room') {
            $status = $_POST['status'] ?? '';
            if (in_array($status, ['available', 'maintenance'], true)) {
                $stmt = $pdo->prepare("
                    UPDATE booking_rooms
                    SET status = ?
                    WHERE id = ?
                      AND status = 'inactive'
                ");
                $stmt->execute([$status, $id]);
                set_admin_flash($stmt->rowCount() > 0 ? 'success' : 'warning', 'Room restore request processed.');
            } else {
                set_admin_flash('danger', 'Choose a valid status for the room.');
            }
        } elseif ($type === 'facility') {
            $status = $_POST['status'] ?? '';
            if (in_array($status, ['available', 'maintenance'], true)) {
                $stmt = $pdo->prepare("
                    UPDATE facilities
                    SET status = ?
                    WHERE id = ?
                      AND status = 'inactive'
                ");
                $stmt->execute([$status, $id]);
                set_admin_flash($stmt->rowCount() > 0 ? 'success' : 'warning', 'Facility restore request processed.');
            } else {
                set_admin_flash('danger', 'Choose a valid status for the facility.');
            }
        } elseif ($type === 'employee') {
            $employeeStmt = $pdo->prepare("
                SELECT email
                FROM resort_employees
                WHERE id = ?
                  AND employment_status = 'inactive'
            ");
            $employeeStmt->execute([$id]);
            $email = $employeeStmt->fetchColumn();

            if ($email !== false) {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("
                    UPDATE resort_employees
                    SET employment_status = 'active'
                    WHERE id = ?
                ");
                $stmt->execute([$id]);
                if ($email !== null && $email !== '') {
                    $userStmt = $pdo->prepare("
                        UPDATE booking_users
                        SET active = 1
                        WHERE role = 'employee'
                          AND email = ?
                    ");
                    $userStmt->execute([$email]);
                }
                $pdo->commit();
                set_admin_flash('success', 'Employee restored and matching employee login enabled.');
            } else {
                set_admin_flash('warning', 'The employee is no longer archived.');
            }
        } elseif ($type === 'guest') {
            $stmt = $pdo->prepare("
                UPDATE booking_users
                SET active = 1
                WHERE id = ?
                  AND role = 'guest'
                  AND active = 0
            ");
            $stmt->execute([$id]);
            set_admin_flash($stmt->rowCount() > 0 ? 'success' : 'warning', 'Guest restore request processed.');
        } elseif ($type === 'payment') {
            $stmt = $pdo->prepare("
                UPDATE booking_payments
                SET archived_at = NULL
                WHERE id = ?
                  AND archived_at IS NOT NULL
            ");
            $stmt->execute([$id]);
            set_admin_flash($stmt->rowCount() > 0 ? 'success' : 'warning', 'Payment restore request processed.');
        } elseif ($type === 'reservation') {
            try {
                $pdo->beginTransaction();
                $bookingStmt = $pdo->prepare("
                    SELECT b.room_id, b.check_in, b.check_out, b.guests, b.status, p.payment_status
                    FROM resort_bookings b
                    LEFT JOIN booking_payments p ON p.booking_id = b.id
                    WHERE b.id = ?
                    FOR UPDATE
                ");
                $bookingStmt->execute([$id]);
                $booking = $bookingStmt->fetch();

                if (!$booking || $booking['status'] !== 'cancelled') {
                    $pdo->rollBack();
                    set_admin_flash('warning', 'The reservation is no longer cancelled.');
                } else {
                    $roomStmt = $pdo->prepare("
                        SELECT capacity, status
                        FROM booking_rooms
                        WHERE id = ?
                        FOR UPDATE
                    ");
                    $roomStmt->execute([$booking['room_id']]);
                    $room = $roomStmt->fetch();

                    if (!$room || $room['status'] !== 'available' || (int) $booking['guests'] > (int) $room['capacity']) {
                        $pdo->rollBack();
                        set_admin_flash('danger', 'Restore the room or update its capacity before restoring this reservation.');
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
                            $id,
                            $booking['check_out'],
                            $booking['check_in'],
                        ]);

                        if ($availabilityStmt->fetch()) {
                            $pdo->rollBack();
                            set_admin_flash('danger', 'The room is already booked for those dates; the reservation cannot be restored.');
                        } else {
                            $status = $booking['payment_status'] === 'paid' ? 'confirmed' : 'pending';
                            $stmt = $pdo->prepare("
                                UPDATE resort_bookings
                                SET status = ?
                                WHERE id = ?
                                  AND status = 'cancelled'
                            ");
                            $stmt->execute([$status, $id]);
                            $pdo->commit();
                            set_admin_flash($stmt->rowCount() > 0 ? 'success' : 'warning', 'Reservation restore request processed.');
                        }
                    }
                }
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Archived reservation restore failed: ' . $error->getMessage());
                set_admin_flash('danger', 'The reservation could not be restored. Please try again.');
            }
        } else {
            set_admin_flash('danger', 'Invalid archive item.');
        }
    } else {
        set_admin_flash('danger', 'Invalid archive action.');
    }

    header('Location: archive.php');
    exit;
}

$rooms = $pdo->query("
    SELECT id, room_name, room_type, status, updated_at
    FROM booking_rooms
    WHERE status = 'inactive'
    ORDER BY updated_at DESC
")->fetchAll();

$facilities = $pdo->query("
    SELECT id, facility_name, description, updated_at
    FROM facilities
    WHERE status = 'inactive'
    ORDER BY updated_at DESC
")->fetchAll();

$guests = $pdo->query("
    SELECT id, full_name, email, updated_at
    FROM booking_users
    WHERE role = 'guest'
      AND active = 0
    ORDER BY updated_at DESC
")->fetchAll();

$reservations = $pdo->query("
    SELECT b.id, b.booking_code, b.check_in, b.check_out, b.guests, b.total_amount,
           u.full_name, r.room_name
    FROM resort_bookings b
    INNER JOIN booking_users u ON u.id = b.user_id
    INNER JOIN booking_rooms r ON r.id = b.room_id
    WHERE b.status = 'cancelled'
    ORDER BY b.updated_at DESC
")->fetchAll();

$payments = $pdo->query("
    SELECT p.id, p.amount, p.payment_method, p.payment_status, p.archived_at, p.proof_image,
           b.booking_code, u.full_name
    FROM booking_payments p
    INNER JOIN resort_bookings b ON b.id = p.booking_id
    INNER JOIN booking_users u ON u.id = b.user_id
    WHERE p.archived_at IS NOT NULL
    ORDER BY p.archived_at DESC
")->fetchAll();

$adminTitle = 'Archive';
require __DIR__ . '/_layout_top.php';
?>

<div class="content-card mb-4">
    <h5>Archived records</h5>
    <p class="text-secondary mb-0">
        Restore inactive rooms, facilities, guests, cancelled reservations, and archived payments.
        Permanent deletion cannot be undone. Records with dependent reservation or payment history must be cleared in order first.
    </p>
</div>

<div class="content-card mb-4">
    <h5>Rooms <span class="badge text-bg-secondary"><?= count($rooms) ?></span></h5>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Room</th><th>Type</th><th>Archived / updated</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($rooms as $room): ?>
                    <tr>
                        <td><?= e($room['room_name']) ?></td>
                        <td><?= e($room['room_type']) ?></td>
                        <td><?= e(format_display_datetime($room['updated_at'])) ?></td>
                        <td>
                            <div class="d-grid gap-2">
                                <form method="POST" class="d-flex gap-2">
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="type" value="room">
                                    <input type="hidden" name="id" value="<?= (int) $room['id'] ?>">
                                    <select class="form-select form-select-sm" name="status">
                                        <option value="available">Available</option>
                                        <option value="maintenance">Maintenance</option>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-outline-success">Restore</button>
                                </form>
                                <form method="POST" onsubmit="return confirm('Permanently delete this room? This cannot be undone.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="type" value="room">
                                    <input type="hidden" name="id" value="<?= (int) $room['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($archiveDeleteToken) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete permanently</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rooms): ?><tr><td colspan="4" class="text-center text-secondary">No archived rooms.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="content-card mb-4">
    <h5>Facilities <span class="badge text-bg-secondary"><?= count($facilities) ?></span></h5>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Facility</th><th>Description</th><th>Updated</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($facilities as $facility): ?>
                    <tr>
                        <td><?= e($facility['facility_name']) ?></td>
                        <td><?= e($facility['description']) ?></td>
                        <td><?= e(format_display_datetime($facility['updated_at'])) ?></td>
                        <td>
                            <div class="d-grid gap-2">
                                <form method="POST" class="d-flex gap-2">
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="type" value="facility">
                                    <input type="hidden" name="id" value="<?= (int) $facility['id'] ?>">
                                    <select class="form-select form-select-sm" name="status">
                                        <option value="available">Available</option>
                                        <option value="maintenance">Maintenance</option>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-outline-success">Restore</button>
                                </form>
                                <form method="POST" onsubmit="return confirm('Permanently delete this facility? This cannot be undone.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="type" value="facility">
                                    <input type="hidden" name="id" value="<?= (int) $facility['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($archiveDeleteToken) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete permanently</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$facilities): ?><tr><td colspan="4" class="text-center text-secondary">No archived facilities.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="content-card mb-4">
    <h5>Guests <span class="badge text-bg-secondary"><?= count($guests) ?></span></h5>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Name</th><th>Email</th><th>Updated</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($guests as $guest): ?>
                    <tr>
                        <td><?= e($guest['full_name']) ?></td>
                        <td><?= e($guest['email']) ?></td>
                        <td><?= e(format_display_datetime($guest['updated_at'])) ?></td>
                        <td>
                            <div class="d-grid gap-2">
                                <form method="POST">
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="type" value="guest">
                                    <input type="hidden" name="id" value="<?= (int) $guest['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success">Restore</button>
                                </form>
                                <form method="POST" onsubmit="return confirm('Permanently delete this guest account? This cannot be undone.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="type" value="guest">
                                    <input type="hidden" name="id" value="<?= (int) $guest['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($archiveDeleteToken) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete permanently</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$guests): ?><tr><td colspan="4" class="text-center text-secondary">No archived guests.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="content-card mb-4">
    <h5>Cancelled reservations <span class="badge text-bg-secondary"><?= count($reservations) ?></span></h5>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Booking</th><th>Guest</th><th>Room</th><th>Dates</th><th>Amount</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($reservations as $reservation): ?>
                    <tr>
                        <td><?= e($reservation['booking_code']) ?></td>
                        <td><?= e($reservation['full_name']) ?></td>
                        <td><?= e($reservation['room_name']) ?></td>
                        <td><?= e(format_display_date($reservation['check_in'])) ?> - <?= e(format_display_date($reservation['check_out'])) ?></td>
                        <td><?= money($reservation['total_amount']) ?></td>
                        <td>
                            <div class="d-grid gap-2">
                                <form method="POST">
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="type" value="reservation">
                                    <input type="hidden" name="id" value="<?= (int) $reservation['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success">Restore</button>
                                </form>
                                <form method="POST" onsubmit="return confirm('Permanently delete this cancelled reservation? This cannot be undone.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="type" value="reservation">
                                    <input type="hidden" name="id" value="<?= (int) $reservation['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($archiveDeleteToken) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete permanently</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$reservations): ?><tr><td colspan="6" class="text-center text-secondary">No cancelled reservations.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="content-card">
    <h5>Archived payments <span class="badge text-bg-secondary"><?= count($payments) ?></span></h5>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Booking</th><th>Guest</th><th>Amount</th><th>Method</th><th>Archived</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($payments as $payment): ?>
                    <tr>
                        <td><?= e($payment['booking_code']) ?></td>
                        <td><?= e($payment['full_name']) ?></td>
                        <td><?= money($payment['amount']) ?></td>
                        <td><?= e(str_replace('_', ' ', ucfirst($payment['payment_method']))) ?></td>
                        <td><?= e(format_display_datetime($payment['archived_at'])) ?></td>
                        <td>
                            <div class="d-grid gap-2">
                                <form method="POST">
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="type" value="payment">
                                    <input type="hidden" name="id" value="<?= (int) $payment['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success">Restore</button>
                                </form>
                                <form method="POST" onsubmit="return confirm('Permanently delete this archived payment and its proof image? This cannot be undone.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="type" value="payment">
                                    <input type="hidden" name="id" value="<?= (int) $payment['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($archiveDeleteToken) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete permanently</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$payments): ?><tr><td colspan="6" class="text-center text-secondary">No archived payments.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
