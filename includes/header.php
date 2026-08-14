<?php
/**
 * Layout header: <head>, sidebar, topbar, content wrapper open.
 * Requires bootstrap.php to have been included, and sets $page_title / $active.
 */
if (!isset($page_title)) { $page_title = 'Dashboard'; }
if (!isset($active))     { $active = 'dashboard'; }
$me = current_user();

// Notification count + recent items for the topbar bell.
$notifCount = 0;
$recentNotifs = [];
if (is_logged_in()) {
    $uid = (int)$me['id'];
    $st = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $st->execute([$uid]);
    $notifCount = (int)$st->fetchColumn();

    $st = db()->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 6");
    $st->execute([$uid]);
    $recentNotifs = $st->fetchAll();
}

$userPhoto = !empty($me['photo']) ? url('/uploads/photos/' . rawurlencode($me['photo'])) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($page_title) ?> | <?= e(APP_NAME) ?></title>
    <?= favicon_link() ?>
    <link rel="stylesheet" href="<?= url('/assets/mdb/css/mdb.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/fontawesome/css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/nepali-datepicker.css') ?>">
    <style>
        :root { --sidebar-w: 255px; }
        body { background: #f2f4f8; font-family: "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
        .sidebar {
            position: fixed; top: 0; left: 0; bottom: 0; width: var(--sidebar-w);
            background: #16263a; color: #cbd5e1; overflow-y: auto; z-index: 1050;
        }
        .sidebar .brand {
            padding: 1.05rem 1.25rem; font-size: 1.12rem; font-weight: 700; color: #fff;
            border-bottom: 1px solid rgba(255,255,255,.08);
        }
        .sidebar .brand i { color: #4f8cff; margin-right: .55rem; }
        .sidebar-user { border-bottom: 1px solid rgba(255,255,255,.08); padding: 1.1rem 1rem; }
        .sidebar-user .avatar {
            width: 46px; height: 46px; border-radius: 50%; background: #2a3d58;
            display: inline-flex; align-items: center; justify-content: center; color: #9fb6d4; font-size: 1.2rem;
        }
        .sidebar-user .u-name { color: #fff; font-weight: 600; font-size: .92rem; }
        .sidebar-user .u-role { color: #7f95b1; font-size: .78rem; text-transform: uppercase; letter-spacing: .05em; }
        .nav-section {
            padding: .9rem 1.25rem .25rem; font-size: .68rem; text-transform: uppercase;
            letter-spacing: .1em; color: #6d829e;
        }
        .sidebar .nav-link {
            color: #b9c6d6; padding: .52rem 1.25rem; font-size: .9rem;
            display: flex; align-items: center; gap: .7rem; border-left: 3px solid transparent;
        }
        .sidebar .nav-link i { width: 1.2rem; text-align: center; color: #7f95b1; font-size: .95rem; }
        .sidebar .nav-link:hover { color: #fff; background: rgba(255,255,255,.05); }
        .sidebar .nav-link.active {
            color: #fff; background: rgba(59,113,202,.18); border-left-color: #4f8cff;
        }
        .sidebar .nav-link.active i { color: #4f8cff; }
        .main-content { margin-left: var(--sidebar-w); min-height: 100vh; display: flex; flex-direction: column; }
        .topbar {
            background: #fff; padding: .75rem 1.5rem; box-shadow: 0 1px 3px rgba(16,24,40,.08);
            display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 1020;
        }
        .topbar .page-title { font-size: 1.15rem; font-weight: 600; margin: 0; }
        .content-wrap { padding: 1.5rem; flex: 1; }
        .stat-card { border: 0; border-radius: .6rem; box-shadow: 0 1px 3px rgba(16,24,40,.08); }
        .stat-card .stat-icon {
            width: 48px; height: 48px; border-radius: .6rem; display: flex; align-items: center; justify-content: center; font-size: 1.25rem;
        }
        .card { border: 0; border-radius: .6rem; box-shadow: 0 1px 3px rgba(16,24,40,.08); }
        .table th { font-weight: 600; color: #475467; font-size: .82rem; text-transform: uppercase; letter-spacing: .04em; white-space: nowrap; }
        .table td { vertical-align: middle; }
        .sidebar-backdrop { display: none; }
        .avatar-sm { width: 34px; height: 34px; border-radius: 50%; object-fit: cover; }
        .badge { font-weight: 500; }
        @media (max-width: 991.98px) {
            .sidebar { transform: translateX(-100%); transition: transform .25s ease; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .sidebar-backdrop {
                display: block; position: fixed; inset: 0; background: rgba(15,23,42,.5);
                z-index: 1040; opacity: 0; pointer-events: none; transition: opacity .25s ease;
            }
            .sidebar-backdrop.show { opacity: 1; pointer-events: auto; }
        }
        .dropdown-menu { box-shadow: 0 10px 30px rgba(16,24,40,.15); border: 0; border-radius: .55rem; }
        .notif-item { border-bottom: 1px solid #eef1f5; }
        .notif-item:last-child { border-bottom: 0; }
        .fc-nowrap { white-space: nowrap; }
        .print-hide { }
        @media print {
            .sidebar, .topbar, .no-print { display: none !important; }
            .main-content { margin-left: 0 !important; }
            .content-wrap { padding: 0 !important; }
            body { background: #fff; }
        }
    </style>
</head>
<body>
<?php require __DIR__ . '/sidebar.php'; ?>

<main class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-2">
            <button type="button" id="sidebarToggle" class="btn btn-light btn-floating d-lg-none p-2" style="border:1px solid #e3e8ef;">
                <i class="fas fa-bars"></i>
            </button>
            <?php $appLogo = get_setting('school_logo'); ?>
            <?php if ($appLogo): ?>
                <img src="<?= e(url('/uploads/photos/' . rawurlencode($appLogo))) ?>" alt="" style="height:34px; width:auto;">
            <?php endif; ?>
            <h5 class="page-title"><?= e($page_title) ?></h5>
        </div>
        <div class="d-flex align-items-center gap-2">
            <!-- Notifications -->
            <div class="dropdown">
                <button class="btn btn-light btn-floating position-relative p-2" data-mdb-ripple-init data-mdb-dropdown-init
                        type="button" id="notifDropdown" data-mdb-toggle="dropdown" aria-expanded="false" style="border:1px solid #e3e8ef;">
                    <i class="fas fa-bell"></i>
                    <?php if ($notifCount > 0): ?>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size:.6rem;"><?= $notifCount ?></span>
                    <?php endif; ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end" style="width: 330px; max-height: 420px; overflow-y: auto;" aria-labelledby="notifDropdown">
                    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                        <strong class="small">Notifications</strong>
                        <a href="<?= url('/notifications.php') ?>" class="small text-primary">View all</a>
                    </div>
                    <?php if (!$recentNotifs): ?>
                        <div class="p-4 text-center text-muted small">No notifications</div>
                    <?php else: ?>
                        <?php foreach ($recentNotifs as $n): ?>
                            <a class="dropdown-item notif-item px-3 py-2" href="<?= url('/notifications.php') ?>">
                                <div class="d-flex align-items-start gap-2">
                                    <i class="fas fa-circle-dot text-primary mt-1" style="font-size:.6rem;"></i>
                                    <div>
                                        <div class="small fw-semibold"><?= e($n['title']) ?></div>
                                        <div class="small text-muted text-truncate" style="max-width:250px;"><?= e($n['message']) ?></div>
                                        <div class="small text-muted" style="font-size:.72rem;"><?= time_ago($n['created_at']) ?></div>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- User menu -->
            <div class="dropdown">
                <button class="btn btn-light dropdown-toggle d-flex align-items-center gap-2 p-1 pe-2" data-mdb-dropdown-init
                        type="button" id="userDropdown" data-mdb-toggle="dropdown" aria-expanded="false" style="border:1px solid #e3e8ef; border-radius: 2rem;">
                    <?php if ($userPhoto): ?>
                        <img src="<?= e($userPhoto) ?>" class="avatar-sm" alt="">
                    <?php else: ?>
                        <span class="avatar-sm d-inline-flex align-items-center justify-content-center bg-primary text-white">
                            <i class="fas fa-user" style="font-size:.8rem;"></i>
                        </span>
                    <?php endif; ?>
                    <span class="d-none d-sm-inline small fw-semibold"><?= e($me['name']) ?></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                    <li><a class="dropdown-item small" href="<?= url('/auth/my-profile.php') ?>"><i class="fas fa-user me-2 text-muted"></i>My Profile</a></li>
                    <li><a class="dropdown-item small" href="<?= url('/auth/change-password.php') ?>"><i class="fas fa-key me-2 text-muted"></i>Change Password</a></li>
                    <li><a class="dropdown-item small" href="<?= url('/notifications.php') ?>"><i class="fas fa-bell me-2 text-muted"></i>Notifications</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item small text-danger" href="<?= url('/auth/logout.php') ?>"><i class="fas fa-right-from-bracket me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </div>

    <div class="content-wrap">
        <?= flash_render() ?>
