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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | <?= e(APP_NAME) ?></title>
    <?= favicon_link() ?>
    <link rel="stylesheet" href="<?= url('/assets/mdb/css/mdb.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/fontawesome/css/all.min.css') ?>">
    <style>
        body {
            min-height: 100vh; display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, #16263a 0%, #2b5a8f 55%, #3b71ca 100%);
            padding: 1.5rem;
        }
        .login-card { max-width: 430px; width: 100%; border: 0; border-radius: .9rem; box-shadow: 0 20px 60px rgba(0,0,0,.35); }
        .brand-block { text-align: center; padding: 1.6rem 1.5rem 1rem; }
        .brand-block .logo {
            width: 64px; height: 64px; margin: 0 auto 0.75rem; border-radius: 1rem;
            background: linear-gradient(135deg,#3b71ca,#6aa5ff); color: #fff;
            display: flex; align-items: center; justify-content: center; font-size: 1.7rem;
        }
        .role-tab .nav-link { font-size: .85rem; color: #475467; border-radius: .5rem; }
        .role-tab .nav-link.active { background: #eef3ff; color: #1a56db; font-weight: 600; }
        .demo-hint { font-size: .78rem; color: #98a2b3; }
        .login-footer { background: #f8fafc; border-radius: 0 0 .9rem .9rem; padding: .9rem 1.5rem; font-size: .8rem; color: #667085; text-align:center; }
    </style>
</head>
<body>
<div class="card login-card">
    <div class="brand-block">
        <?php $appLogo = get_setting('school_logo'); ?>
        <?php if ($appLogo): ?>
            <img src="<?= e(url('/uploads/photos/' . rawurlencode($appLogo))) ?>" class="d-block mx-auto mb-3 rounded-3 shadow" style="width:64px;height:64px;object-fit:cover;" alt="">
        <?php else: ?>
            <div class="logo"><i class="fas fa-book-open"></i></div>
        <?php endif; ?>
        <h4 class="mb-1 fw-bold"><?= e(APP_SHORT_NAME) ?></h4>
        <p class="text-muted small mb-0"><?= e(get_setting('school_name', 'School')) ?></p>
        <p class="text-muted mb-0" style="font-size:.78rem;">Teacher Workbook &amp; Worksheet Management</p>
    </div>

    <?php if ($error): ?>
        <div class="px-5">
            <div class="alert alert-danger py-2 small"><i class="fas fa-triangle-exclamation me-2"></i><?= e($error) ?></div>
        </div>
    <?php endif; ?>

    <!-- Role panels -->
    <ul class="nav nav-pills role-tab justify-content-center gap-1 mx-4 mb-2" id="roleTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $preselect === 'super_admin' ? 'active' : '' ?>" data-mdb-toggle="tab"
                    data-mdb-target="#pane-super_admin" type="button" role="tab">Super Admin</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $preselect === 'admin' ? 'active' : '' ?>" data-mdb-toggle="tab"
                    data-mdb-target="#pane-admin" type="button" role="tab">Admin</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $preselect === 'teacher' ? 'active' : '' ?>" data-mdb-toggle="tab"
                    data-mdb-target="#pane-teacher" type="button" role="tab">Teacher</button>
        </li>
    </ul>

    <div class="tab-content px-5 pb-3">
        <?php
        $panels = [
            'super_admin' => 'superadmin@school.edu',
            'admin'       => 'admin@school.edu',
            'teacher'     => 'teacher@school.edu',
        ];
        foreach ($panels as $roleKey => $demoEmail):
        ?>
        <div class="tab-pane fade <?= $preselect === $roleKey ? 'show active' : '' ?>" id="pane-<?= $roleKey ?>" role="tabpanel">
            <form method="post" action="<?= url('/auth/login.php') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="role" value="<?= e($roleKey) ?>">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Email address</label>
                    <input type="email" name="email" class="form-control" placeholder="you@school.edu"
                           value="<?= e($roleKey === $preselect ? $email : '') ?>" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Password</label>
                    <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <a href="<?= url('/auth/forgot-password.php') ?>" class="small text-primary">Forgot password?</a>
                </div>
                <button type="submit" class="btn btn-primary w-100" style="border-radius: 2rem;">Sign In</button>
                <div class="demo-hint text-center mt-3">
                    Demo: <strong><?= e($demoEmail) ?></strong>
                </div>
            </form>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="login-footer">
        Default passwords: Super Admin / Admin &rarr; <code>Admin@123</code> &nbsp;|&nbsp; Teacher &rarr; <code>Teacher@123</code>
    </div>
</div>

<script>
// Role-panel tabs — vanilla JS switcher (no dependency on MDB's tab plugin,
// so the panels always reveal regardless of the bundle).
(function () {
    var buttons = document.querySelectorAll('.role-tab .nav-link[data-mdb-target]');
    var panes = document.querySelectorAll('.tab-content .tab-pane');

    panes.forEach(function (p) {
        // Enforce an initial visible/hidden state from the pre-selected role
        // (and keep hidden panels collapsed until their tab is clicked).
        p.dataset.paneId = p.getAttribute('id');
    });

    function select(btn) {
        var targetId = btn.getAttribute('data-mdb-target').replace(/^#/, '');
        buttons.forEach(function (b) { b.classList.toggle('active', b === btn); });
        panes.forEach(function (p) {
            var on = p.dataset.paneId === targetId;
            p.classList.toggle('show', on);
            p.classList.toggle('active', on);
            p.style.display = on ? 'block' : 'none';
        });
    }

    buttons.forEach(function (btn) {
        btn.addEventListener('click', function () { select(btn); });
    });
})();
</script>
<script src="<?= url('/assets/mdb/js/mdb.min.js') ?>"></script>
</body>
</html>
