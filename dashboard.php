<?php
/**
 * Role-aware dashboard.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$me   = current_user();
$role = $me['role_slug'];
$isTeacher = $role === 'teacher';
$today = date('Y-m-d');

$teacherId = $isTeacher ? (current_teacher()['id'] ?? 0) : 0;

// Common counters
$count = function (string $sql, array $p = []) {
    $st = db()->prepare($sql);
    $st->execute($p);
    return (int)$st->fetchColumn();
};

$page_title = 'Dashboard';
$active = 'dashboard';

$stats = [];
$recentWorkbooks = [];
$recentWorksheets = [];
$recentActivities = [];
$pendingWorkbooks = [];
$pendingWorksheets = [];
$assignments = [];

if ($isTeacher) {
    $base = " WHERE teacher_id = ? ";
    $stats = [
        'Today\'s Lessons'      => $count("SELECT COUNT(*) FROM workbooks WHERE teacher_id = ? AND lesson_date = ?", [$teacherId, $today]),
        'My Workbooks'          => $count("SELECT COUNT(*) FROM workbooks WHERE teacher_id = ?", [$teacherId]),
        'Pending Review'        => $count("SELECT COUNT(*) FROM workbooks WHERE teacher_id = ? AND status = 'submitted'", [$teacherId]),
        'Approved Lessons'      => $count("SELECT COUNT(*) FROM workbooks WHERE teacher_id = ? AND status = 'approved'", [$teacherId]),
        'My Worksheets'         => $count("SELECT COUNT(*) FROM worksheets WHERE teacher_id = ?", [$teacherId]),
        'Published Worksheets'  => $count("SELECT COUNT(*) FROM worksheets WHERE teacher_id = ? AND status = 'published'", [$teacherId]),
    ];

    $st = db()->prepare(
        "SELECT w.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name, ay.name AS academic_year
         FROM workbooks w
         JOIN classes c ON c.id = w.class_id
         JOIN sections s ON s.id = w.section_id
         JOIN subjects sub ON sub.id = w.subject_id
         JOIN academic_years ay ON ay.id = w.academic_year_id
         WHERE w.teacher_id = ? ORDER BY w.lesson_date DESC LIMIT 5"
    );
    $st->execute([$teacherId]);
    $recentWorkbooks = $st->fetchAll();

    $st = db()->prepare(
        "SELECT ws.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name
         FROM worksheets ws
         JOIN classes c ON c.id = ws.class_id
         JOIN sections s ON s.id = ws.section_id
         JOIN subjects sub ON sub.id = ws.subject_id
         WHERE ws.teacher_id = ? ORDER BY ws.id DESC LIMIT 5"
    );
    $st->execute([$teacherId]);
    $recentWorksheets = $st->fetchAll();

    $st = db()->prepare(
        "SELECT ta.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name, ay.name AS academic_year
         FROM teacher_assignments ta
         JOIN classes c ON c.id = ta.class_id
         JOIN sections s ON s.id = ta.section_id
         JOIN subjects sub ON sub.id = ta.subject_id
         JOIN academic_years ay ON ay.id = ta.academic_year_id
         WHERE ta.teacher_id = ? AND ta.status = 'active' AND ay.is_active = 1
         ORDER BY c.order_no"
    );
    $st->execute([$teacherId]);
    $assignments = $st->fetchAll();
} else {
    $stats = [
        'Teachers'              => $count("SELECT COUNT(*) FROM teachers"),
        'Classes'               => $count("SELECT COUNT(*) FROM classes WHERE status = 'active'"),
        'Subjects'              => $count("SELECT COUNT(*) FROM subjects WHERE status = 'active'"),
        'Assignments'           => $count("SELECT COUNT(*) FROM teacher_assignments WHERE status = 'active'"),
        'Today\'s Lessons'      => $count("SELECT COUNT(*) FROM workbooks WHERE lesson_date = ?", [$today]),
        'Pending Workbooks'     => $count("SELECT COUNT(*) FROM workbooks WHERE status = 'submitted'"),
        'Worksheets (Published)'=> $count("SELECT COUNT(*) FROM worksheets WHERE status = 'published'"),
        'Pending Worksheets'    => $count("SELECT COUNT(*) FROM worksheets WHERE status = 'submitted'"),
    ];

    // Workbooks awaiting approval
    $st = db()->prepare(
        "SELECT w.*, u.name AS teacher_name, c.name AS class_name, s.name AS section_name, sub.name AS subject_name
         FROM workbooks w
         JOIN teachers t ON t.id = w.teacher_id
         JOIN users u ON u.id = t.user_id
         JOIN classes c ON c.id = w.class_id
         JOIN sections s ON s.id = w.section_id
         JOIN subjects sub ON sub.id = w.subject_id
         WHERE w.status = 'submitted' ORDER BY w.lesson_date DESC LIMIT 6"
    );
    $st->execute();
    $pendingWorkbooks = $st->fetchAll();

    // Worksheets awaiting approval
    $st = db()->prepare(
        "SELECT ws.*, u.name AS teacher_name, c.name AS class_name, s.name AS section_name, sub.name AS subject_name
         FROM worksheets ws
         JOIN teachers t ON t.id = ws.teacher_id
         JOIN users u ON u.id = t.user_id
         JOIN classes c ON c.id = ws.class_id
         JOIN sections s ON s.id = ws.section_id
         JOIN subjects sub ON sub.id = ws.subject_id
         WHERE ws.status = 'submitted' ORDER BY ws.id DESC LIMIT 6"
    );
    $st->execute();
    $pendingWorksheets = $st->fetchAll();
}

// Today's fixed timetable slots for teachers (Mon-Fri)
$todaySchedule = [];
if ($isTeacher) {
    $todayIdx = (int)date('N'); // 1=Mon..5=Fri
    if ($todayIdx >= 1 && $todayIdx <= 5) {
        $awSt = db()->query("SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1");
        $activeYearId = (int)$awSt->fetchColumn();
        $schSt = db()->prepare(
            "SELECT tt.period_no, c.name AS class_name, s.name AS section_name, sub.name AS subject_name
             FROM teacher_timetable tt
             JOIN classes c ON c.id = tt.class_id
             JOIN sections s ON s.id = tt.section_id
             JOIN subjects sub ON sub.id = tt.subject_id
             WHERE tt.teacher_id = ? AND tt.day = ? AND tt.academic_year_id = ? AND tt.status = 'active'
             ORDER BY tt.period_no"
        );
        $schSt->execute([$teacherId, $todayIdx, $activeYearId]);
        $todaySchedule = $schSt->fetchAll();
    }
}

// Recent activity feed (teachers see their own, admins see everything)
$recentActivities = [];
$st = db()->prepare(
    "SELECT al.*, u.name AS user_name
     FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id
     WHERE (? = 1 OR al.user_id = ?)
     ORDER BY al.id DESC LIMIT 8"
);
$st->execute([$isTeacher ? 0 : 1, $me['id']]);
$recentActivities = $st->fetchAll();

// Stat presentation map: icon, tint class and a drill-down link.
$statMeta = [
    'Teachers'               => ['fa-chalkboard-user',    'soft-primary', '/teachers/index.php'],
    'Classes'                => ['fa-school',             'soft-info',    '/classes/index.php'],
    'Subjects'               => ['fa-book',               'soft-violet',  '/subjects/index.php'],
    'Assignments'            => ['fa-user-tag',           'soft-warning', '/assignments/index.php'],
    "Today's Lessons"        => ['fa-book-open',          'soft-primary', '/workbooks/index.php'],
    'Pending Workbooks'      => ['fa-hourglass-half',     'soft-warning', '/workbooks/index.php?status=submitted'],
    'Worksheets (Published)' => ['fa-file-circle-check',  'soft-success', '/worksheets/index.php?status=published'],
    'Pending Worksheets'     => ['fa-hourglass-half',     'soft-warning', '/worksheets/index.php?status=submitted'],
    'My Workbooks'           => ['fa-book-open',          'soft-primary', '/workbooks/index.php'],
    'My Worksheets'          => ['fa-file-lines',         'soft-violet',  '/worksheets/index.php'],
    'Published Worksheets'   => ['fa-file-circle-check',  'soft-success', '/worksheets/index.php?status=published'],
    'Approved Lessons'       => ['fa-circle-check',       'soft-success', '/workbooks/index.php?status=approved'],
    'Pending Review'         => ['fa-hourglass-half',     'soft-warning', '/workbooks/index.php?status=submitted'],
];

$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim((string)$me['name']))[0];

require __DIR__ . '/includes/header.php';
?>

<!-- Hero / welcome ------------------------------------------------------- -->
<div class="card mb-3 overflow-hidden" style="background:var(--brand-gradient); border:0;">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3 text-white" style="padding:1.35rem 1.4rem;">
        <div>
            <div class="text-uppercase fw-semibold" style="font-size:.7rem; letter-spacing:.12em; opacity:.8;">
                <?= e(nepali_day_name((int)date('N')) . ' · ' . format_date(date('Y-m-d'))) ?>
            </div>
            <h2 class="h4 fw-bold mb-1 mt-1 text-white"><?= e($greeting) ?>, <?= e($firstName) ?> 👋</h2>
            <p class="mb-0" style="opacity:.85; font-size:.875rem;">
                <?php if ($isTeacher): ?>
                    Here's your teaching snapshot — lessons, worksheets and today's periods.
                <?php else: ?>
                    Here's what's happening across the school today.
                <?php endif; ?>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($isTeacher): ?>
                <a href="<?= url('/workbooks/form.php') ?>" class="btn btn-light"><i class="fas fa-plus me-2"></i>New Lesson Plan</a>
                <a href="<?= url('/worksheets/form.php') ?>" class="btn btn-outline-light"><i class="fas fa-file-arrow-up me-2"></i>New Worksheet</a>
            <?php else: ?>
                <a href="<?= url('/workbooks/index.php?status=submitted') ?>" class="btn btn-light"><i class="fas fa-clipboard-check me-2"></i>Review Queue</a>
                <a href="<?= url('/reports.php') ?>" class="btn btn-outline-light"><i class="fas fa-chart-pie me-2"></i>Reports</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Stat cards ----------------------------------------------------------- -->
<div class="row g-3 mb-4">
    <?php foreach ($stats as $label => $value): ?>
        <?php [$icon, $tint, $href] = $statMeta[$label] ?? ['fa-gauge-high', 'soft-primary', '/dashboard.php']; ?>
        <div class="col-6 col-md-4 col-xl-3">
            <a href="<?= url($href) ?>" class="text-reset">
                <div class="card stat-card h-100">
                    <div class="card-body">
                        <span class="stat-icon <?= $tint ?>"><i class="fas <?= $icon ?>"></i></span>
                        <div>
                            <div class="stat-value"><?= (int)$value ?></div>
                            <div class="stat-label"><?= e($label) ?></div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($isTeacher): ?>
    <div class="row g-3 mb-4">
        <!-- Today's periods -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <span><span class="head-ico soft-primary"><i class="fas fa-calendar-week"></i></span>
                        Today's Schedule <span class="text-muted fw-normal">(<?= e(nepali_day_name((int)date('N'))) ?>)</span></span>
                    <a href="<?= url('/timetable/index.php') ?>" class="small">Full timetable</a>
                </div>
                <div class="card-body">
                    <?php if (!$todaySchedule): ?>
                        <div class="empty-state"><i class="fas fa-mug-hot"></i><p>No periods scheduled for today.</p></div>
                    <?php else: ?>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($todaySchedule as $slot): ?>
                                <span class="chip">
                                    <i class="fas fa-clock"></i>
                                    <span><strong>P<?= (int)$slot['period_no'] ?></strong>
                                        · <?= e($slot['class_name'] . ' ' . $slot['section_name']) ?>
                                        · <?= e($slot['subject_name']) ?></span>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <!-- Assignments -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <span><span class="head-ico soft-warning"><i class="fas fa-user-tag"></i></span>My Classes &amp; Subjects</span>
                    <span class="badge bg-secondary"><?= count($assignments) ?></span>
                </div>
                <div class="card-body p-0">
                    <?php if (!$assignments): ?>
                        <div class="empty-state"><i class="fas fa-inbox"></i><p>No assignments for the active academic year yet.</p></div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead><tr><th>Class</th><th>Section</th><th>Subject</th><th>Year</th></tr></thead>
                                <tbody>
                                    <?php foreach ($assignments as $a): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e($a['class_name']) ?></td>
                                            <td><?= e($a['section_name']) ?></td>
                                            <td><?= e($a['subject_name']) ?></td>
                                            <td class="text-muted"><?= e($a['academic_year']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <!-- Admin: pending approvals ----------------------------------------- -->
    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <span><span class="head-ico soft-primary"><i class="fas fa-book-open"></i></span>Workbooks Awaiting Approval</span>
                    <a href="<?= url('/workbooks/index.php?status=submitted') ?>" class="small">View all</a>
                </div>
                <div class="card-body p-0">
                    <?php if (!$pendingWorkbooks): ?>
                        <div class="empty-state"><i class="fas fa-circle-check"></i><p>Nothing waiting for approval. Great job!</p></div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead><tr><th>Teacher</th><th>Class</th><th>Lesson</th><th>Date</th><th></th></tr></thead>
                                <tbody>
                                    <?php foreach ($pendingWorkbooks as $w): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e($w['teacher_name']) ?></td>
                                            <td><?= e($w['class_name'] . '-' . $w['section_name']) ?></td>
                                            <td><?= e(mb_strimwidth($w['lesson_title'], 0, 32, '…')) ?></td>
                                            <td class="fc-nowrap text-muted"><?= format_date($w['lesson_date']) ?></td>
                                            <td class="text-end"><a href="<?= url('/workbooks/view.php?id=' . $w['id']) ?>" class="btn btn-sm btn-outline-primary">Review</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <span><span class="head-ico soft-success"><i class="fas fa-file-lines"></i></span>Worksheets Awaiting Approval</span>
                    <a href="<?= url('/worksheets/index.php?status=submitted') ?>" class="small">View all</a>
                </div>
                <div class="card-body p-0">
                    <?php if (!$pendingWorksheets): ?>
                        <div class="empty-state"><i class="fas fa-circle-check"></i><p>Nothing waiting for approval. Great job!</p></div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead><tr><th>Teacher</th><th>Class</th><th>Title</th><th></th></tr></thead>
                                <tbody>
                                    <?php foreach ($pendingWorksheets as $ws): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e($ws['teacher_name']) ?></td>
                                            <td><?= e($ws['class_name'] . '-' . $ws['section_name']) ?></td>
                                            <td><?= e(mb_strimwidth($ws['worksheet_title'], 0, 32, '…')) ?></td>
                                            <td class="text-end"><a href="<?= url('/worksheets/view.php?id=' . $ws['id']) ?>" class="btn btn-sm btn-outline-success">Review</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <!-- Recent workbooks -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <span><span class="head-ico soft-primary"><i class="fas fa-book-open"></i></span>Recent Workbooks</span>
                <a href="<?= url('/workbooks/index.php') ?>" class="small">View all</a>
            </div>
            <div class="card-body p-0">
                <?php if (!$recentWorkbooks): ?>
                    <div class="empty-state"><i class="fas fa-book"></i><p>No lesson plans yet.</p></div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead><tr><th>Lesson</th><th>Class</th><th>Date</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($recentWorkbooks as $w): ?>
                                    <tr>
                                        <td><a href="<?= url('/workbooks/view.php?id=' . $w['id']) ?>" class="fw-semibold"><?= e(mb_strimwidth($w['lesson_title'], 0, 36, '…')) ?></a></td>
                                        <td><?= e($w['class_name'] . '-' . $w['section_name']) ?></td>
                                        <td class="fc-nowrap text-muted"><?= format_date($w['lesson_date']) ?></td>
                                        <td><?= status_badge($w['status']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <!-- Recent activity -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <span><span class="head-ico soft-muted"><i class="fas fa-clock-rotate-left"></i></span>Recent Activity</span>
            </div>
            <div class="card-body">
                <?php if (!$recentActivities): ?>
                    <div class="empty-state"><i class="fas fa-wave-square"></i><p>No activity recorded yet.</p></div>
                <?php else: ?>
                    <ul class="timeline">
                        <?php foreach ($recentActivities as $a): ?>
                            <li>
                                <span class="t-ico soft-primary"><i class="fas fa-user-pen"></i></span>
                                <div class="t-body">
                                    <div><span class="fw-semibold"><?= e($a['user_name'] ?? 'System') ?></span> <?= e($a['description']) ?></div>
                                    <div class="t-time"><?= time_ago($a['created_at']) ?></div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
