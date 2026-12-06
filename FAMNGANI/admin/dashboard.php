
<?php
require_once __DIR__ . '/../config.php';
require_staff();
// Allow admin and employee accounts
if (!logged_in() || !in_array($_SESSION['role'], ['admin', 'employee'], true)) {
    header('Location: ../login.php');
    exit;
}

$employeeName = $_SESSION['name'] ?? 'Employee';

$stats = [
    'Rooms' => $pdo->query("SELECT COUNT(*) FROM booking_rooms")->fetchColumn(),

    'Facilities' => $pdo->query("SELECT COUNT(*) FROM facilities")->fetchColumn(),

    'Bookings' => $pdo->query("SELECT COUNT(*) FROM resort_bookings WHERE status NOT IN ('cancelled')")->fetchColumn(),

    'Guests' => $pdo->query("SELECT COUNT(*) FROM booking_users WHERE role='guest'")->fetchColumn(),

    'Revenue' => $pdo->query("SELECT COALESCE(SUM(amount),0) FROM booking_payments WHERE payment_status='paid'")->fetchColumn()
];

$adminTitle = 'Dashboard';
require __DIR__ . '/_layout_top.php';
?>

<style>
/* Dashboard entrance animations */
@keyframes dashboardFadeIn {
    from { opacity: 0; transform: translateY(14px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes dashboardSlideUp {
    from { opacity: 0; transform: translateY(28px) scale(.97); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}

.dashboard-welcome {
    animation: dashboardFadeIn .7s ease both;
}

.stat-card {
    opacity: 0;
    animation: dashboardSlideUp .65s cubic-bezier(.2,.75,.25,1) forwards;
    transition: transform .25s ease, box-shadow .25s ease;
    will-change: transform;
}

.row.g-3.mb-4 .col-6.col-xl-3:nth-child(1) .stat-card { animation-delay: .10s; }
.row.g-3.mb-4 .col-6.col-xl-3:nth-child(2) .stat-card { animation-delay: .20s; }
.row.g-3.mb-4 .col-6.col-xl-3:nth-child(3) .stat-card { animation-delay: .30s; }
.row.g-3.mb-4 .col-6.col-xl-3:nth-child(4) .stat-card { animation-delay: .40s; }
.row.g-3.mb-4 .col-6.col-xl-3:nth-child(5) .stat-card { animation-delay: .50s; }

.stat-card:hover {
    transform: translateY(-7px) scale(1.02);
    box-shadow: 0 12px 28px rgba(0, 0, 0, .12);
}

.content-card {
    opacity: 0;
    animation: dashboardSlideUp .7s ease forwards;
    transition: transform .25s ease, box-shadow .25s ease;
}

.content-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 12px 26px rgba(0, 0, 0, .12);
}

.row.g-3.mb-4 .col-md-4:nth-child(1) .content-card { animation-delay: .15s; }
.row.g-3.mb-4 .col-md-4:nth-child(2) .content-card { animation-delay: .30s; }
.row.g-3.mb-4 .col-md-4:nth-child(3) .content-card { animation-delay: .45s; }

@media (prefers-reduced-motion: reduce) {
    .dashboard-welcome, .stat-card, .content-card {
        animation: none !important;
        opacity: 1 !important;
        transition: none !important;
    }
}
</style>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <div class="mb-4">
    <h4>Welcome, <?= e($employeeName) ?>!</h4>
    <p class="text-secondary">
        Welcome to Aling Mameng Resort Management System.
    </p>
    </div>

    <div class="row g-3 mb-4">

        <?php foreach($stats as $label => $value): ?>

            <div class="col-6 col-xl-3">
                <div class="stat-card">
                    <span><?= e($label) ?></span>

                    <h3>
                        <?= $label === 'Revenue'
                            ? money($value)
                            : number_format((int)$value) ?>
                    </h3>

                    <small>Current records</small>
                </div>
            </div>

        <?php endforeach; ?>

    </div>

    <?php if (is_admin()): ?>
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <a href="rooms.php" class="content-card d-block h-100 text-decoration-none">
                    <h5>Room Management</h5>
                    <p class="text-secondary mb-3">Add rooms, set nightly rates and capacity, and update room availability.</p>
                    <span class="btn btn-dark">Manage Rooms</span>
                </a>
            </div>
            <div class="col-md-4">
                <a href="facilities.php" class="content-card d-block h-100 text-decoration-none">
                    <h5>Facility Management</h5>
                    <p class="text-secondary mb-3">Add resort facilities, describe them, set opening hours, and update their status.</p>
                    <span class="btn btn-dark">Manage Facilities</span>
                </a>
            </div>
            <div class="col-md-4">
                <a href="archive.php" class="content-card d-block h-100 text-decoration-none">
                    <h5>Archive</h5>
                    <p class="text-secondary mb-3">View and restore archived rooms, facilities, guests, reservations, and payments.</p>
                    <span class="btn btn-dark">Open Archive</span>
                </a>
            </div>
        </div>
    <?php endif; ?>
</body>
</html>

<?php require __DIR__ . '/_layout_bottom.php'; ?>