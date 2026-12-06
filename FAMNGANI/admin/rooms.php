
<?php

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/room_images.php';
require_once __DIR__ . '/../includes/admin_feedback.php';

require_admin();

// 1. PROCESS ROOM ACTIONS

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    // 2. ADD NEW ROOM

    if ($action === 'add') {

        $roomName = trim($_POST['room_name'] ?? '');
        $roomType = trim($_POST['room_type'] ?? '');
        $description = trim($_POST['description'] ?? '');

        $capacity = filter_var($_POST['capacity'] ?? null, FILTER_VALIDATE_INT);
        $priceInput = $_POST['price'] ?? '';
        $price = is_string($priceInput) && preg_match('/^\d+(?:\.\d{1,2})?$/D', $priceInput)
            ? (float) $priceInput
            : 0;
        $imagePath = $_POST['room_image_path'] ?? '';

        if (
            $roomName !== '' &&
            input_text_length($roomName) <= 120 &&
            !input_contains_number($roomName) &&
            $roomType !== '' &&
            input_text_length($roomType) <= 60 &&
            !input_contains_number($roomType) &&
            input_text_length($description) <= 500 &&
            !input_contains_number($description) &&
            $capacity !== false &&
            $capacity >= 1 &&
            $capacity <= 255 &&
            $price > 0 &&
            $price <= 9999999999.99 &&
            is_string($imagePath) &&
            !input_contains_number($imagePath) &&
            array_key_exists($imagePath, room_image_options())
        ) {
            $stmt = $pdo->prepare("
                INSERT INTO booking_rooms (
                    room_name,
                    room_type,
                    description,
                    capacity,
                    price_per_night,
                    image_path
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$roomName, $roomType, $description, $capacity, $price, $imagePath]);
            set_admin_flash('success', 'Room added with the selected picture.');
        } else {
            set_admin_flash('danger', 'Enter valid room details and select one of the four room pictures.');
        }
    }

    // ======================================
    // 3. EDIT ROOM
    // ======================================

    elseif ($action === 'edit') {

        $roomId = (int) ($_POST['id'] ?? 0);
        $roomName = trim($_POST['room_name'] ?? '');
        $roomType = trim($_POST['room_type'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $capacity = filter_var($_POST['capacity'] ?? null, FILTER_VALIDATE_INT);
        $priceInput = $_POST['price'] ?? '';
        $price = is_string($priceInput) && preg_match('/^\d+(?:\.\d{1,2})?$/D', $priceInput)
            ? (float) $priceInput
            : 0;
        $selectedImagePath = $_POST['room_image_path'] ?? '';

        $validImageSelection = is_string($selectedImagePath) &&
            !input_contains_number($selectedImagePath) &&
            ($selectedImagePath === '' || array_key_exists($selectedImagePath, room_image_options()));

        if (
            $roomId > 0 &&
            $roomName !== '' &&
            input_text_length($roomName) <= 120 &&
            !input_contains_number($roomName) &&
            $roomType !== '' &&
            input_text_length($roomType) <= 60 &&
            !input_contains_number($roomType) &&
            input_text_length($description) <= 500 &&
            !input_contains_number($description) &&
            $capacity !== false &&
            $capacity >= 1 &&
            $capacity <= 255 &&
            $price > 0 &&
            $price <= 9999999999.99 &&
            $validImageSelection
        ) {
            $roomStmt = $pdo->prepare('SELECT image_path FROM booking_rooms WHERE id = ?');
            $roomStmt->execute([$roomId]);
            $existingRoom = $roomStmt->fetch();

            if ($existingRoom) {
                $imagePath = $selectedImagePath === '' ? null : $selectedImagePath;
                $updateStmt = $pdo->prepare("
                    UPDATE booking_rooms
                    SET room_name = ?,
                        room_type = ?,
                        description = ?,
                        capacity = ?,
                        price_per_night = ?,
                        image_path = COALESCE(?, image_path)
                    WHERE id = ?
                ");
                $updateStmt->execute([
                    $roomName,
                    $roomType,
                    $description,
                    $capacity,
                    $price,
                    $imagePath,
                    $roomId,
                ]);

                if ($imagePath !== null && $existingRoom['image_path'] !== $imagePath) {
                    $imageUseStmt = $pdo->prepare('SELECT COUNT(*) FROM booking_rooms WHERE image_path = ?');
                    $imageUseStmt->execute([$existingRoom['image_path']]);
                    if ((int) $imageUseStmt->fetchColumn() === 0) {
                        delete_room_image($existingRoom['image_path']);
                    }
                }
                set_admin_flash('success', 'Room details updated.');
            } else {
                set_admin_flash('danger', 'The selected room could not be found.');
            }
        } else {
            set_admin_flash('danger', 'Enter valid room details and choose a valid picture option if changing it.');
        }
    }

    // ======================================
    // 4. ARCHIVE ROOM
    // ======================================

    elseif ($action === 'archive') {

        $roomId = (int) ($_POST['id'] ?? 0);
        $archiveStmt = $pdo->prepare("UPDATE booking_rooms SET status = 'inactive' WHERE id = ?");
        $archiveStmt->execute([$roomId]);
        set_admin_flash(
            $archiveStmt->rowCount() > 0 ? 'success' : 'warning',
            $archiveStmt->rowCount() > 0
                ? 'Room archived. Its image and booking history have been preserved.'
                : 'The room could not be found or was already archived.'
        );
    }

    // ======================================
    // 6. UPDATE ROOM STATUS
    // ======================================

    elseif ($action === 'status') {

        $roomId = (int) ($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';

        // Allowed room statuses
        $allowedStatuses = [
            'available',
            'maintenance',
            'inactive'
        ];

        if ($roomId > 0 && in_array($status, $allowedStatuses, true)) {

            $sql = "
                UPDATE booking_rooms
                SET status = ?
                WHERE id = ?
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                $status,
                $roomId
            ]);
            set_admin_flash('success', 'Room status updated.');
        } else {
            set_admin_flash('danger', 'Choose a valid room status.');
        }
    } else {
        set_admin_flash('danger', 'Invalid room action.');
    }

    // Redirect after processing
    header('Location: rooms.php');
    exit;
}

// ==========================================
// 5. FETCH ROOM RECORDS
// ==========================================

$sql = "
    SELECT *
    FROM booking_rooms
    ORDER BY id DESC
";

$stmt = $pdo->query($sql);

$rooms = $stmt->fetchAll();
$roomImageOptions = room_image_options();

// ==========================================
// 6. PAGE SETTINGS
// ==========================================

$adminTitle = 'Room Management';

require __DIR__ . '/_layout_top.php';

?>

<!-- ==========================================
     6. ADD ROOM FORM
========================================== -->

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <div class="content-card mb-4">

    <h5>Add a Room</h5>

    <p class="text-secondary small">
        Add room details and select one of the four supplied images. Selected images appear in client listings and may be illustrative rather than exact room photos.
    </p>

    <form method="POST" class="row g-2">

        <input
            type="hidden"
            name="action"
            value="add"
        >

        <!-- Room Name -->
        <div class="col-md-3">

            <input
                type="text"
                class="form-control"
                name="room_name"
                placeholder="Room name"
                maxlength="120"
                data-text-only
                required
            >

        </div>

        <!-- Room Type -->
        <div class="col-md-2">

            <input
                type="text"
                class="form-control"
                name="room_type"
                placeholder="Room type"
                maxlength="60"
                data-text-only
                required
            >

        </div>

        <!-- Capacity -->
        <div class="col-md-1">

            <input
                type="number"
                class="form-control"
                name="capacity"
                min="1"
                max="255"
                step="1"
                inputmode="numeric"
                placeholder="Guests"
                required
            >

        </div>

        <!-- Price Per Night -->
        <div class="col-md-2">

            <input
                type="number"
                class="form-control"
                name="price"
                step="0.01"
                min="0.01"
                max="9999999999.99"
                inputmode="decimal"
                placeholder="Price/night"
                required
            >

        </div>

        <!-- Description -->
        <div class="col-md-3">

            <input
                type="text"
                class="form-control"
                name="description"
                placeholder="Description"
                maxlength="500"
                data-text-only
            >

        </div>

        <div class="col-12">
            <label class="form-label small mb-1">Choose a room picture</label>
            <div class="room-image-selector">
                <?php foreach ($roomImageOptions as $imagePath => $imageLabel): ?>
                    <label class="room-image-option">
                        <input
                            class="form-check-input"
                            type="radio"
                            name="room_image_path"
                            value="<?= e($imagePath) ?>"
                            required
                        >
                        <img src="../<?= e($imagePath) ?>" alt="" loading="lazy">
                        <span><?= e($imageLabel) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Add Button -->
        <div class="col-12 d-flex justify-content-end">
            <button
                type="submit"
                class="btn btn-dark"
            >
                Add
            </button>

        </div>

    </form>

</div>

<!-- ==========================================
     7. ROOM MANAGEMENT TABLE
========================================== -->

<div class="content-card">

    <h5>Room List</h5>

    <p class="text-secondary small">
        View room information, nightly rates, and availability.
    </p>

    <div class="table-responsive">

        <table class="table align-middle">

            <thead>

                <tr>
                    <th>Room</th>
                    <th>Type</th>
                    <th>Capacity</th>
                    <th>Rate / Night</th>
                    <th>Status</th>
                    <th>Update</th>
                </tr>

            </thead>

            <tbody>

                <?php if (!empty($rooms)): ?>

                    <?php foreach ($rooms as $room): ?>

                        <tr>

                            <!-- Room Name -->
                            <td>

                                <strong>
                                    <?= e($room['room_name']) ?>
                                </strong>

                            </td>

                            <!-- Room Type -->
                            <td>
                                <?= e($room['room_type']) ?>
                            </td>

                            <!-- Room Capacity -->
                            <td>

                                <?= (int) $room['capacity'] ?>

                                <span class="text-secondary small">
                                    guests
                                </span>

                            </td>

                            <!-- Room Rate -->
                            <td>

                                <strong>
                                    <?= money($room['price_per_night']) ?>
                                </strong>

                            </td>

                            <!-- Room Status -->
                            <td>

                                <?php if ($room['status'] === 'available'): ?>

                                    <span class="badge text-bg-success">
                                        Available
                                    </span>

                                <?php elseif ($room['status'] === 'maintenance'): ?>

                                    <span class="badge text-bg-warning">
                                        Maintenance
                                    </span>

                                <?php else: ?>

                                    <span class="badge text-bg-secondary">
                                        Inactive
                                    </span>

                                <?php endif; ?>

                            </td>

                            <!-- Update Room Status -->
                            <td>

                                <details class="mb-2">
                                    <summary class="small">Edit room details</summary>
                                    <form method="POST" class="d-grid gap-1 mt-2">
                                        <input type="hidden" name="action" value="edit">
                                        <input type="hidden" name="id" value="<?= (int) $room['id'] ?>">
                                        <input
                                            type="text"
                                            class="form-control form-control-sm"
                                            name="room_name"
                                            value="<?= e($room['room_name']) ?>"
                                            placeholder="Room name"
                                            maxlength="120"
                                            data-text-only
                                            required
                                        >
                                        <input
                                            type="text"
                                            class="form-control form-control-sm"
                                            name="room_type"
                                            value="<?= e($room['room_type']) ?>"
                                            placeholder="Room type"
                                            maxlength="60"
                                            data-text-only
                                            required
                                        >
                                        <textarea
                                            class="form-control form-control-sm"
                                            name="description"
                                            rows="2"
                                            placeholder="Description"
                                            maxlength="500"
                                            data-text-only
                                        ><?= e($room['description']) ?></textarea>
                                        <input
                                            type="number"
                                            class="form-control form-control-sm"
                                            name="capacity"
                                            min="1"
                                            max="255"
                                            step="1"
                                            inputmode="numeric"
                                            value="<?= (int) $room['capacity'] ?>"
                                            required
                                        >
                                        <input
                                            type="number"
                                            class="form-control form-control-sm"
                                            name="price"
                                            min="0.01"
                                            max="9999999999.99"
                                            step="0.01"
                                            inputmode="decimal"
                                            value="<?= e((string) $room['price_per_night']) ?>"
                                            required
                                        >
                                        <?php
                                        $hasPresetImage = is_string($room['image_path']) &&
                                            array_key_exists($room['image_path'], $roomImageOptions);
                                        ?>
                                        <div class="small text-secondary mt-1">Change picture (optional)</div>
                                        <label class="form-check">
                                            <input
                                                class="form-check-input"
                                                type="radio"
                                                name="room_image_path"
                                                value=""
                                                <?= !$hasPresetImage ? 'checked' : '' ?>
                                            >
                                            <span class="form-check-label">Keep current picture</span>
                                        </label>
                                        <div class="room-image-selector room-image-selector-compact">
                                            <?php foreach ($roomImageOptions as $imagePath => $imageLabel): ?>
                                                <label class="room-image-option">
                                                    <input
                                                        class="form-check-input"
                                                        type="radio"
                                                        name="room_image_path"
                                                        value="<?= e($imagePath) ?>"
                                                        <?= $room['image_path'] === $imagePath ? 'checked' : '' ?>
                                                    >
                                                    <img src="../<?= e($imagePath) ?>" alt="" loading="lazy">
                                                    <span><?= e($imageLabel) ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <button type="submit" class="btn btn-sm btn-outline-dark">Save details</button>
                                    </form>
                                </details>

                                <form method="POST" class="mb-2" onsubmit="return confirm('Archive this room? It will be hidden from room listings and bookings.');">
                                    <input type="hidden" name="action" value="archive">
                                    <input type="hidden" name="id" value="<?= (int) $room['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Archive room</button>
                                </form>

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
                                        value="<?= (int) $room['id'] ?>"
                                    >

                                    <select
                                        class="form-select form-select-sm"
                                        name="status"
                                    >

                                        <option
                                            value="available"
                                            <?= $room['status'] === 'available' ? 'selected' : '' ?>
                                        >
                                            Available
                                        </option>

                                        <option
                                            value="maintenance"
                                            <?= $room['status'] === 'maintenance' ? 'selected' : '' ?>
                                        >
                                            Maintenance
                                        </option>

                                        <option
                                            value="inactive"
                                            <?= $room['status'] === 'inactive' ? 'selected' : '' ?>
                                        >
                                            Inactive
                                        </option>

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
                            colspan="6"
                            class="text-center text-secondary py-4"
                        >
                            No rooms found.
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