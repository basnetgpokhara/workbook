<?php
/**
 * Role-based sidebar navigation.
 * Uses $active (a key) set by the calling page. Item keys:
 * dashboard, teachers, users, classes, sections, subjects, departments,
 * academic_years, assignments, workbooks, worksheets, reports,
 * notifications, logs, settings, backup
 */
$role = $me['role_slug'] ?? '';
$canAdmin = in_array($role, ['super_admin', 'admin'], true);
$isSuper = $role === 'super_admin';
$isTeacher = $role === 'teacher';

$nav = [];

$nav['MAIN'][] = ['key' => 'dashboard', 'href' => '/dashboard.php', 'label' => 'Dashboard', 'icon' => 'fa-gauge-high', 'show' => true];
$nav['MAIN'][] = ['key' => 'profile', 'href' => '/auth/my-profile.php', 'label' => 'My Profile', 'icon' => 'fa-user', 'show' => true];

$nav['ACADEMICS'][] = ['key' => 'classes',       'href' => '/classes/index.php',        'label' => 'Classes',        'icon' => 'fa-school',            'show' => $canAdmin];
$nav['ACADEMICS'][] = ['key' => 'sections',      'href' => '/sections/index.php',       'label' => 'Sections',       'icon' => 'fa-table-columns',     'show' => $canAdmin];
$nav['ACADEMICS'][] = ['key' => 'subjects',      'href' => '/subjects/index.php',       'label' => 'Subjects',       'icon' => 'fa-book',              'show' => $canAdmin];
$nav['ACADEMICS'][] = ['key' => 'departments',   'href' => '/departments/index.php',    'label' => 'Departments',    'icon' => 'fa-building',          'show' => $canAdmin];
$nav['ACADEMICS'][] = ['key' => 'academic_years','href' => '/academic_years/index.php', 'label' => 'Academic Years', 'icon' => 'fa-calendar-days',     'show' => $canAdmin];
$nav['ACADEMICS'][] = ['key' => 'assignments',   'href' => '/assignments/index.php',    'label' => 'Assignments',    'icon' => 'fa-user-tag',          'show' => $canAdmin];
$nav['ACADEMICS'][] = ['key' => 'timetable',     'href' => '/timetable/index.php',      'label' => 'Timetable',       'icon' => 'fa-calendar-week',     'show' => true];

$nav['USERS'][] = ['key' => 'teachers', 'href' => '/teachers/index.php', 'label' => 'Teachers', 'icon' => 'fa-chalkboard-user', 'show' => $canAdmin];
$nav['USERS'][] = ['key' => 'users',    'href' => '/users/index.php',    'label' => 'Users & Roles', 'icon' => 'fa-users',          'show' => $isSuper];

$nav['CONTENT'][] = ['key' => 'workbooks',  'href' => '/workbooks/index.php',  'label' => 'Workbooks', 'icon' => 'fa-book-open', 'show' => true];
$nav['CONTENT'][] = ['key' => 'worksheets', 'href' => '/worksheets/index.php', 'label' => 'Worksheets',                'icon' => 'fa-file-lines','show' => true];

$nav['SYSTEM'][] = ['key' => 'reports',      'href' => '/reports.php',      'label' => 'Reports',         'icon' => 'fa-chart-pie',         'show' => true];
$nav['SYSTEM'][] = ['key' => 'logs',         'href' => '/logs.php',         'label' => 'Activity Logs',   'icon' => 'fa-clock-rotate-left', 'show' => $canAdmin];
$nav['SYSTEM'][] = ['key' => 'settings',     'href' => '/settings.php',     'label' => 'School Settings', 'icon' => 'fa-gear',              'show' => $isSuper];
$nav['SYSTEM'][] = ['key' => 'backup',       'href' => '/backup.php',       'label' => 'Database Backup', 'icon' => 'fa-database',          'show' => $isSuper];

$appLogo = get_setting('school_logo');
?>
<aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= url('/dashboard.php') ?>">
        <span class="brand-mark">
            <?php if ($appLogo): ?>
                <img src="<?= e(url('/uploads/photos/' . rawurlencode($appLogo))) ?>" alt="">
            <?php else: ?>
                <i class="fas fa-book-open"></i>
            <?php endif; ?>
        </span>
        <span class="brand-text">
            <span class="text-truncate"><?= e(APP_SHORT_NAME) ?></span>
            <small class="text-truncate"><?= e(get_setting('school_name', 'School')) ?></small>
        </span>
    </a>

    <div class="sidebar-user">
        <?php if (!empty($me['photo'])): ?>
            <img src="<?= e(url('/uploads/photos/' . rawurlencode($me['photo']))) ?>" class="avatar" alt="">
        <?php else: ?>
            <span class="avatar"><i class="fas fa-user"></i></span>
        <?php endif; ?>
        <div class="u-meta">
            <div class="u-name text-truncate"><?= e($me['name']) ?></div>
            <div class="u-role"><?= e($me['role_name'] ?? '') ?></div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($nav as $section => $items): ?>
            <?php
            $visible = array_filter($items, fn($i) => $i['show']);
            if (!$visible) { continue; }
            ?>
            <div class="nav-section"><?= e($section) ?></div>
            <?php foreach ($items as $item): ?>
                <?php if (!$item['show']) { continue; } ?>
                <a class="nav-link <?= $active === $item['key'] ? 'active' : '' ?>"
                   href="<?= url($item['href']) ?>" title="<?= e($item['label']) ?>">
                    <i class="fas <?= $item['icon'] ?>"></i>
                    <span class="nav-text"><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
