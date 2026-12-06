<?php
require_once __DIR__ . '/../config.php';

require_admin();

// ======================================================
// 1. GET PAID REVENUE FOR THE LAST 12 CALENDAR MONTHS
// ======================================================

// Include months with no payments as zero so the regression
// always uses 12 equally spaced monthly data points.
$firstMonth = new DateTimeImmutable('first day of this month');
$firstMonth = $firstMonth->modify('-11 months');
$endMonth = (new DateTimeImmutable('first day of this month'))->modify('+1 month');

$startDate = $firstMonth->format('Y-m-d');
$endDate = $endMonth->format('Y-m-d');

$sql = "
    SELECT
        DATE_FORMAT(created_at, '%Y-%m') AS month,
        SUM(amount) AS revenue
    FROM booking_payments
    WHERE payment_status = 'paid'
      AND created_at >= :start_date
      AND created_at < :end_date
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([
    ':start_date' => $startDate,
    ':end_date' => $endDate
]);

$revenueRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Store database results by month.
$revenueByMonth = [];

foreach ($revenueRows as $row) {
    $revenueByMonth[$row['month']] = (float) $row['revenue'];
}

// Build a complete 12-month series, filling missing months with zero.
$monthlyRevenue = [];
$actualRevenues = [];
$monthLabels = [];

for ($i = 0; $i < 12; $i++) {
    $monthDate = $firstMonth->modify("+{$i} months");
    $monthKey = $monthDate->format('Y-m');
    $revenue = $revenueByMonth[$monthKey] ?? 0.0;

    $monthlyRevenue[] = [
        'month' => $monthKey,
        'revenue' => $revenue
    ];

    $actualRevenues[] = $revenue;
    $monthLabels[] = $monthDate->format('F Y');
}

// ======================================================
// 2. SIMPLE LINEAR REGRESSION
//    Formula: y = a + bx
// ======================================================

$n = count($actualRevenues);

$sumX = 0.0;
$sumY = 0.0;
$sumXY = 0.0;
$sumX2 = 0.0;

foreach ($actualRevenues as $index => $revenue) {
    $x = $index + 1; // Month number: 1 to 12
    $y = $revenue;

    $sumX += $x;
    $sumY += $y;
    $sumXY += ($x * $y);
    $sumX2 += ($x * $x);
}

$denominator = ($n * $sumX2) - ($sumX * $sumX);

if ($n > 0 && $denominator != 0) {
    $slope = (($n * $sumXY) - ($sumX * $sumY)) / $denominator;
    $intercept = ($sumY - ($slope * $sumX)) / $n;
} else {
    $slope = 0.0;
    $intercept = 0.0;
}

// Calculate fitted values for the previous 12 months.
$regressionValues = [];
$estimatedPastYearTotal = 0.0;

for ($x = 1; $x <= 12; $x++) {
    $predicted = max(0, $intercept + ($slope * $x));

    $regressionValues[] = $predicted;
    $estimatedPastYearTotal += $predicted;
}

// Predict revenue for the next 12 months (x = 13 to 24).
$forecastValues = [];
$forecastLabels = [];
$forecastTotal = 0.0;

for ($x = 13; $x <= 24; $x++) {
    $predicted = max(0, $intercept + ($slope * $x));

    $forecastValues[] = $predicted;
    $forecastTotal += $predicted;

    $futureMonth = $firstMonth->modify('+' . ($x - 1) . ' months');
    $forecastLabels[] = $futureMonth->format('F Y');
}

$actualYearTotal = array_sum($actualRevenues);
$averageMonthlyRevenue = $n > 0 ? $actualYearTotal / $n : 0;
$nextMonthPrediction = max(0, $intercept + ($slope * 13));

// Prepare chart data: 12 historical months + 12 forecast months.
$chartLabels = array_merge($monthLabels, $forecastLabels);

$actualChartData = array_merge($actualRevenues, array_fill(0, 12, null));
$trendChartData = array_merge(
    $regressionValues,
    $forecastValues
);

// Forecast line begins at the last historical month to show continuity.
$forecastChartData = array_merge(
    array_fill(0, 11, null),
    [$regressionValues[11]],
    $forecastValues
);

// ======================================================
// 3. FETCH RESERVATION COUNTS BY STATUS
// ======================================================

$sql = "
    SELECT
        status,
        COUNT(*) AS total
    FROM resort_bookings
    GROUP BY status
    ORDER BY status ASC
";

$stmt = $pdo->query($sql);
$reservationCounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ======================================================
// 4. PAGE SETTINGS
// ======================================================

$adminTitle = 'Reports';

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
    <!-- ======================================================
        5. REVENUE SUMMARY CARDS
    ====================================================== -->

    <div class="row g-3 mb-4">

        <div class="col-md-6 col-xl-3">
            <div class="content-card h-100">
                <p class="text-secondary small mb-1">Actual Revenue (Past 12 Months)</p>
                <h4 class="mb-0">
                    ₱<?= number_format($actualYearTotal, 2) ?>
                </h4>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="content-card h-100">
                <p class="text-secondary small mb-1">Average Monthly Revenue</p>
                <h4 class="mb-0">
                    ₱<?= number_format($averageMonthlyRevenue, 2) ?>
                </h4>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="content-card h-100">
                <p class="text-secondary small mb-1">Predicted Next Month Revenue</p>
                <h4 class="mb-0">
                    ₱<?= number_format($nextMonthPrediction, 2) ?>
                </h4>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="content-card h-100">
                <p class="text-secondary small mb-1">Predicted Revenue (Next 12 Months)</p>
                <h4 class="mb-0">
                    ₱<?= number_format($forecastTotal, 2) ?>
                </h4>
            </div>
        </div>

    </div>

    <!-- ======================================================
        6. REVENUE REGRESSION CHART
    ====================================================== -->

    <div class="row g-3">

        <div class="col-lg-8">
            <div class="content-card">

                <h5>Monthly Revenue Reports</h5>

                <p class="text-secondary small">
                    Actual paid revenue, regression trend, and forecast for the next
                    12 months. Months without paid transactions are counted as ₱0.
                </p>

                <canvas id="revenueChart" height="125"></canvas>

                <script type="application/json" id="revenueChartData"><?=
                    json_encode([
                        'labels' => $chartLabels,
                        'actual' => $actualChartData,
                        'trend' => $trendChartData,
                        'forecast' => $forecastChartData
                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR)
                ?></script>

            </div>
        </div>

        <!-- ==================================================
            7. REGRESSION DETAILS
        ================================================== -->

        <div class="col-lg-4">
            <div class="content-card h-100">

                <h5>Linear Regression Analysis</h5>

                <p class="text-secondary small">
                    The regression equation is used to estimate revenue based on
                    the monthly trend.
                </p>

                <div class="border-bottom py-3">
                    <span class="text-secondary small">Regression Equation</span>
                    <div class="fw-semibold">
                        y = <?= number_format($intercept, 2) ?>
                        <?= $slope >= 0 ? '+' : '-' ?>
                        <?= number_format(abs($slope), 2) ?>x
                    </div>
                </div>

                <div class="border-bottom py-3">
                    <span class="text-secondary small">Monthly Revenue Trend (Slope)</span>
                    <div class="fw-semibold">
                        <?= $slope >= 0 ? '+' : '-' ?>₱<?= number_format(abs($slope), 2) ?>
                        <span class="text-secondary small">per month</span>
                    </div>
                </div>

                <div class="border-bottom py-3">
                    <span class="text-secondary small">Estimated Revenue Based on Past-Year Trend</span>
                    <div class="fw-semibold">
                        ₱<?= number_format($estimatedPastYearTotal, 2) ?>
                    </div>
                </div>

                <div class="pt-3">
                    <span class="text-secondary small">Actual Revenue Difference from Regression Estimate</span>
                    <div class="fw-semibold">
                        ₱<?= number_format($actualYearTotal - $estimatedPastYearTotal, 2) ?>
                    </div>
                </div>

                <p class="text-secondary small mt-3 mb-0">
                    A positive slope indicates an upward revenue trend.
                    A negative slope indicates a downward trend.
                </p>

            </div>
        </div>

        <!-- ==================================================
            8. RESERVATION STATUS REPORT
        ================================================== -->

        <div class="col-12">
            <div class="content-card">

                <h5>Reservations by Status</h5>

                <p class="text-secondary small">
                    Total reservations grouped by status.
                </p>

                <?php if (!empty($reservationCounts)): ?>

                    <?php foreach ($reservationCounts as $reservation): ?>

                        <div class="d-flex justify-content-between border-bottom py-3">

                            <span>
                                <?= e(ucwords(str_replace('_', ' ', $reservation['status']))) ?>
                            </span>

                            <strong>
                                <?= (int) $reservation['total'] ?>
                            </strong>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <p class="text-secondary text-center py-4">
                        No reservation records found.
                    </p>

                <?php endif; ?>

            </div>
        </div>

    </div>
</body>
<!-- ======================================================
     9. CHART.JS
====================================================== -->

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
const chartData = JSON.parse(
    document.getElementById('revenueChartData').textContent
);

const peso = value => '₱' + Number(value).toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
});

new Chart(document.getElementById('revenueChart'), {
    type: 'line',

    data: {
        labels: chartData.labels,

        datasets: [
            {
                label: 'Actual Paid Revenue',
                data: chartData.actual,
                borderWidth: 2,
                tension: 0.25,
                spanGaps: false
            },
            {
                label: 'Linear Regression Trend',
                data: chartData.trend,
                borderWidth: 2,
                borderDash: [6, 5],
                pointRadius: 0,
                tension: 0
            },
            {
                label: 'Revenue Forecast',
                data: chartData.forecast,
                borderWidth: 2,
                borderDash: [3, 3],
                tension: 0,
                spanGaps: false
            }
        ]
    },

    options: {
        responsive: true,
        interaction: {
            mode: 'index',
            intersect: false
        },

        plugins: {
            legend: {
                display: true,
                position: 'bottom'
            },

            tooltip: {
                callbacks: {
                    label: function(context) {
                        if (context.raw === null) {
                            return null;
                        }

                        return context.dataset.label + ': ' + peso(context.raw);
                    }
                }
            }
        },

        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function(value) {
                        return '₱' + Number(value).toLocaleString('en-PH');
                    }
                }
            }
        }
    }
});
</script>
</html>



<?php require __DIR__ . '/_layout_bottom.php'; ?>
