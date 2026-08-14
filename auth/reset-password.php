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
    <title>Reset Password | <?= e(APP_NAME) ?></title>
    <?= favicon_link() ?>
    <link rel="stylesheet" href="<?= url('/assets/mdb/css/mdb.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/fontawesome/css/all.min.css') ?>">
    <style>
        body { min-height: 100vh; display: flex; align-items: center; justify-content: center;
               background: linear-gradient(135deg, #16263a 0%, #2b5a8f 55%, #3b71ca 100%); padding: 1.5rem; }
        .card-c { max-width: 440px; width: 100%; border: 0; border-radius: .9rem; box-shadow: 0 20px 60px rgba(0,0,0,.35); }
    </style>
</head>
<body>
<div class="card card-c p-4">
    <div class="text-center mb-3">
        <span class="badge bg-primary rounded-circle p-3 mb-3" style="width:56px;height:56px;display:inline-flex;align-items:center;justify-content:center;">
            <i class="fas fa-lock"></i>
        </span>
        <h4 class="fw-bold mb-1">Reset Password</h4>
        <p class="text-muted small mb-0">Choose a new password for your account</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger py-2 small"><i class="fas fa-triangle-exclamation me-2"></i><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success small"><i class="fas fa-check-circle me-2"></i>Your password has been reset successfully.</div>
        <a href="<?= url('/auth/login.php') ?>" class="btn btn-primary w-100" style="border-radius:2rem;">Go to Login</a>
    <?php elseif (!$error): ?>
        <form method="post" action="<?= url('/auth/reset-password.php?token=' . urlencode($token)) ?>">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label small fw-semibold">New password</label>
                <input type="password" name="password" class="form-control" placeholder="Minimum 6 characters" required minlength="6">
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Confirm new password</label>
                <input type="password" name="password_confirm" class="form-control" placeholder="Re-enter new password" required minlength="6">
            </div>
            <button type="submit" class="btn btn-primary w-100" style="border-radius:2rem;">Update Password</button>
        </form>
    <?php endif; ?>
</div>
<script src="<?= url('/assets/mdb/js/mdb.min.js') ?>"></script>
</body>
</html>
