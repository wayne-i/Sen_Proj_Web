
<?php

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/admin_feedback.php';

require_admin();

// ==========================================
// 1. PROCESS GUEST ACTIONS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $guestId = (int) ($_POST['id'] ?? 0);

    if ($action === 'edit') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if (
            $guestId > 0 &&
            $name !== '' &&
            input_text_length($name) <= 150 &&
            !input_contains_number($name) &&
            input_text_length($email) <= 190 &&
            input_text_length($phone) <= 30 &&
            input_is_digits_only($phone) &&
            filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE booking_users
                    SET full_name = ?,
                        email = ?,
                        phone = ?
                    WHERE id = ?
                      AND role = 'guest'
                ");
                $stmt->execute([$name, $email, $phone, $guestId]);
                set_admin_flash('success', 'Guest details updated.');
            } catch (PDOException $error) {
                error_log('Guest update failed: ' . $error->getMessage());
                set_admin_flash('danger', 'Guest details could not be updated. Check that the email is not already in use.');
            }
        } else {
            set_admin_flash('danger', 'Enter a guest name and a valid email address.');
        }
    } elseif ($action === 'archive' && $guestId > 0) {
        try {
            $stmt = $pdo->prepare("UPDATE booking_users SET active = 0 WHERE id = ? AND role = 'guest'");
            $stmt->execute([$guestId]);
            set_admin_flash(
                $stmt->rowCount() > 0 ? 'success' : 'warning',
                $stmt->rowCount() > 0
                    ? 'Guest account archived; its reservation history has been preserved.'
                    : 'The guest account could not be found.'
            );
        } catch (PDOException $error) {
            error_log('Guest archive failed: ' . $error->getMessage());
            set_admin_flash('danger', 'Guest account could not be archived.');
        }
    } elseif ($action === 'restore' && $guestId > 0) {
        $stmt = $pdo->prepare("
            UPDATE booking_users
            SET active = 1
            WHERE id = ?
              AND role = 'guest'
        ");
        $stmt->execute([$guestId]);
        set_admin_flash(
            $stmt->rowCount() > 0 ? 'success' : 'warning',
            $stmt->rowCount() > 0 ? 'Guest account restored.' : 'The guest account could not be found.'
        );
    } else {
        set_admin_flash('danger', 'Invalid guest action.');
    }

    header('Location: guests.php');
    exit;
}

// ==========================================
// 2. FETCH GUEST RECORDS
// ==========================================

$sql = "
    SELECT
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.active,
        u.created_at,
        COUNT(b.id) AS booking_count
    FROM booking_users u
    LEFT JOIN resort_bookings b ON b.user_id = u.id
    WHERE u.role = 'guest'
    GROUP BY
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.active,
        u.created_at
    ORDER BY u.created_at DESC
";

$stmt = $pdo->query($sql);

$guests = $stmt->fetchAll();

// ==========================================
// 3. PAGE SETTINGS
// ==========================================

$adminTitle = 'Guest Management';

require __DIR__ . '/_layout_top.php';

?>

<!-- ==========================================
     3. GUEST MANAGEMENT TABLE
========================================== -->

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <div class="content-card">

    <h5>Guest List</h5>

    <p class="text-secondary small">
        View registered guests and their reservation records.
    </p>

    <div class="table-responsive">

        <table class="table align-middle">

            <thead>

                <tr>
                    <th>Guest</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Reservations</th>
                    <th>Registered</th>
                    <th>Actions</th>
                </tr>

            </thead>

            <tbody>

                <?php if (!empty($guests)): ?>

                    <?php foreach ($guests as $guest): ?>

                        <tr>

                            <!-- Guest Name -->
                            <td>

                                <strong>
                                    <?= e($guest['full_name']) ?>
                                </strong>

                            </td>

                            <!-- Email Address -->
                            <td>
                                <?= e($guest['email']) ?>
                            </td>

                            <!-- Phone Number -->
                            <td>
                                <?= e($guest['phone']) ?>
                            </td>

                            <!-- Reservation Count -->
                            <td>

                                <span class="badge text-bg-primary">
                                    <?= (int) $guest['booking_count'] ?>
                                </span>

                            </td>

                            <!-- Registration Date -->
                            <td>
                                <?= e(format_display_datetime($guest['created_at'])) ?>
                            </td>

                            <td>
                                <details class="mb-2">
                                    <summary class="small">Edit guest</summary>
                                    <form method="POST" class="d-grid gap-1 mt-2">
                                        <input type="hidden" name="action" value="edit">
                                        <input type="hidden" name="id" value="<?= (int) $guest['id'] ?>">
                                        <input
                                            type="text"
                                            class="form-control form-control-sm"
                                            name="name"
                                            value="<?= e($guest['full_name']) ?>"
                                            placeholder="Full name"
                                            maxlength="150"
                                            data-text-only
                                            required
                                        >
                                        <input
                                            type="email"
                                            class="form-control form-control-sm"
                                            name="email"
                                            value="<?= e($guest['email']) ?>"
                                            placeholder="Email"
                                            maxlength="190"
                                            required
                                        >
                                        <input
                                            type="tel"
                                            class="form-control form-control-sm"
                                            name="phone"
                                            value="<?= e($guest['phone']) ?>"
                                            placeholder="Phone"
                                            maxlength="30"
                                            pattern="[0-9]*"
                                            inputmode="numeric"
                                            title="Enter digits only."
                                        >
                                        <button type="submit" class="btn btn-sm btn-outline-dark">Save details</button>
                                    </form>
                                </details>
                                <form method="POST" onsubmit="return confirm('<?= $guest['active'] ? 'Archive' : 'Restore' ?> this guest account?');">
                                    <input type="hidden" name="action" value="<?= $guest['active'] ? 'archive' : 'restore' ?>">
                                    <input type="hidden" name="id" value="<?= (int) $guest['id'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $guest['active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                        <?= $guest['active'] ? 'Archive' : 'Restore' ?>
                                    </button>
                                </form>
                                <?php if (!$guest['active']): ?>
                                    <span class="badge text-bg-secondary mt-1">Archived</span>
                                <?php endif; ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td
                            colspan="6"
                            class="text-center text-secondary py-4"
                        >
                            No registered guests found.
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