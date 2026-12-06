<?php if ($booking['status'] === 'pending' && $paymentStatus === 'unpaid'): ?>

    <details class="mt-2">

        <summary
            class="btn btn-sm btn-outline-primary w-100 mt-2 text-start"
            style="list-style: none"
        >
            <i class="fa-solid fa-pen-to-square me-1"></i>
            Edit reservation
        </summary>

        <form
            action="my-bookings.php"
            method="post"
            class="mt-2 p-2 border rounded text-start"
            data-room-availability-form
            data-exclude-booking-id="<?= (int) $booking['id'] ?>"
            style="min-width: 260px"
        >

            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" value="<?= (int) $booking['id'] ?>">
            <input type="hidden" name="csrf_token" value="<?= e($myBookingsCsrfToken) ?>">
            <input type="hidden" name="return_to" value="<?= e($bookingActionReturnTo) ?>">
            <?php if ($bookingActionReturnTo === 'book-room'): ?>
                <input type="hidden" name="return_room_id" value="<?= (int) $bookRoomReturnId ?>">
            <?php endif; ?>

            <label class="form-label small mb-1">Room</label>
            <select name="room_id" class="form-select form-select-sm mb-2" required>
                <option value="">Choose an available room</option>
                <?php foreach ($availableRooms as $roomOption): ?>
                    <option
                        value="<?= (int) $roomOption['id'] ?>"
                        data-capacity="<?= (int) $roomOption['capacity'] ?>"
                        <?= (int) $roomOption['id'] === (int) $booking['room_id'] ? 'selected' : '' ?>
                    >
                        <?= e($roomOption['room_name']) ?> -
                        <?= money($roomOption['price_per_night']) ?>/night
                    </option>
                <?php endforeach; ?>
            </select>

            <label class="form-label small mb-1">Check-in</label>
            <input
                type="date"
                name="check_in"
                class="form-control form-control-sm mb-2"
                data-availability-check-in
                min="<?= e(date('Y-m-d')) ?>"
                value="<?= e($booking['check_in']) ?>"
                required
            >

            <label class="form-label small mb-1">Check-out</label>
            <input
                type="date"
                name="check_out"
                class="form-control form-control-sm mb-2"
                data-availability-check-out
                min="<?= e(date('Y-m-d', strtotime($booking['check_in'] . ' +1 day'))) ?>"
                value="<?= e($booking['check_out']) ?>"
                required
            >

            <label class="form-label small mb-1">Guests</label>
            <input
                type="number"
                name="guests"
                class="form-control form-control-sm mb-2"
                min="1"
                max="255"
                step="1"
                inputmode="numeric"
                value="<?= (int) $booking['guests'] ?>"
                required
            >

            <label class="form-label small mb-1">Special request</label>
            <textarea
                name="special_request"
                class="form-control form-control-sm mb-2"
                rows="2"
                maxlength="5000"
            ><?= e($booking['special_request'] ?? '') ?></textarea>

            <div class="alert alert-info py-2 mb-2" data-availability-message role="status" aria-live="polite">
                Choose dates to check room availability.
            </div>
            <div class="small mb-2">
                Availability: <span class="badge text-bg-secondary" data-availability-status>CHECK DATES</span>
                <ul class="text-danger mt-1 mb-0" data-availability-conflicts></ul>
            </div>

            <button type="submit" class="btn btn-sm btn-dark w-100" data-availability-submit>
                Save changes
            </button>

        </form>

    </details>

<?php elseif ($booking['status'] === 'pending' && $paymentStatus === 'pending'): ?>

    <div class="small text-secondary mt-2">
        Contact the resort to edit after payment submission.
    </div>

<?php endif; ?>

<?php if ($booking['status'] === 'pending' && $paymentStatus !== 'paid'): ?>

    <form
        action="my-bookings.php"
        method="post"
        class="mt-2"
        onsubmit="return confirm('Cancel this pending reservation?')"
    >
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="id" value="<?= (int) $booking['id'] ?>">
        <input type="hidden" name="csrf_token" value="<?= e($myBookingsCsrfToken) ?>">
        <input type="hidden" name="return_to" value="<?= e($bookingActionReturnTo) ?>">
        <?php if ($bookingActionReturnTo === 'book-room'): ?>
            <input type="hidden" name="return_room_id" value="<?= (int) $bookRoomReturnId ?>">
        <?php endif; ?>
        <button type="submit" class="btn btn-sm btn-outline-danger w-100">
            <i class="fa-solid fa-xmark me-1"></i>
            Cancel reservation
        </button>
    </form>

<?php elseif ($booking['status'] === 'pending' && $paymentStatus === 'paid'): ?>

    <div class="small text-secondary mt-2">
        Contact the resort for changes to paid reservations.
    </div>

<?php elseif ($booking['status'] !== 'cancelled'): ?>

    <div class="small text-secondary mt-2">
        Only pending reservations can be changed here.
    </div>

<?php endif; ?>
