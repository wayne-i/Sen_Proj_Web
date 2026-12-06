
<?php
// 1. DATABASE CONNECTION AND LOGIN REQUIREMENT

require_once __DIR__ . '/config.php';

require_login();

if (!isset($_SESSION['my_bookings_csrf_token'])) {
    $_SESSION['my_bookings_csrf_token'] = bin2hex(random_bytes(32));
}
$myBookingsCsrfToken = $_SESSION['my_bookings_csrf_token'];
$myBookingsFlash = $_SESSION['my_bookings_flash'] ?? null;
unset($_SESSION['my_bookings_flash']);


// 2. GET AND VALIDATE ROOM INFORMATION

$roomId = (int) ($_POST['room_id'] ?? $_GET['room'] ?? 0);

$roomStmt = $pdo->prepare("
    SELECT *
    FROM booking_rooms
    WHERE id = ?
      AND status = 'available'
");

$roomStmt->execute([$roomId]);

$room = $roomStmt->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    http_response_code(404);
    exit('Room not found or unavailable.');
}


// 3. INITIALIZE MESSAGES

$error = '';
$conflictingBookings = [];
$bookingActionReturnTo = 'book-room';
$bookRoomReturnId = $roomId;

$pendingBookingsStmt = $pdo->prepare("
    SELECT
        b.*,
        r.room_name,
        COALESCE(p.payment_status, 'unpaid') AS payment_status
    FROM resort_bookings b
    INNER JOIN booking_rooms r ON r.id = b.room_id
    LEFT JOIN booking_payments p ON p.booking_id = b.id
    WHERE b.user_id = ?
      AND b.status = 'pending'
    ORDER BY b.created_at DESC
");
$pendingBookingsStmt->execute([$_SESSION['user_id']]);
$pendingBookings = $pendingBookingsStmt->fetchAll(PDO::FETCH_ASSOC);

$availableRooms = $pdo->query("
    SELECT id, room_name, room_type, capacity, price_per_night
    FROM booking_rooms
    WHERE status = 'available'
    ORDER BY room_name ASC
")->fetchAll(PDO::FETCH_ASSOC);


// 4. PROCESS RESERVATION FORM


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Get submitted form values
    $checkIn = trim($_POST['check_in'] ?? '');
    $checkOut = trim($_POST['check_out'] ?? '');

    $guests = filter_var($_POST['guests'] ?? null, FILTER_VALIDATE_INT);

    $specialRequest = trim($_POST['special_request'] ?? '');


    // -------------------------------------------------
    // 4.1 VALIDATE DATES
    // -------------------------------------------------

    $checkInDate = DateTime::createFromFormat('!Y-m-d', $checkIn);
    $checkOutDate = DateTime::createFromFormat('!Y-m-d', $checkOut);

    $validCheckIn = $checkInDate &&
        $checkInDate->format('Y-m-d') === $checkIn;

    $validCheckOut = $checkOutDate &&
        $checkOutDate->format('Y-m-d') === $checkOut;

    $today = new DateTime('today');

    if (
        !$validCheckIn ||
        !$validCheckOut ||
        $checkInDate < $today ||
        $checkOutDate <= $checkInDate
    ) {

        $error = 'Please select valid check-in and check-out dates.';

    }

    // -------------------------------------------------
    // 4.2 VALIDATE NUMBER OF GUESTS
    // -------------------------------------------------

    elseif (
        $guests === false ||
        $guests < 1 ||
        $guests > 255 ||
        $guests > (int) $room['capacity']
    ) {

        $error = 'Enter a whole-number guest count within the selected room capacity.';

    }

    elseif (input_text_length($specialRequest) > 5000) {

        $error = 'Special requests must be 5,000 characters or fewer.';

    }

    // -------------------------------------------------
    // 4.3 CHECK AVAILABILITY AND CREATE ATOMICALLY
    // -------------------------------------------------

    else {
        $nights = (int) $checkInDate->diff($checkOutDate)->days;

        if ($nights > 65535) {
            $error = 'The requested stay exceeds the supported booking limits.';
        } else {
            try {
                $pdo->beginTransaction();

                $lockedRoomStmt = $pdo->prepare("
                    SELECT id, room_name, capacity, price_per_night, status
                    FROM booking_rooms
                    WHERE id = ?
                    FOR UPDATE
                ");
                $lockedRoomStmt->execute([$roomId]);
                $lockedRoom = $lockedRoomStmt->fetch(PDO::FETCH_ASSOC);

                if (!$lockedRoom || $lockedRoom['status'] !== 'available') {
                    $pdo->rollBack();
                    $error = 'This room is no longer available for booking.';
                } elseif ($guests > (int) $lockedRoom['capacity']) {
                    $pdo->rollBack();
                    $error = 'Enter a whole-number guest count within the selected room capacity.';
                } else {
                    $availabilityStmt = $pdo->prepare("
                        SELECT id, check_in, check_out, status
                        FROM resort_bookings
                        WHERE room_id = ?
                          AND status IN ('pending', 'confirmed', 'checked_in')
                          AND check_in < ?
                          AND check_out > ?
                    ");
                    $availabilityStmt->execute([$roomId, $checkOut, $checkIn]);
                    $conflictingBookings = $availabilityStmt->fetchAll(PDO::FETCH_ASSOC);

                    if ($conflictingBookings) {
                        $pdo->rollBack();
                        $error = 'This room is already reserved for the selected dates. Please choose another available date or room.';
                        record_booking_conflict_attempt(
                            $pdo,
                            $roomId,
                            $lockedRoom['room_name'],
                            (int) $_SESSION['user_id'],
                            (string) ($_SESSION['name'] ?? 'Guest'),
                            $checkIn,
                            $checkOut
                        );
                    } else {
                        $totalAmount = $nights * (float) $lockedRoom['price_per_night'];
                        if ($totalAmount > 9999999999.99) {
                            $pdo->rollBack();
                            $error = 'The requested stay exceeds the supported booking limits.';
                        } else {
                            $bookingCode = 'AMR-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                            $bookingStmt = $pdo->prepare("
                                INSERT INTO resort_bookings (
                                    booking_code,
                                    user_id,
                                    room_id,
                                    check_in,
                                    check_out,
                                    guests,
                                    nights,
                                    total_amount,
                                    special_request
                                )
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            $bookingStmt->execute([
                                $bookingCode,
                                $_SESSION['user_id'],
                                $roomId,
                                $checkIn,
                                $checkOut,
                                $guests,
                                $nights,
                                $totalAmount,
                                $specialRequest,
                            ]);

                            $bookingId = (int) $pdo->lastInsertId();
                            $paymentStmt = $pdo->prepare("
                                INSERT INTO booking_payments (
                                    booking_id,
                                    amount,
                                    payment_method,
                                    payment_status
                                )
                                VALUES (?, ?, 'cash', 'unpaid')
                            ");
                            $paymentStmt->execute([$bookingId, $totalAmount]);

                            $pdo->commit();
                            header('Location: my-bookings.php?created=1');
                            exit;
                        }
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Booking Error: ' . $e->getMessage());
                $error = 'Unable to complete your reservation. Please try again.';
            }
        }
    }
}


// =====================================================
// 5. PAGE HEADER
// =====================================================

$pageTitle = 'Book a Room';

require_once __DIR__ . '/includes/header.php';

?>

<!-- =====================================================
     6. ROOM BOOKING FORM
====================================================== -->

<div class="container section-space">

    <?php if (is_array($myBookingsFlash) && isset($myBookingsFlash['type'], $myBookingsFlash['message'])): ?>

        <div class="alert alert-<?= e($myBookingsFlash['type']) ?> alert-dismissible fade show system-popup-feedback" role="alert">
            <?= e($myBookingsFlash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>

    <?php endif; ?>

    <section class="card border-0 shadow-sm mb-4" aria-labelledby="pending-reservations-heading">

        <div class="card-body p-4">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <span class="eyebrow">CLIENT BOOKING PANEL</span>
                    <h3 class="h4 mb-0" id="pending-reservations-heading">Your Pending Reservations</h3>
                </div>
                <a href="my-bookings.php" class="btn btn-sm btn-outline-dark">View all bookings</a>
            </div>

            <?php if (!empty($pendingBookings)): ?>

                <div class="row g-3">
                    <?php foreach ($pendingBookings as $booking): ?>
                        <?php $paymentStatus = $booking['payment_status'] ?? 'unpaid'; ?>

                        <div class="col-12 col-lg-6">
                            <article class="border rounded-3 p-3 h-100">

                                <div class="d-flex justify-content-between gap-3">
                                    <div>
                                        <strong><?= e($booking['booking_code']) ?></strong>
                                        <div><?= e($booking['room_name']) ?></div>
                                        <div class="small text-secondary">
                                            <?= e(format_display_date($booking['check_in'])) ?> to <?= e(format_display_date($booking['check_out'])) ?>
                                            &middot; <?= (int) $booking['guests'] ?> guests
                                        </div>
                                    </div>
                                    <strong class="text-nowrap"><?= money($booking['total_amount']) ?></strong>
                                </div>

                                <div class="mt-3">
                                    <?php require __DIR__ . '/includes/client_booking_actions.php'; ?>
                                </div>

                            </article>
                        </div>

                    <?php endforeach; ?>
                </div>

            <?php else: ?>

                <p class="text-secondary mb-0">You have no pending reservations to edit or cancel.</p>

            <?php endif; ?>

        </div>

    </section>

    <div class="row justify-content-center">

        <div class="col-lg-7">

            <div class="auth-card">

                <!-- Room Information -->

                <span class="eyebrow">
                    RESERVATION REQUEST
                </span>

                <h2 id="booking-room-name">
                    <?= e($room['room_name']) ?>
                </h2>

                <p class="text-secondary">
                    <span id="booking-room-price"><?= money($room['price_per_night']) ?></span> per night
                    · Maximum <span id="booking-room-capacity"><?= (int) $room['capacity'] ?></span> guests
                </p>


                <!-- Error Message -->

                <?php if (!empty($error)): ?>

                    <div class="alert alert-danger alert-dismissible fade show system-popup-feedback" role="alert">
                        <?= e($error) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>

                <?php endif; ?>

                <div id="room-availability-feedback" class="alert alert-info" role="status" aria-live="polite">
                    Choose check-in and check-out dates to check room availability.
                </div>
                <div class="mb-3">
                    <span class="small text-secondary me-2">Availability:</span>
                    <span id="room-availability-status" class="badge text-bg-secondary">CHECK DATES</span>
                    <ul id="room-availability-conflicts" class="small text-danger mt-2 mb-0"></ul>
                </div>

                <?php if ($conflictingBookings): ?>
                    <ul class="small text-danger">
                        <?php foreach ($conflictingBookings as $conflict): ?>
                            <li>
                                <?= e(format_display_date($conflict['check_in'])) ?> to <?= e(format_display_date($conflict['check_out'])) ?>
                                (<?= e(strtoupper(str_replace('_', ' ', $conflict['status']))) ?>)
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>


                <!-- Reservation Form -->

                <form id="room-booking-form" method="POST" class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="booking-room-id">Choose a room</label>
                        <select id="booking-room-id" class="form-select" name="room_id" required>
                            <?php foreach ($availableRooms as $availableRoom): ?>
                                <option
                                    value="<?= (int) $availableRoom['id'] ?>"
                                    data-name="<?= e($availableRoom['room_name']) ?>"
                                    data-price="<?= e((string) $availableRoom['price_per_night']) ?>"
                                    data-capacity="<?= (int) $availableRoom['capacity'] ?>"
                                    <?= (int) $availableRoom['id'] === $roomId ? 'selected' : '' ?>
                                >
                                    <?= e($availableRoom['room_name']) ?> (<?= e($availableRoom['room_type']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>


                    <!-- Check-in Date -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Check-in
                        </label>

                        <input
                            type="date"
                            class="form-control"
                            id="booking-check-in"
                            name="check_in"
                            min="<?= date('Y-m-d') ?>"
                            value="<?= e($_POST['check_in'] ?? '') ?>"
                            required
                        >

                    </div>


                    <!-- Check-out Date -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Check-out
                        </label>

                        <input
                            type="date"
                            class="form-control"
                            id="booking-check-out"
                            name="check_out"
                            min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                            value="<?= e($_POST['check_out'] ?? '') ?>"
                            required
                        >

                    </div>


                    <!-- Number of Guests -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Number of Guests
                        </label>

                        <input
                            type="number"
                            class="form-control"
                            id="booking-guests"
                            name="guests"
                            min="1"
                            max="<?= (int) $room['capacity'] ?>"
                            step="1"
                            inputmode="numeric"
                            value="<?= (int) ($_POST['guests'] ?? 2) ?>"
                            required
                        >

                    </div>


                    <!-- Special Request -->

                    <div class="col-12">

                        <label class="form-label">
                            Special Request (Optional)
                        </label>

                        <textarea
                            class="form-control"
                            name="special_request"
                            rows="3"
                            maxlength="5000"
                            placeholder="Enter any additional requests..."
                        ><?= e($_POST['special_request'] ?? '') ?></textarea>

                    </div>


                    <!-- Submit Button -->

                    <div class="col-12">

                        <button
                            id="booking-submit"
                            type="submit"
                            class="btn btn-dark w-100"
                        >
                            Submit Reservation Request
                        </button>

                    </div>

                </form>


                <!-- Booking Notice -->

                <p class="small text-secondary mt-3 mb-0">
                    Your booking will be marked as pending
                    until confirmed by the resort.
                </p>

            </div>

        </div>

    </div>

</div>


<!-- =====================================================
     7. PAGE FOOTER
====================================================== -->

<script src="js/room-availability.js"></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>