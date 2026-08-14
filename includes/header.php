<?php
/**
 * Layout header: <head>, sidebar, topbar, content wrapper open.
 * Requires bootstrap.php to have been included, and sets $page_title / $active.
 *
 * Optional variables a page may set before including this file:
 *   $page_subtitle  — small line under the page title in the topbar
 *   $page_actions   — raw HTML rendered on the right of the page header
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
$todayBs   = function_exists('ad_to_bs') ? ad_to_bs(date('Y-m-d')) : null;
$todayLine = $todayBs
    ? (nepali_day_name((int)date('N')) . ', ' . format_date(date('Y-m-d')))
    : date('l, j F Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#16233b">
    <title><?= e($page_title) ?> | <?= e(APP_NAME) ?></title>
    <?= favicon_link() ?>
    <link rel="stylesheet" href="<?= url('/assets/mdb/css/mdb.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/fontawesome/css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/nepali-datepicker.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/app.css') ?>">
    <script>
        // Apply the saved theme / sidebar state before paint to avoid a flash.
        (function () {
            try {
                var t = localStorage.getItem('wb-theme');
                if (t === 'dark') document.documentElement.setAttribute('data-theme', 'dark');
                if (localStorage.getItem('wb-sidebar') === 'collapsed') {
                    document.documentElement.classList.add('pre-collapsed');
                }
            } catch (e) {}
        })();
    </script>
</head>
<body>
<?php require __DIR__ . '/sidebar.php'; ?>

<main class="main-content">
    <header class="topbar">
        <div class="d-flex align-items-center gap-2 min-w-0">
            <button type="button" id="sidebarToggle" class="icon-btn" aria-label="Toggle navigation">
                <i class="fas fa-bars"></i>
            </button>
            <div class="min-w-0">
                <div class="page-eyebrow d-none d-md-block"><?= e($todayLine) ?></div>
                <h1 class="page-title text-truncate"><?= e($page_title) ?></h1>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2">
            <!-- Theme -->
            <button type="button" id="themeToggle" class="icon-btn" title="Toggle dark mode" aria-label="Toggle dark mode">
                <i class="fas fa-moon" data-theme-icon></i>
            </button>

            <!-- Notifications -->
            <div class="dropdown">
                <button class="icon-btn" data-mdb-dropdown-init type="button" id="notifDropdown"
                        data-mdb-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                    <i class="fas fa-bell"></i>
                    <?php if ($notifCount > 0): ?>
                        <span class="dot-badge"><?= $notifCount > 9 ? '9+' : $notifCount ?></span>
                    <?php endif; ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end notif-panel" aria-labelledby="notifDropdown">
                    <div class="panel-head">
                        <strong>Notifications</strong>
                        <a href="<?= url('/notifications.php') ?>" class="small">View all</a>
                    </div>
                    <?php if (!$recentNotifs): ?>
                        <div class="empty-state py-4"><i class="fas fa-bell-slash"></i><p>You're all caught up</p></div>
                    <?php else: ?>
                        <?php foreach ($recentNotifs as $n): ?>
                            <a class="dropdown-item notif-item" href="<?= url('/notifications.php') ?>">
                                <div class="d-flex align-items-start gap-2">
                                    <span class="notif-dot" style="<?= (int)$n['is_read'] ? 'background:var(--border-strong);' : '' ?>"></span>
                                    <div class="min-w-0">
                                        <div class="small fw-semibold text-truncate"><?= e($n['title']) ?></div>
                                        <div class="small text-muted text-truncate" style="max-width:250px;"><?= e($n['message']) ?></div>
                                        <div class="t-time"><?= time_ago($n['created_at']) ?></div>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- User menu -->
            <div class="dropdown">
                <button class="user-chip" data-mdb-dropdown-init type="button" id="userDropdown"
                        data-mdb-toggle="dropdown" aria-expanded="false">
                    <?php if ($userPhoto): ?>
                        <img src="<?= e($userPhoto) ?>" class="avatar-sm" alt="">
                    <?php else: ?>
                        <span class="avatar-sm d-inline-flex align-items-center justify-content-center text-white" style="background:var(--brand-gradient);">
                            <i class="fas fa-user" style="font-size:.72rem;"></i>
                        </span>
                    <?php endif; ?>
                    <span class="u-line d-none d-sm-block">
                        <strong><?= e($me['name']) ?></strong>
                        <span><?= e($me['role_name'] ?? '') ?></span>
                    </span>
                    <i class="fas fa-chevron-down text-muted d-none d-sm-inline" style="font-size:.65rem;"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown" style="min-width:210px;">
                    <li><a class="dropdown-item" href="<?= url('/auth/my-profile.php') ?>"><i class="fas fa-user me-2 text-muted"></i>My Profile</a></li>
                    <li><a class="dropdown-item" href="<?= url('/auth/change-password.php') ?>"><i class="fas fa-key me-2 text-muted"></i>Change Password</a></li>
                    <li><a class="dropdown-item" href="<?= url('/notifications.php') ?>"><i class="fas fa-bell me-2 text-muted"></i>Notifications
                        <?php if ($notifCount > 0): ?><span class="badge bg-danger ms-1"><?= $notifCount ?></span><?php endif; ?>
                    </a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item text-danger" href="<?= url('/auth/logout.php') ?>"><i class="fas fa-right-from-bracket me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </header>

    <div class="content-wrap fade-up">
        <?= flash_render() ?>
        <?php if (!empty($page_subtitle) || !empty($page_actions)): ?>
            <div class="page-head">
                <div>
                    <h1><?= e($page_title) ?></h1>
                    <?php if (!empty($page_subtitle)): ?>
                        <p class="lead-sub"><?= e($page_subtitle) ?></p>
                    <?php endif; ?>
                </div>
                <?php if (!empty($page_actions)): ?>
                    <div class="d-flex flex-wrap gap-2"><?= $page_actions ?></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
