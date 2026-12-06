
<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__.'/../includes/admin_feedback.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? 'status';
    $status = $_POST['payment_status'] ?? '';
    $method = $_POST['payment_method'] ?? '';
    $amountInput = $_POST['amount'] ?? '';
    $amount = is_string($amountInput) && preg_match('/^\d+(?:\.\d{1,2})?$/D', $amountInput)
        ? (float) $amountInput
        : NAN;
    $reference = trim($_POST['reference_no'] ?? '');

    if ($id > 0 && in_array($action, ['archive', 'restore'], true)) {
        $archivedAt = $action === 'archive' ? date('Y-m-d H:i:s') : null;
        $stmt = $pdo->prepare('UPDATE booking_payments SET archived_at = ? WHERE id = ?');
        $stmt->execute([$archivedAt, $id]);
        set_admin_flash(
            $stmt->rowCount() > 0 ? 'success' : 'warning',
            $stmt->rowCount() > 0
                ? ($action === 'archive'
                    ? 'Payment archived; its financial record has been preserved.'
                    : 'Payment restored.')
                : 'The payment record could not be found.'
        );
    } elseif (
        $action === 'status' &&
        $id > 0 &&
        is_finite($amount) &&
        $amount > 0 &&
        $amount <= 9999999999.99 &&
        input_text_length($reference) <= 120 &&
        !input_contains_number($reference) &&
        in_array($status, ['unpaid', 'pending', 'paid'], true) &&
        in_array($method, ['cash', 'gcash', 'bank_transfer'], true)
    ) {

        $s = $pdo->prepare("
            UPDATE booking_payments
            SET amount = ?,
                reference_no = ?,
                payment_status = ?,
                payment_method = ?,
                paid_at = CASE
                    WHEN ? = 'paid' THEN COALESCE(paid_at, NOW())
                    ELSE NULL
                END
            WHERE id = ?
              AND archived_at IS NULL
        ");

        $s->execute([$amount, $reference !== '' ? $reference : null, $status, $method, $status, $id]);
        set_admin_flash('success', 'Payment details updated.');
    } elseif ($action === 'status') {
        set_admin_flash('danger', 'Enter a valid payment amount, method, status, and reference number.');
    } else {
        set_admin_flash('danger', 'Invalid payment action.');
    }

    header('Location: payments.php');
    exit;
}

$showArchived = ($_GET['archived'] ?? '') === '1';
$archiveCondition = $showArchived ? 'IS NOT NULL' : 'IS NULL';
$rows = $pdo->query("
    SELECT p.*, b.booking_code, u.full_name
    FROM booking_payments p
    JOIN resort_bookings b ON b.id = p.booking_id
    JOIN booking_users u ON u.id = b.user_id
    WHERE p.archived_at $archiveCondition
    ORDER BY p.created_at DESC
")->fetchAll();

$adminTitle = 'Payments';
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
    <div class="content-card">

    <div class="mb-3">
        <h5 class="mb-1">Guest Payments</h5>
        <p class="text-secondary small mb-0">
            Manage guest payments and confirm their payment status.
        </p>
        <a href="payments.php?archived=<?= $showArchived ? '0' : '1' ?>" class="small">
            <?= $showArchived ? 'View active payments' : 'View archived payments' ?>
        </a>
    </div>

    <div class="table-responsive">
        <table class="table align-middle">

            <thead>
                <tr>
                    <th>Booking</th>
                    <th>Guest</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Status</th>
                    <th>Admin Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($rows as $p): ?>

                <tr>

                    <td>
                        <?= e($p['booking_code']) ?>
                    </td>

                    <td>
                        <?= e($p['full_name']) ?>
                    </td>

                    <td>
                        <?= money($p['amount']) ?>
                    </td>

                    <td>
                        <?= e(str_replace('_', ' ', ucfirst($p['payment_method']))) ?>
                    </td>

                    <td>
                        <?php if ($p['payment_status'] === 'paid'): ?>

                            <span class="badge text-bg-success">Paid</span>

                        <?php elseif ($p['payment_status'] === 'pending'): ?>

                            <span class="badge text-bg-warning">Pending</span>

                        <?php else: ?>

                            <span class="badge text-bg-danger">Unpaid</span>

                        <?php endif; ?>
                    </td>

                    <td>
                        <?php if (!$showArchived): ?>
                        <form method="post" class="d-grid gap-1">

                            <input type="hidden" name="action" value="status">
                            <input
                                type="hidden"
                                name="id"
                                value="<?= (int)$p['id'] ?>"
                            >

                            <select
                                class="form-select form-select-sm"
                                name="payment_status"
                            >
                                <?php foreach (['unpaid', 'pending', 'paid'] as $v): ?>

                                    <option
                                        value="<?= $v ?>"
                                        <?= $v === $p['payment_status'] ? 'selected' : '' ?>
                                    >
                                        <?= ucfirst($v) ?>
                                    </option>

                                <?php endforeach; ?>
                            </select>

                            <input
                                type="number"
                                class="form-control form-control-sm"
                                name="amount"
                                min="0.01"
                                max="9999999999.99"
                                step="0.01"
                                inputmode="decimal"
                                value="<?= e((string) $p['amount']) ?>"
                                required
                            >

                            <input
                                type="text"
                                class="form-control form-control-sm"
                                name="reference_no"
                                maxlength="120"
                                value="<?= e($p['reference_no']) ?>"
                                placeholder="Reference number"
                                data-text-only
                            >

                            <select
                                class="form-select form-select-sm"
                                name="payment_method"
                            >
                                <?php foreach (['cash', 'gcash', 'bank_transfer'] as $v): ?>

                                    <option
                                        value="<?= $v ?>"
                                        <?= $v === $p['payment_method'] ? 'selected' : '' ?>
                                    >
                                        <?= e(str_replace('_', ' ', ucfirst($v))) ?>
                                    </option>

                                <?php endforeach; ?>
                            </select>

                            <button type="submit" class="btn btn-sm btn-dark">
                                Save Status
                            </button>

                        </form>
                        <?php endif; ?>

                        <form
                            method="post"
                            class="mt-1"
                            onsubmit="return confirm('<?= $showArchived ? 'Restore' : 'Archive' ?> this payment record?');"
                        >
                            <input type="hidden" name="action" value="<?= $showArchived ? 'restore' : 'archive' ?>">
                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                            <button type="submit" class="btn btn-sm <?= $showArchived ? 'btn-outline-success' : 'btn-outline-danger' ?>">
                                <?= $showArchived ? 'Restore' : 'Archive' ?>
                            </button>
                        </form>
                    </td>

                </tr>

                <?php endforeach; ?>

                <?php if (!$rows): ?>

                    <tr>
                        <td colspan="6" class="text-center text-secondary py-4">
                            No payments recorded yet.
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