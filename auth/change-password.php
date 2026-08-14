<?php
/**
 * Change password for the logged-in user.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$page_title = 'Change Password';
$active = 'profile';
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $current  = $_POST['current_password'] ?? '';
    $new      = $_POST['new_password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    $st = db()->prepare("SELECT password FROM users WHERE id = ?");
    $st->execute([$me['id']]);
    $row = $st->fetch();

    if (!password_verify($current, $row['password'])) {
        $error = 'Your current password is incorrect.';
    } elseif (strlen($new) < 6) {
        $error = 'New password must be at least 6 characters long.';
    } elseif ($new !== $confirm) {
        $error = 'New password and confirmation do not match.';
    } else {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $st = db()->prepare("UPDATE users SET password = ? WHERE id = ?");
        $st->execute([$hash, $me['id']]);
        log_activity('change_password', 'auth', $me['name'] . ' changed their password');
        $success = 'Your password has been changed successfully.';
    }
}

require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body p-4">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <?php if (!empty($me['photo'])): ?>
                        <img src="<?= e(url('/uploads/photos/' . rawurlencode($me['photo']))) ?>" class="rounded-circle" width="56" height="56" style="object-fit:cover;" alt="">
                    <?php else: ?>
                        <span class="avatar d-inline-flex align-items-center justify-content-center rounded-circle bg-primary text-white" style="width:56px;height:56px;"><i class="fas fa-user"></i></span>
                    <?php endif; ?>
                    <div>
                        <h5 class="mb-0"><?= e($me['name']) ?></h5>
                        <div class="text-muted small"><?= e($me['email']) ?></div>
                    </div>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success py-2 small"><?= e($success) ?></div>
                <?php endif; ?>

                <form method="post" class="mb-0">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Current Password</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">New Password</label>
                        <input type="password" name="new_password" class="form-control" required minlength="6">
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control" required minlength="6">
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-key me-2"></i>Update Password</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
