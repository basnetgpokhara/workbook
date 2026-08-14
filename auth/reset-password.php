<?php
/**
 * Reset password using a token from the reset link.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) {
    redirect('/dashboard.php');
}

$token = $_GET['token'] ?? '';
$error = '';
$success = false;

if ($token === '') {
    $error = 'Missing reset token. Please request a new password reset link.';
} else {
    $st = db()->prepare(
        "SELECT * FROM password_resets WHERE token = ? AND used = 0 LIMIT 1"
    );
    $st->execute([$token]);
    $reset = $st->fetch();

    if (!$reset || strtotime($reset['expires_at']) < time()) {
        $error = 'This reset link is invalid or has expired. Please request a new one.';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['password_confirm'] ?? '';
        if (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters long.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $st = db()->prepare("UPDATE users SET password = ? WHERE email = ?");
            $st->execute([$hash, $reset['email']]);
            $st = db()->prepare("UPDATE password_resets SET used = 1 WHERE id = ?");
            $st->execute([$reset['id']]);
            log_activity('reset_password', 'auth', 'Password reset for ' . $reset['email']);
            $success = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#16233b">
    <title>Reset Password | <?= e(APP_NAME) ?></title>
    <?= favicon_link() ?>
    <link rel="stylesheet" href="<?= url('/assets/mdb/css/mdb.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/fontawesome/css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/app.css') ?>">
</head>
<body class="auth-simple">
<div class="card fade-up">
    <div class="card-body">
        <div class="text-center mb-4">
            <div class="auth-icon"><i class="fas fa-lock"></i></div>
            <h1 class="auth-title">Set a new password</h1>
            <p class="auth-sub mb-0">Choose a strong password you don't use elsewhere.</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-start gap-2">
                <i class="fas fa-triangle-exclamation mt-1"></i><span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><i class="fas fa-circle-check me-2"></i>Your password has been reset successfully.</div>
            <a href="<?= url('/auth/login.php') ?>" class="btn btn-primary btn-lg w-100">Go to login</a>
        <?php elseif (!$error): ?>
            <form method="post" action="<?= url('/auth/reset-password.php?token=' . urlencode($token)) ?>" data-submit-once>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label">New password</label>
                    <div class="input-group pw-field">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" name="password" class="form-control" placeholder="Minimum 6 characters" required minlength="6" autofocus>
                        <button type="button" class="pw-toggle" tabindex="-1" aria-label="Show password"><i class="fas fa-eye"></i></button>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Confirm new password</label>
                    <div class="input-group pw-field">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" name="password_confirm" class="form-control" placeholder="Re-enter new password" required minlength="6">
                        <button type="button" class="pw-toggle" tabindex="-1" aria-label="Show password"><i class="fas fa-eye"></i></button>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-lg w-100">Update password</button>
            </form>
        <?php endif; ?>

        <p class="text-center mt-3 mb-0">
            <a href="<?= url('/auth/login.php') ?>" class="small"><i class="fas fa-arrow-left me-1"></i>Back to login</a>
        </p>
    </div>
</div>
<script>
document.querySelectorAll('.pw-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var input = btn.parentElement.querySelector('input');
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.querySelector('i').className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
    });
});
</script>
<script src="<?= url('/assets/mdb/js/mdb.min.js') ?>"></script>
</body>
</html>
