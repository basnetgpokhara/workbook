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

// Stat icon/color map
$iconMap = [
    'Teachers' => ['fa-chalkboard-user', 'bg-primary bg-opacity-10 text-primary'],
    'Classes' => ['fa-school', 'bg-info bg-opacity-10 text-info'],
    'Subjects' => ['fa-book', 'bg-success bg-opacity-10 text-success'],
    'Assignments' => ['fa-user-tag', 'bg-warning bg-opacity-10 text-warning'],
    'Today\'s Lessons' => ['fa-book-open', 'bg-primary bg-opacity-10 text-primary'],
    'Pending Workbooks' => ['fa-hourglass-half', 'bg-warning bg-opacity-10 text-warning'],
    'Worksheets (Published)' => ['fa-file-circle-check', 'bg-success bg-opacity-10 text-success'],
    'Pending Worksheets' => ['fa-hourglass-half', 'bg-warning bg-opacity-10 text-warning'],
    'My Worksheets' => ['fa-file-lines', 'bg-success bg-opacity-10 text-success'],
    'Published Worksheets' => ['fa-file-circle-check', 'bg-success bg-opacity-10 text-success'],
    'Approved Lessons' => ['fa-circle-check', 'bg-success bg-opacity-10 text-success'],
    'Pending Review' => ['fa-hourglass-half', 'bg-warning bg-opacity-10 text-warning'],
];

require __DIR__ . '/includes/header.php';
?>

<!-- Stat cards -->
<div class="row g-3 mb-4">
    <?php foreach ($stats as $label => $value): ?>
        <?php [$icon, $color] = $iconMap[$label] ?? ['fa-gauge-high', 'bg-primary bg-opacity-10 text-primary']; ?>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="card stat-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon <?= $color ?>"><i class="fas <?= $icon ?>"></i></div>
                    <div>
                        <div class="h4 fw-bold mb-0"><?= (int)$value ?></div>
                        <div class="text-muted small"><?= e($label) ?></div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($isTeacher): ?>
    <?php if ($todaySchedule): ?>
        <div class="card mb-4">
            <div class="card-header bg-white fw-semibold">
                <i class="fas fa-calendar-week me-2 text-primary"></i>Today's Schedule (<?= nepali_day_name((int)date('N')) ?>)
                <a href="<?= url('/timetable/index.php') ?>" class="small fw-normal float-end">View full timetable</a>
            </div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($todaySchedule as $slot): ?>
                        <span class="badge bg-primary bg-opacity-10 text-primary p-2" style="font-weight:500;">
                            <i class="fas fa-clock me-1"></i>Period <?= (int)$slot['period_no'] ?> ·
                            <?= e($slot['class_name'] . ' - ' . $slot['section_name']) ?> ·
                            <?= e($slot['subject_name']) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <!-- Teacher: assigned classes/subjects -->
    <div class="card mb-4">
        <div class="card-header bg-white fw-semibold"><i class="fas fa-user-tag me-2 text-primary"></i>My Assigned Classes &amp; Subjects</div>
        <div class="card-body">
            <?php if (!$assignments): ?>
                <p class="text-muted small mb-0">You have no assignments for the active academic year yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr><th>Class</th><th>Section</th><th>Subject</th><th>Academic Year</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($assignments as $a): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($a['class_name']) ?></td>
                                    <td><?= e($a['section_name']) ?></td>
                                    <td><?= e($a['subject_name']) ?></td>
                                    <td><?= e($a['academic_year']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <!-- Admin: pending approvals -->
    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-book-open me-2 text-primary"></i>Workbooks Awaiting Approval</span>
                    <a href="<?= url('/workbooks/index.php?status=submitted') ?>" class="small">View all</a>
                </div>
                <div class="card-body p-0">
                    <?php if (!$pendingWorkbooks): ?>
                        <div class="p-4 text-center text-muted small">No workbooks awaiting approval. 🎉</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead><tr><th>Teacher</th><th>Class</th><th>Lesson</th><th>Date</th><th></th></tr></thead>
                                <tbody>
                                    <?php foreach ($pendingWorkbooks as $w): ?>
                                        <tr>
                                            <td><?= e($w['teacher_name']) ?></td>
                                            <td><?= e($w['class_name'] . '-' . $w['section_name']) ?></td>
                                            <td><?= e(mb_strimwidth($w['lesson_title'], 0, 32, '…')) ?></td>
                                            <td class="fc-nowrap"><?= format_date($w['lesson_date']) ?></td>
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
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-file-lines me-2 text-success"></i>Worksheets Awaiting Approval</span>
                    <a href="<?= url('/worksheets/index.php?status=submitted') ?>" class="small">View all</a>
                </div>
                <div class="card-body p-0">
                    <?php if (!$pendingWorksheets): ?>
                        <div class="p-4 text-center text-muted small">No worksheets awaiting approval. 🎉</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead><tr><th>Teacher</th><th>Class</th><th>Title</th><th></th></tr></thead>
                                <tbody>
                                    <?php foreach ($pendingWorksheets as $ws): ?>
                                        <tr>
                                            <td><?= e($ws['teacher_name']) ?></td>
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

<div class="row g-3 mb-4">
    <!-- Recent workbooks -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span><i class="fas fa-book-open me-2 text-primary"></i>Recent Workbooks</span>
                <a href="<?= url('/workbooks/index.php') ?>" class="small">View all</a>
            </div>
            <div class="card-body p-0">
                <?php if (!$recentWorkbooks): ?>
                    <div class="p-4 text-center text-muted small">No workbooks yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead><tr><th>Lesson</th><th>Class</th><th>Date</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($recentWorkbooks as $w): ?>
                                    <tr>
                                        <td><a href="<?= url('/workbooks/view.php?id=' . $w['id']) ?>" class="text-decoration-none"><?= e(mb_strimwidth($w['lesson_title'], 0, 36, '…')) ?></a></td>
                                        <td><?= e($w['class_name'] . '-' . $w['section_name']) ?></td>
                                        <td class="fc-nowrap"><?= format_date($w['lesson_date']) ?></td>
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
            <div class="card-header bg-white fw-semibold"><i class="fas fa-clock-rotate-left me-2 text-secondary"></i>Recent Activities</div>
            <div class="card-body p-3">
                <?php if (!$recentActivities): ?>
                    <div class="p-4 text-center text-muted small">No activities recorded yet.</div>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($recentActivities as $a): ?>
                            <li class="d-flex gap-3 py-2 border-bottom" style="border-color:#eef1f5!important;">
                                <span class="badge bg-secondary bg-opacity-10 text-secondary d-inline-flex align-items-center justify-content-center" style="width:30px;height:30px;flex:0 0 30px;">
                                    <i class="fas fa-user-pen" style="font-size:.75rem;"></i>
                                </span>
                                <div class="small">
                                    <div><span class="fw-semibold"><?= e($a['user_name'] ?? 'System') ?></span> <?= e($a['description']) ?></div>
                                    <div class="text-muted" style="font-size:.72rem;"><?= time_ago($a['created_at']) ?></div>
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
