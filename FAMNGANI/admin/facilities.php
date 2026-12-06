
<?php

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/admin_feedback.php';

require_admin();

// ==========================================
// 1. PROCESS FACILITY ACTIONS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    // ======================================
    // 2. ADD NEW FACILITY
    // ======================================

    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $hours = trim($_POST['hours'] ?? '');

        if (
            $name !== '' &&
            input_text_length($name) <= 120 &&
            !input_contains_number($name) &&
            input_text_length($description) <= 500 &&
            !input_contains_number($description) &&
            input_text_length($hours) <= 120 &&
            !input_contains_number($hours)
        ) {
            $stmt = $pdo->prepare("
                INSERT INTO facilities (facility_name, description, opening_hours)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$name, $description, $hours]);
            set_admin_flash('success', 'Facility added.');
        } else {
            set_admin_flash('danger', 'Enter a facility name and keep each field within its character limit.');
        }

    }

    // ======================================
    // 3. EDIT FACILITY
    // ======================================

    elseif ($action === 'edit') {

        $facilityId = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');

        $description = trim($_POST['description'] ?? '');
        $hours = trim($_POST['hours'] ?? '');

        if (
            $facilityId > 0 &&
            $name !== '' &&
            input_text_length($name) <= 120 &&
            !input_contains_number($name) &&
            input_text_length($description) <= 500 &&
            !input_contains_number($description) &&
            input_text_length($hours) <= 120 &&
            !input_contains_number($hours)
        ) {
            $stmt = $pdo->prepare("
                UPDATE facilities
                SET facility_name = ?,
                    description = ?,
                    opening_hours = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $name,
                $description,
                $hours,
                $facilityId,
            ]);
            set_admin_flash('success', 'Facility details updated.');
        } else {
            set_admin_flash('danger', 'Enter a facility name before saving.');
        }
    }

    // ======================================
    // 4. ARCHIVE FACILITY
    // ======================================

    elseif ($action === 'archive') {

        $facilityId = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE facilities SET status = 'inactive' WHERE id = ?");
        $stmt->execute([$facilityId]);
        set_admin_flash($stmt->rowCount() > 0 ? 'success' : 'warning', $stmt->rowCount() > 0 ? 'Facility archived.' : 'The facility could not be found.');
    }

    // ======================================
    // 5. UPDATE FACILITY STATUS
    // ======================================

    elseif ($action === 'status') {

        $facilityId = (int) ($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';

        // Validate facility status
        $allowedStatuses = [
            'available',
            'maintenance',
            'inactive'
        ];

        if ($facilityId > 0 && in_array($status, $allowedStatuses, true)) {

            $sql = "
                UPDATE facilities
                SET status = ?
                WHERE id = ?
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                $status,
                $facilityId
            ]);
            set_admin_flash('success', 'Facility status updated.');
        } else {
            set_admin_flash('danger', 'Choose a valid facility status.');
        }
    } else {
        set_admin_flash('danger', 'Invalid facility action.');
    }

    // Redirect after processing
    header('Location: facilities.php');
    exit;
}

// ==========================================
// 4. FETCH FACILITY RECORDS
// ==========================================

$sql = "
    SELECT *
    FROM facilities
    ORDER BY facility_name ASC
";

$stmt = $pdo->query($sql);

$facilities = $stmt->fetchAll();

// ==========================================
// 5. PAGE SETTINGS
// ==========================================

$adminTitle = 'Facilities';

require __DIR__ . '/_layout_top.php';

?>

<!-- ==========================================
     6. ADD FACILITY FORM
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

    <h5>Add Facility</h5>

    <form method="POST" class="row g-2">

        <input
            type="hidden"
            name="action"
            value="add"
        >

        <!-- Facility Name -->
        <div class="col-md-3">

            <input
                type="text"
                class="form-control"
                name="name"
                placeholder="Facility name"
                maxlength="120"
                data-text-only
                required
            >

        </div>

        <!-- Description -->
        <div class="col-md-5">

            <input
                type="text"
                class="form-control"
                name="description"
                placeholder="Description"
                maxlength="500"
                data-text-only
            >

        </div>

        <!-- Opening Hours -->
        <div class="col-md-2">

            <input
                type="text"
                class="form-control"
                name="hours"
                placeholder="Opening hours"
                maxlength="120"
                data-text-only
            >

        </div>

        <!-- Add Button -->
        <div class="col-md-2">

            <button
                type="submit"
                class="btn btn-dark w-100"
            >
                Add Facility
            </button>

        </div>

    </form>

</div>

<!-- ==========================================
     7. FACILITY TABLE
========================================== -->

<div class="content-card">

    <h5>Facility List</h5>

    <div class="table-responsive">

        <table class="table align-middle">

            <thead>

                <tr>
                    <th>Facility</th>
                    <th>Description</th>
                    <th>Opening Hours</th>
                    <th>Status</th>
                    <th>Update</th>
                </tr>

            </thead>

            <tbody>

                <?php if (!empty($facilities)): ?>

                    <?php foreach ($facilities as $facility): ?>

                        <tr>

                            <!-- Facility Name -->
                            <td>
                                <?= e($facility['facility_name']) ?>
                            </td>

                            <!-- Description -->
                            <td>
                                <?= e($facility['description']) ?>
                            </td>

                            <!-- Opening Hours -->
                            <td>
                                <?= e($facility['opening_hours']) ?>
                            </td>

                            <!-- Facility Status -->
                            <td>

                                <?php if ($facility['status'] === 'available'): ?>

                                    <span class="badge text-bg-success">
                                        Available
                                    </span>

                                <?php elseif ($facility['status'] === 'maintenance'): ?>

                                    <span class="badge text-bg-warning">
                                        Maintenance
                                    </span>

                                <?php else: ?>

                                    <span class="badge text-bg-secondary">
                                        Inactive
                                    </span>

                                <?php endif; ?>

                            </td>

                            <!-- Update Status -->
                            <td>

                                <details class="mb-2">
                                    <summary class="small">Edit facility</summary>
                                    <form method="POST" class="d-grid gap-1 mt-2">
                                        <input type="hidden" name="action" value="edit">
                                        <input type="hidden" name="id" value="<?= (int) $facility['id'] ?>">
                                        <input
                                            type="text"
                                            class="form-control form-control-sm"
                                            name="name"
                                            value="<?= e($facility['facility_name']) ?>"
                                            maxlength="120"
                                            placeholder="Facility name"
                                            data-text-only
                                            required
                                        >
                                        <input
                                            type="text"
                                            class="form-control form-control-sm"
                                            name="description"
                                            value="<?= e($facility['description']) ?>"
                                            maxlength="500"
                                            placeholder="Description"
                                            data-text-only
                                        >
                                        <input
                                            type="text"
                                            class="form-control form-control-sm"
                                            name="hours"
                                            value="<?= e($facility['opening_hours']) ?>"
                                            maxlength="120"
                                            placeholder="Opening hours"
                                            data-text-only
                                        >
                                        <button type="submit" class="btn btn-sm btn-outline-dark">Save details</button>
                                    </form>
                                </details>

                                <?php if ($facility['status'] !== 'inactive'): ?>
                                    <form method="POST" class="mb-2" onsubmit="return confirm('Archive this facility?');">
                                        <input type="hidden" name="action" value="archive">
                                        <input type="hidden" name="id" value="<?= (int) $facility['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Archive</button>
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
                                        value="<?= (int) $facility['id'] ?>"
                                    >

                                    <select
                                        class="form-select form-select-sm"
                                        name="status"
                                    >

                                        <option
                                            value="available"
                                            <?= $facility['status'] === 'available' ? 'selected' : '' ?>
                                        >
                                            Available
                                        </option>

                                        <option
                                            value="maintenance"
                                            <?= $facility['status'] === 'maintenance' ? 'selected' : '' ?>
                                        >
                                            Maintenance
                                        </option>

                                        <option
                                            value="inactive"
                                            <?= $facility['status'] === 'inactive' ? 'selected' : '' ?>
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
                            colspan="5"
                            class="text-center text-secondary py-4"
                        >
                            No facilities found.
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