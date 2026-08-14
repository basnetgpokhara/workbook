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
    <title>Forgot Password | <?= e(APP_NAME) ?></title>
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
            <i class="fas fa-key"></i>
        </span>
        <h4 class="fw-bold mb-1">Forgot Password</h4>
        <p class="text-muted small mb-0">Enter your registered email to receive a reset link</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger py-2 small"><i class="fas fa-triangle-exclamation me-2"></i><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($done): ?>
        <div class="alert alert-success">
            <div class="small fw-semibold mb-1"><i class="fas fa-check-circle me-2"></i>Reset link generated.</div>
            <div class="small text-muted mb-1">No mail server is configured, so here is your reset link:</div>
            <a href="<?= e($message) ?>" class="small text-break"><?= e($message) ?></a>
            <div class="small text-muted mt-2">This link is valid for 1 hour.</div>
        </div>
        <a href="<?= url('/auth/login.php') ?>" class="btn btn-outline-primary w-100" style="border-radius:2rem;">Back to Login</a>
    <?php else: ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Email address</label>
                <input type="email" name="email" class="form-control" placeholder="you@school.edu" required>
            </div>
            <button type="submit" class="btn btn-primary w-100" style="border-radius:2rem;">Send Reset Link</button>
        </form>
        <div class="text-center mt-3"><a href="<?= url('/auth/login.php') ?>" class="small text-primary">Back to Login</a></div>
    <?php endif; ?>
</div>
<script src="<?= url('/assets/mdb/js/mdb.min.js') ?>"></script>
</body>
</html>
