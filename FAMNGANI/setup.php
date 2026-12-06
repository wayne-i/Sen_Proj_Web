<?php
require_once __DIR__ . '/config.php';

if ((int) $pdo->query("SELECT COUNT(*) FROM booking_users WHERE role = 'admin'")->fetchColumn() > 0) {
    header('Location: login.php');
    exit;
}

if (!isset($_SESSION['admin_setup_token'])) {
    $_SESSION['admin_setup_token'] = bin2hex(random_bytes(32));
}

$error = '';
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['full_name'] ?? '');
    $emailInput = trim($_POST['email'] ?? '');
    $email = filter_var($emailInput, FILTER_VALIDATE_EMAIL);
    $password = $_POST['password'] ?? '';
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['admin_setup_token'], $token)) {
        $error = 'Your setup session expired. Reload the page and try again.';
    } elseif ($name === '' || input_text_length($name) > 150 || input_text_length($emailInput) > 190 || !$email || strlen($password) < 8) {
        $error = 'Enter a name, valid email, and password with at least 8 characters.';
    } else {
        $lockName = 'aling_mameng_first_admin_setup';
        $lockAcquired = (int) $pdo->query("SELECT GET_LOCK('{$lockName}', 5)")->fetchColumn() === 1;

        if (!$lockAcquired) {
            $error = 'Administrator setup is busy. Please try again.';
        } else {
            $adminId = 0;

            try {
                $adminExists = (int) $pdo->query(
                    "SELECT COUNT(*) FROM booking_users WHERE role = 'admin'"
                )->fetchColumn() > 0;

                if ($adminExists) {
                    $error = 'An administrator account has already been created.';
                } else {
                    $statement = $pdo->prepare("
                        INSERT INTO booking_users (full_name, email, password_hash, role)
                        VALUES (?, ?, ?, 'admin')
                    ");
                    $statement->execute([
                        $name,
                        $email,
                        password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    $adminId = (int) $pdo->lastInsertId();
                }
            } catch (PDOException $exception) {
                error_log('Administrator setup failed: ' . $exception->getMessage());
                $error = $exception->getCode() === '23000'
                    ? 'That email address is already registered.'
                    : 'Unable to create the administrator account. Please try again.';
            } finally {
                $pdo->query("SELECT RELEASE_LOCK('{$lockName}')");
            }

            if ($adminId > 0) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $adminId;
                $_SESSION['name'] = $name;
                $_SESSION['role'] = 'admin';
                set_app_flash('success', 'Administrator account created successfully.');
                unset($_SESSION['admin_setup_token']);
                header('Location: admin/dashboard.php');
                exit;
            }
        }
    }
}

$pageTitle = 'Administrator Setup';
require_once __DIR__ . '/includes/header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    
<section class="container auth-wrap">
    <div class="auth-card">
        <span class="eyebrow">FIRST-TIME SETUP</span>
        <h1 class="h2">Create administrator</h1>
        <p class="text-secondary">Create the first administrator account for this resort.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger alert-dismissible fade show system-popup-feedback" role="alert">
                <?= e($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <form method="post" class="vstack gap-3">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['admin_setup_token']) ?>">
            <div>
                <label for="full_name" class="form-label">Full name</label>
                <input id="full_name" class="form-control" type="text" name="full_name" maxlength="150" value="<?= e($name) ?>" required>
            </div>
            <div>
                <label for="email" class="form-label">Email address</label>
                <input id="email" class="form-control" type="email" name="email" maxlength="190" value="<?= e(is_string($email) ? $email : '') ?>" required>
            </div>
            <div>
                <label for="password" class="form-label">Password</label>
                <input id="password" class="form-control" type="password" name="password" minlength="8" autocomplete="new-password" required>
                <div class="form-text">Use at least 8 characters. A longer, unique password is safer.</div>
            </div>
            <button type="submit" class="btn btn-dark">Create administrator</button>
        </form>
    </div>
</section>
</body>
</html>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
