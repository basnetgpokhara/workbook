<?php
/**
 * Login page with separate panels for Super Admin, Admin and Teacher.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) {
    redirect('/dashboard.php');
}

function log_login(array $userRow, string $status): void
{
    try {
        $st = db()->prepare(
            "INSERT INTO login_logs (user_id, email, ip_address, user_agent, status)
             VALUES (?, ?, ?, ?, ?)"
        );
        $st->execute([
            $userRow['id'] ?? null,
            $userRow['email'] ?? null,
            $_SERVER['REMOTE_ADDR'] ?? null,
            substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250),
            $status,
        ]);
    } catch (Throwable $e) {
    }
}

$error = '';
$email = '';
$preselect = 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'admin';
    $preselect = in_array($role, ['super_admin', 'admin', 'teacher'], true) ? $role : 'admin';

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $st = db()->prepare(
            "SELECT u.*, r.slug AS role_slug, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.email = ? LIMIT 1"
        );
        $st->execute([$email]);
        $user = $st->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['status'] !== 'active') {
                log_login($user, 'failed');
                $error = 'Your account is ' . $user['status'] . '. Please contact the administrator.';
            } elseif ($role !== $user['role_slug']) {
                $error = 'This account belongs to a different role. Please use the correct login panel.';
            } else {
                $u = [
                    'id'         => (int)$user['id'],
                    'name'       => $user['name'],
                    'email'      => $user['email'],
                    'phone'      => $user['phone'],
                    'role_id'    => (int)$user['role_id'],
                    'role_slug'  => $user['role_slug'],
                    'role_name'  => $user['role_name'],
                    'photo'      => $user['photo'],
                    'status'     => $user['status'],
                ];
                if ($user['role_slug'] === 'teacher') {
                    $t = db()->prepare("SELECT id FROM teachers WHERE user_id = ?");
                    $t->execute([$user['id']]);
                    $u['teacher_id'] = (int)($t->fetchColumn() ?: 0);
                } else {
                    $a = db()->prepare("SELECT id FROM admins WHERE user_id = ?");
                    $a->execute([$user['id']]);
                    $u['admin_id'] = (int)($a->fetchColumn() ?: 0);
                }

                session_regenerate_id(true);
                $_SESSION['user'] = $u;
                log_login($user, 'success');
                log_activity('login', 'auth', 'User logged in to the system');
                redirect('/dashboard.php');
            }
        } else {
            log_login(['email' => $email], 'failed');
            $error = 'Invalid email or password.';
        }
    }
}
$schoolName = get_setting('school_name', 'School');
$appLogo    = get_setting('school_logo');
$panels = [
    'super_admin' => ['label' => 'Super Admin', 'icon' => 'fa-user-shield',   'demo' => 'superadmin@school.edu'],
    'admin'       => ['label' => 'Admin',       'icon' => 'fa-user-gear',     'demo' => 'admin@school.edu'],
    'teacher'     => ['label' => 'Teacher',     'icon' => 'fa-chalkboard-user','demo' => 'teacher@school.edu'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#16233b">
    <title>Login | <?= e(APP_NAME) ?></title>
    <?= favicon_link() ?>
    <link rel="stylesheet" href="<?= url('/assets/mdb/css/mdb.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/fontawesome/css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/app.css') ?>">
</head>
<body class="auth-body">

<!-- Brand / marketing panel -->
<aside class="auth-aside">
    <div class="aside-inner">
        <a href="<?= url('/index.php') ?>" class="d-inline-flex align-items-center gap-2 text-white mb-5">
            <span class="d-inline-flex align-items-center justify-content-center rounded-3"
                  style="width:40px;height:40px;background:rgba(255,255,255,.14);">
                <i class="fas fa-book-open"></i>
            </span>
            <span class="fw-bold"><?= e(APP_SHORT_NAME) ?></span>
        </a>
        <h2>Plan lessons.<br>Share worksheets.<br>Track it all.</h2>
        <p class="mt-3 mb-0" style="max-width:30rem;">
            The digital workbook for <?= e($schoolName) ?> — daily lesson plans, worksheet approvals
            and teaching records in one place.
        </p>

        <div class="auth-feature">
            <span class="f-ico"><i class="fas fa-book-open"></i></span>
            <div><strong>Digital lesson plans</strong><span>Write, submit and get approval — no paper registers.</span></div>
        </div>
        <div class="auth-feature">
            <span class="f-ico"><i class="fas fa-file-circle-check"></i></span>
            <div><strong>Worksheet library</strong><span>Publish practice sheets and track downloads.</span></div>
        </div>
        <div class="auth-feature">
            <span class="f-ico"><i class="fas fa-chart-pie"></i></span>
            <div><strong>Insightful reports</strong><span>Class, subject and teacher-wise progress at a glance.</span></div>
        </div>
    </div>
    <div class="aside-inner small" style="opacity:.7;">
        &copy; <?php $nb = ad_to_bs(date('Y-m-d')); echo $nb ? $nb['year'] : date('Y'); ?> <?= e($schoolName) ?>
    </div>
</aside>

<!-- Login form -->
<main class="auth-main">
    <div class="auth-card fade-up">
        <div class="auth-logo">
            <?php if ($appLogo): ?>
                <img src="<?= e(url('/uploads/photos/' . rawurlencode($appLogo))) ?>" alt="">
            <?php else: ?>
                <i class="fas fa-book-open"></i>
            <?php endif; ?>
        </div>
        <h1 class="auth-title">Welcome back</h1>
        <p class="auth-sub">Sign in to <?= e($schoolName) ?>'s workbook system.</p>

        <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-start gap-2 mb-3">
                <i class="fas fa-triangle-exclamation mt-1"></i><span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <!-- Role selector -->
        <div class="role-switch" role="tablist">
            <?php foreach ($panels as $roleKey => $p): ?>
                <button type="button" role="tab" data-role-tab="<?= e($roleKey) ?>"
                        class="<?= $preselect === $roleKey ? 'active' : '' ?>">
                    <i class="fas <?= e($p['icon']) ?>"></i><?= e($p['label']) ?>
                </button>
            <?php endforeach; ?>
        </div>

        <?php foreach ($panels as $roleKey => $p): ?>
            <form method="post" action="<?= url('/auth/login.php') ?>" data-role-pane="<?= e($roleKey) ?>"
                  data-submit-once <?= $preselect === $roleKey ? '' : 'hidden' ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="role" value="<?= e($roleKey) ?>">

                <div class="mb-3">
                    <label class="form-label">Email address</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                        <input type="email" name="email" class="form-control" placeholder="you@school.edu"
                               value="<?= e($roleKey === $preselect ? $email : '') ?>" autocomplete="username" required>
                    </div>
                </div>

                <div class="mb-2">
                    <label class="form-label">Password</label>
                    <div class="input-group pw-field">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" name="password" class="form-control" placeholder="••••••••"
                               autocomplete="current-password" required>
                        <button type="button" class="pw-toggle" tabindex="-1" aria-label="Show password">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="remember-<?= e($roleKey) ?>">
                        <label class="form-check-label small text-muted" for="remember-<?= e($roleKey) ?>">Remember me</label>
                    </div>
                    <a href="<?= url('/auth/forgot-password.php') ?>" class="small">Forgot password?</a>
                </div>

                <button type="submit" class="btn btn-primary btn-lg w-100">
                    Sign in as <?= e($p['label']) ?><i class="fas fa-arrow-right ms-2"></i>
                </button>

                <div class="auth-note">
                    <strong class="d-block mb-1 text-muted">Demo credentials</strong>
                    <?= e($p['demo']) ?> &nbsp;·&nbsp;
                    <code><?= $roleKey === 'teacher' ? 'Teacher@123' : 'Admin@123' ?></code>
                </div>
            </form>
        <?php endforeach; ?>

        <p class="text-center text-muted small mt-4 mb-0">
            <a href="<?= url('/index.php') ?>"><i class="fas fa-arrow-left me-1"></i>Back to the public site</a>
        </p>
    </div>
</main>

<script>
(function () {
    // Role tabs — plain JS so panels always work regardless of the MDB bundle.
    var tabs = document.querySelectorAll('[data-role-tab]');
    var panes = document.querySelectorAll('[data-role-pane]');
    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            var role = tab.getAttribute('data-role-tab');
            tabs.forEach(function (t) { t.classList.toggle('active', t === tab); });
            panes.forEach(function (p) {
                var on = p.getAttribute('data-role-pane') === role;
                p.hidden = !on;
                if (on) { var f = p.querySelector('input[name="email"]'); if (f) f.focus(); }
            });
        });
    });

    // Password visibility
    document.querySelectorAll('.pw-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = btn.parentElement.querySelector('input');
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.querySelector('i').className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
        });
    });
})();
</script>
<script src="<?= url('/assets/mdb/js/mdb.min.js') ?>"></script>
</body>
</html>
