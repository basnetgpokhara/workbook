<?php
/**
 * Forgot password. Since no mail server is configured, the generated
 * reset link is shown directly on screen.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) {
    redirect('/dashboard.php');
}

$done = false;
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    if ($email === '') {
        $error = 'Please enter your registered email address.';
    } else {
        $st = db()->prepare("SELECT id, name FROM users WHERE email = ? LIMIT 1");
        $st->execute([$email]);
        $user = $st->fetch();
        if ($user) {
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 3600);
            // Invalidate previous tokens for this email.
            $st = db()->prepare("UPDATE password_resets SET used = 1 WHERE email = ?");
            $st->execute([$email]);
            $st = db()->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
            $st->execute([$email, $token, $expires]);
            $message = url('/auth/reset-password.php?token=' . $token);
            $done = true;
        } else {
            $error = 'No account found with that email address.';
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
    <title>Forgot Password | <?= e(APP_NAME) ?></title>
    <?= favicon_link() ?>
    <link rel="stylesheet" href="<?= url('/assets/mdb/css/mdb.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/fontawesome/css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/app.css') ?>">
</head>
<body class="auth-simple">
<div class="card fade-up">
    <div class="card-body">
        <div class="text-center mb-4">
            <div class="auth-icon"><i class="fas fa-key"></i></div>
            <h1 class="auth-title">Forgot password?</h1>
            <p class="auth-sub mb-0">Enter your registered email and we'll create a reset link.</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-start gap-2">
                <i class="fas fa-triangle-exclamation mt-1"></i><span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($done): ?>
            <div class="alert alert-success">
                <div class="fw-semibold mb-1"><i class="fas fa-circle-check me-2"></i>Reset link generated</div>
                <div class="small mb-2">No mail server is configured, so use the link below:</div>
                <a href="<?= e($message) ?>" class="small text-break"><?= e($message) ?></a>
                <div class="small mt-2 text-muted">Valid for 1 hour.</div>
            </div>
            <a href="<?= url('/auth/login.php') ?>" class="btn btn-primary w-100">Back to login</a>
        <?php else: ?>
            <form method="post" data-submit-once>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label">Email address</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                        <input type="email" name="email" class="form-control" placeholder="you@school.edu" required autofocus>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-lg w-100">Send reset link</button>
            </form>
            <p class="text-center mt-3 mb-0">
                <a href="<?= url('/auth/login.php') ?>" class="small"><i class="fas fa-arrow-left me-1"></i>Back to login</a>
            </p>
        <?php endif; ?>
    </div>
</div>
<script src="<?= url('/assets/mdb/js/mdb.min.js') ?>"></script>
</body>
</html>
