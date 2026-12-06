
<?php
// =====================================================
// 1. DATABASE CONNECTION AND LOGIN REQUIREMENT
// =====================================================

require_once __DIR__ . '/config.php';

require_login();

if (!isset($_SESSION['my_bookings_csrf_token'])) {
    $_SESSION['my_bookings_csrf_token'] = bin2hex(random_bytes(32));
}
$myBookingsCsrfToken = $_SESSION['my_bookings_csrf_token'];

function set_my_bookings_flash(string $type, string $message): void
{
    $_SESSION['my_bookings_flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $idInput = $_POST['id'] ?? 0;
    $bookingId = is_scalar($idInput) ? (int) $idInput : 0;
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($myBookingsCsrfToken, $csrfToken) ||
        $bookingId < 1
    ) {
        set_my_bookings_flash('danger', 'The request could not be verified. Reload the page and try again.');
    } elseif ($action === 'cancel') {
        $pdo->beginTransaction();
        $bookingStmt = $pdo->prepare("
            SELECT b.status, COALESCE(p.payment_status, 'unpaid') AS payment_status
            FROM resort_bookings b
            LEFT JOIN booking_payments p ON p.booking_id = b.id
            WHERE b.id = ?
              AND b.user_id = ?
            FOR UPDATE
        ");
        $bookingStmt->execute([$bookingId, $_SESSION['user_id']]);
        $booking = $bookingStmt->fetch();

        if (!$booking) {
            $pdo->rollBack();
            set_my_bookings_flash('warning', 'That reservation could not be found in your account.');
        } elseif ($booking['status'] !== 'pending') {
            $pdo->rollBack();
            set_my_bookings_flash('warning', 'Only pending reservations can be cancelled here.');
        } elseif ($booking['payment_status'] === 'paid') {
            $pdo->rollBack();
            set_my_bookings_flash('warning', 'This reservation is paid. Contact the resort to request cancellation.');
        } else {
            $cancelStmt = $pdo->prepare("
                UPDATE resort_bookings
                SET status = 'cancelled'
                WHERE id = ?
                  AND user_id = ?
                  AND status = 'pending'
            ");
            $cancelStmt->execute([$bookingId, $_SESSION['user_id']]);

            if ($cancelStmt->rowCount() > 0) {
                $pdo->commit();
                set_my_bookings_flash('success', 'Reservation cancelled and its history retained. Contact the resort if you already submitted payment.');
            } else {
                $pdo->rollBack();
                set_my_bookings_flash('warning', 'The reservation is no longer pending.');
            }
        }
    } elseif ($action === 'edit') {
        $roomInput = $_POST['room_id'] ?? 0;
        $roomId = is_scalar($roomInput) ? (int) $roomInput : 0;
        $checkIn = $_POST['check_in'] ?? '';
        $checkOut = $_POST['check_out'] ?? '';
        $guests = filter_var($_POST['guests'] ?? null, FILTER_VALIDATE_INT);
        $specialRequest = $_POST['special_request'] ?? '';

        $checkInDate = is_string($checkIn) ? DateTime::createFromFormat('!Y-m-d', $checkIn) : false;
        $checkOutDate = is_string($checkOut) ? DateTime::createFromFormat('!Y-m-d', $checkOut) : false;
        $validDates = $checkInDate !== false &&
            $checkOutDate !== false &&
            $checkInDate->format('Y-m-d') === $checkIn &&
            $checkOutDate->format('Y-m-d') === $checkOut &&
            $checkInDate >= new DateTime('today') &&
            $checkOutDate > $checkInDate;

        if (
            $roomId < 1 ||
            !$validDates ||
            $guests === false ||
            $guests < 1 ||
            $guests > 255 ||
            !is_string($specialRequest) ||
            input_text_length($specialRequest) > 5000
        ) {
            set_my_bookings_flash('danger', 'Enter a valid room, future check-in date, check-out date, guest count, and request.');
        } else {
            $pdo->beginTransaction();
            $bookingStmt = $pdo->prepare("
                SELECT b.status, COALESCE(p.payment_status, 'unpaid') AS payment_status
                FROM resort_bookings b
                LEFT JOIN booking_payments p ON p.booking_id = b.id
                WHERE b.id = ?
                  AND b.user_id = ?
                FOR UPDATE
            ");
            $bookingStmt->execute([$bookingId, $_SESSION['user_id']]);
            $booking = $bookingStmt->fetch();

            if (!$booking) {
                $pdo->rollBack();
                set_my_bookings_flash('warning', 'That reservation could not be found in your account.');
            } elseif ($booking['status'] !== 'pending') {
                $pdo->rollBack();
                set_my_bookings_flash('warning', 'Only pending reservations can be edited here.');
            } elseif ($booking['payment_status'] !== 'unpaid') {
                $pdo->rollBack();
                set_my_bookings_flash('warning', 'Edit the reservation before submitting payment, or contact the resort for help.');
            } else {
                $roomStmt = $pdo->prepare("
                    SELECT id, room_name, capacity, price_per_night
                    FROM booking_rooms
                    WHERE id = ?
                      AND status = 'available'
                    FOR UPDATE
                ");
                $roomStmt->execute([$roomId]);
                $room = $roomStmt->fetch();

                if (!$room || $guests > (int) $room['capacity']) {
                    $pdo->rollBack();
                    set_my_bookings_flash('danger', 'Choose an available room that can accommodate the guest count.');
                } else {
                    $availabilityStmt = $pdo->prepare("
                        SELECT check_in, check_out, status
                        FROM resort_bookings
                        WHERE room_id = ?
                          AND id <> ?
                          AND status IN ('pending', 'confirmed', 'checked_in')
                          AND check_in < ?
                          AND check_out > ?
                    ");
                    $availabilityStmt->execute([
                        $roomId,
                        $bookingId,
                        $checkOut,
                        $checkIn,
                    ]);

                    $conflictingBookings = $availabilityStmt->fetchAll(PDO::FETCH_ASSOC);

                    if ($conflictingBookings) {
                        $pdo->rollBack();
                        record_booking_conflict_attempt(
                            $pdo,
                            $roomId,
                            $room['room_name'],
                            (int) $_SESSION['user_id'],
                            (string) ($_SESSION['name'] ?? 'Guest'),
                            $checkIn,
                            $checkOut
                        );
                        $conflictingDates = array_map(
                            static function (array $conflict): string {
                                return format_display_date($conflict['check_in']) . ' to ' . format_display_date($conflict['check_out']);
                            },
                            $conflictingBookings
                        );
                        set_my_bookings_flash(
                            'danger',
                            'This room is already reserved for the selected dates. Please choose another available date or room. Conflicting dates: ' .
                                implode('; ', $conflictingDates)
                        );
                    } else {
                        $nights = (int) $checkInDate->diff($checkOutDate)->days;
                        $total = round($nights * (float) $room['price_per_night'], 2);

                        if ($nights > 65535 || $total > 9999999999.99) {
                            $pdo->rollBack();
                            set_my_bookings_flash('danger', 'The requested stay exceeds the supported booking limits.');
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
                                  AND user_id = ?
                                  AND status = 'pending'
                            ");
                            $updateStmt->execute([
                                $roomId,
                                $checkIn,
                                $checkOut,
                                $guests,
                                $nights,
                                $total,
                                trim($specialRequest),
                                $bookingId,
                                $_SESSION['user_id'],
                            ]);

                            $paymentStmt = $pdo->prepare("
                                UPDATE booking_payments
                                SET amount = ?
                                WHERE booking_id = ?
                                  AND payment_status = 'unpaid'
                            ");
                            $paymentStmt->execute([$total, $bookingId]);
                            $pdo->commit();
                            set_my_bookings_flash('success', 'Reservation updated and the total rent recalculated.');
                        }
                    }
                }
            }
        }
    } else {
        set_my_bookings_flash('danger', 'Invalid reservation action.');
    }

    $returnTo = $_POST['return_to'] ?? '';
    $returnRoomInput = $_POST['return_room_id'] ?? 0;
    $returnRoomId = is_scalar($returnRoomInput) ? (int) $returnRoomInput : 0;
    $redirectLocation = 'my-bookings.php';

    if ($returnTo === 'book-room' && $returnRoomId > 0) {
        $redirectLocation = 'book.php?room=' . $returnRoomId;
    }

    header('Location: ' . $redirectLocation);
    exit;
}

$myBookingsFlash = $_SESSION['my_bookings_flash'] ?? null;
unset($_SESSION['my_bookings_flash']);

$availableRooms = $pdo->query("
    SELECT id, room_name, capacity, price_per_night
    FROM booking_rooms
    WHERE status = 'available'
    ORDER BY room_name ASC
")->fetchAll(PDO::FETCH_ASSOC);
$bookingActionReturnTo = 'my-bookings';
$bookRoomReturnId = 0;

// =====================================================
// 2. FETCH CUSTOMER RESERVATIONS
// =====================================================

$bookingStmt = $pdo->prepare("
    SELECT
        b.*,
        r.room_name,
        p.payment_status

    FROM resort_bookings b

    INNER JOIN booking_rooms r
        ON r.id = b.room_id

    LEFT JOIN booking_payments p
        ON p.booking_id = b.id

    WHERE b.user_id = ?

    ORDER BY b.created_at DESC
");

$bookingStmt->execute([
    $_SESSION['user_id']
]);

$bookings = $bookingStmt->fetchAll(PDO::FETCH_ASSOC);


// =====================================================
// 3. PAGE SETTINGS
// =====================================================

$pageTitle = 'My Bookings';


// =====================================================
// 4. PAGE HEADER
// =====================================================

require_once __DIR__ . '/includes/header.php';

?>

<!-- =====================================================
     5. MY RESERVATIONS SECTION
====================================================== -->

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <div class="container section-space">

    <!-- Page Heading -->

    <div class="section-heading">

        <div>

            <span class="eyebrow">
                GUEST ACCOUNT
            </span>

            <h2>
                My Reservations
            </h2>

            <p class="text-secondary mb-0">
                Use the booking actions to edit or cancel pending reservations. Editing is available before payment is submitted.
            </p>

        </div>


        <a href="index.php#rooms" class="btn btn-dark">
            <i class="fa-solid fa-plus me-2"></i>
            Book a Room
        </a>

    </div>


    <!-- =================================================
         6. BOOKING SUCCESS MESSAGE
    ================================================== -->

    <?php if (isset($_GET['created']) && $_GET['created'] === '1'): ?>

        <div class="alert alert-success alert-dismissible fade show system-popup-feedback" role="alert">

            <i class="fa-solid fa-circle-check me-2"></i>

            Your reservation request has been submitted successfully.

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Close"
            ></button>

        </div>

    <?php endif; ?>

    <?php if (is_array($myBookingsFlash) && isset($myBookingsFlash['type'], $myBookingsFlash['message'])): ?>

        <div class="alert alert-<?= e($myBookingsFlash['type']) ?> alert-dismissible fade show system-popup-feedback" role="alert">

            <?= e($myBookingsFlash['message']) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Close"
            ></button>

        </div>

    <?php endif; ?>


    <!-- =================================================
         7. RESERVATIONS TABLE
    ================================================== -->

    <div class="table-responsive bg-white rounded-4 border">

        <table class="table align-middle mb-0">

            <!-- Table Header -->

            <thead>

                <tr>
                    <th>Booking Code</th>
                    <th>Room</th>
                    <th>Dates</th>
                    <th>Total Rent</th>
                    <th>Booking Status</th>
                    <th>Payment Status</th>
                    <th>Booking Actions</th>
                </tr>

            </thead>


            <!-- Table Body -->

            <tbody>

                <?php if (!empty($bookings)): ?>

                    <?php foreach ($bookings as $booking): ?>

                        <?php
                            // Get payment status
                            $paymentStatus = $booking['payment_status'] ?? 'unpaid';

                            // Format booking status
                            $bookingStatus = ucwords(
                                str_replace('_', ' ', $booking['status'])
                            );

                            // Determine payment badge
                            $paymentBadge = 'danger';

                            if ($paymentStatus === 'paid') {
                                $paymentBadge = 'success';
                            } elseif ($paymentStatus === 'pending') {
                                $paymentBadge = 'warning';
                            }
                        ?>

                        <tr>

                            <!-- Booking Code -->

                            <td>
                                <strong>
                                    <?= e($booking['booking_code']) ?>
                                </strong>
                            </td>


                            <!-- Room Name -->

                            <td>
                                <?= e($booking['room_name']) ?>
                            </td>


                            <!-- Check-in and Check-out -->

                            <td>

                                <div class="small">

                                    <?= e(format_display_date($booking['check_in'])) ?>

                                    <span class="text-secondary">
                                        to
                                    </span>

                                    <?= e(format_display_date($booking['check_out'])) ?>

                                </div>

                            </td>


                            <!-- Total Rent -->

                            <td>

                                <strong>
                                    <?= money($booking['total_amount']) ?>
                                </strong>

                            </td>


                            <!-- Booking Status -->

                            <td>

                                <span class="badge text-bg-light">
                                    <?= e($bookingStatus) ?>
                                </span>

                            </td>


                            <!-- Payment Status -->

                            <td>

                                <span class="badge text-bg-<?= $paymentBadge ?>">

                                    <?= e(ucfirst($paymentStatus)) ?>

                                </span>

                            </td>


                            <!-- Payment and Reservation Actions -->

                            <td>

                                <?php if ($booking['status'] !== 'cancelled' && $paymentStatus !== 'paid'): ?>

                                    <a
                                        href="payment.php?booking=<?= (int) $booking['id'] ?>"
                                        class="btn btn-sm btn-dark"
                                    >

                                        <?php if ($paymentStatus === 'pending'): ?>

                                            <i class="fa-solid fa-eye me-1"></i>
                                            View Payment

                                        <?php else: ?>

                                            <i class="fa-solid fa-credit-card me-1"></i>
                                            Pay Rent

                                        <?php endif; ?>

                                    </a>

                                <?php elseif ($booking['status'] === 'cancelled'): ?>

                                    <div class="small text-secondary mb-2">
                                        This reservation is cancelled and can no longer be edited or cancelled again.
                                    </div>
                                    <a href="index.php#rooms" class="btn btn-sm btn-outline-dark">
                                        <i class="fa-solid fa-plus me-1"></i>
                                        Book another room
                                    </a>

                                <?php else: ?>

                                    <span class="small text-success">

                                        <i class="fa-solid fa-circle-check me-1"></i>
                                        Completed

                                    </span>

                                <?php endif; ?>

                                <?php require __DIR__ . '/includes/client_booking_actions.php'; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <!-- Empty Reservations Message -->

                    <tr>

                        <td colspan="7" class="text-center py-5 text-secondary">

                            <i class="fa-solid fa-calendar-xmark fa-2x mb-3 d-block"></i>

                            <h5>
                                No Reservations Found
                            </h5>

                            <p class="mb-3">
                                You don't have any reservations yet.
                            </p>

                            <a href="index.php#rooms" class="btn btn-dark btn-sm">
                                Explore Available Rooms
                            </a>

                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

    <section class="content-card mt-4" aria-labelledby="other-reservations-heading">
        <div class="mb-3">
            <h3 id="other-reservations-heading" class="h5 mb-1">Other Guests’ Reservation History and Schedule</h3>
            <p class="text-secondary small mb-0">View all other guests’ reservation dates and statuses, including past and cancelled bookings. Personal and payment details are private.</p>
        </div>

        <div id="other-reservations-error" class="alert alert-warning d-none" role="status"></div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Room</th>
                        <th>Check-in</th>
                        <th>Check-out</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody id="other-reservations-body">
                    <tr>
                        <td colspan="4" class="text-center text-secondary py-4">Loading reservation schedules…</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

</div>
</body>
</html>


<!-- =====================================================
     8. PAGE FOOTER
====================================================== -->

<script src="js/room-availability.js"></script>
<script src="js/client-reservation-schedule.js"></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>