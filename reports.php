<?php
/**
 * Reports: workbook & worksheet analytics (teacher-wise, class-wise, subject-wise, monthly).
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$me = current_user();
$isTeacher = $me['role_slug'] === 'teacher';
$isAdmin = in_array($me['role_slug'], ['super_admin', 'admin'], true);
$teacherId = $isTeacher ? (current_teacher()['id'] ?? 0) : 0;

$page_title = 'Reports';
$active = 'reports';

// Filters
$f_year   = (int)($_GET['year_id'] ?? 0);
$f_class  = (int)($_GET['class_id'] ?? 0);
$f_subject = (int)($_GET['subject_id'] ?? 0);
$f_teacher = (int)($_GET['teacher_id'] ?? 0);
$f_from    = trim($_GET['from_date'] ?? '');
$f_to      = trim($_GET['to_date'] ?? '');

// Validate date-range inputs (DB stores AD dates as YYYY-MM-DD).
if ($f_from && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_from)) { $f_from = ''; }
if ($f_to   && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_to))   { $f_to = ''; }

// Restrict teachers to themselves
if ($isTeacher) {
    $f_teacher = $teacherId;
}

function wb_filter(): array
{
    global $f_year, $f_class, $f_subject, $f_teacher, $f_from, $f_to, $isTeacher, $teacherId;
    $where = [];
    $p = [];
    if ($isTeacher) { $where[] = "w.teacher_id = ?"; $p[] = $teacherId; }
    if ($f_year) { $where[] = "w.academic_year_id = ?"; $p[] = $f_year; }
    if ($f_class) { $where[] = "w.class_id = ?"; $p[] = $f_class; }
    if ($f_subject) { $where[] = "w.subject_id = ?"; $p[] = $f_subject; }
    if ($f_teacher) { $where[] = "w.teacher_id = ?"; $p[] = $f_teacher; }
    if ($f_from) { $where[] = "w.lesson_date >= ?"; $p[] = $f_from; }
    if ($f_to)   { $where[] = "w.lesson_date <= ?"; $p[] = $f_to; }
    return [implode(' AND ', $where), $p];
}

function ws_filter(): array
{
    global $f_year, $f_class, $f_subject, $f_teacher, $f_from, $f_to, $isTeacher, $teacherId;
    $where = [];
    $p = [];
    if ($isTeacher) { $where[] = "ws.teacher_id = ?"; $p[] = $teacherId; }
    if ($f_year) { $where[] = "ws.academic_year_id = ?"; $p[] = $f_year; }
    if ($f_class) { $where[] = "ws.class_id = ?"; $p[] = $f_class; }
    if ($f_subject) { $where[] = "ws.subject_id = ?"; $p[] = $f_subject; }
    if ($f_teacher) { $where[] = "ws.teacher_id = ?"; $p[] = $f_teacher; }
    if ($f_from) { $where[] = "ws.lesson_date >= ?"; $p[] = $f_from; }
    if ($f_to)   { $where[] = "ws.lesson_date <= ?"; $p[] = $f_to; }
    return [implode(' AND ', $where), $p];
}

[$wbW, $wbP] = wb_filter();
[$wsW, $wsP] = ws_filter();
$wbWhere = $wbW ? "WHERE $wbW" : '';
$wsWhere = $wsW ? "WHERE $wsW" : '';

// ---- Workbook status summary ----
$wbStatus = [];
foreach (['draft','submitted','approved','rejected'] as $s) {
    $q = "SELECT COUNT(*) FROM workbooks w $wbWhere" . ($wbWhere ? ' AND' : ' WHERE') . " w.status = ?";
    $st = db()->prepare($q);
    $st->execute(array_merge($wbP, [$s]));
    $wbStatus[$s] = (int)$st->fetchColumn();
}

// ---- Worksheet status summary ----
$wsStatus = [];
foreach (['draft','submitted','published','rejected','archived'] as $s) {
    $q = "SELECT COUNT(*) FROM worksheets ws $wsWhere" . ($wsWhere ? ' AND' : ' WHERE') . " ws.status = ?";
    $st = db()->prepare($q);
    $st->execute(array_merge($wsP, [$s]));
    $wsStatus[$s] = (int)$st->fetchColumn();
}

// ---- Workbook teacher-wise ----
$st = db()->prepare(
    "SELECT u.name AS teacher_name,
            SUM(w.status='draft') AS drafts, SUM(w.status='submitted') AS submitted,
            SUM(w.status='approved') AS approved, SUM(w.status='rejected') AS rejected,
            COUNT(*) AS total
     FROM workbooks w
     JOIN teachers t ON t.id = w.teacher_id
     JOIN users u ON u.id = t.user_id
     $wbWhere
     GROUP BY w.teacher_id, u.name
     ORDER BY total DESC"
);
$st->execute($wbP);
$wbByTeacher = $st->fetchAll();

// ---- Workbook class-wise ----
$st = db()->prepare(
    "SELECT c.name AS class_name, COUNT(*) AS total,
            SUM(w.status='approved') AS approved
     FROM workbooks w JOIN classes c ON c.id = w.class_id
     $wbWhere GROUP BY w.class_id, c.name ORDER BY total DESC"
);
$st->execute($wbP);
$wbByClass = $st->fetchAll();

// ---- Workbook subject-wise ----
$st = db()->prepare(
    "SELECT sub.name AS subject_name, COUNT(*) AS total,
            SUM(w.status='approved') AS approved
     FROM workbooks w JOIN subjects sub ON sub.id = w.subject_id
     $wbWhere GROUP BY w.subject_id, sub.name ORDER BY total DESC"
);
$st->execute($wbP);
$wbBySubject = $st->fetchAll();

// ---- Monthly trend (last 6 months) ----
$wbMonthly = [];
for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $q = "SELECT COUNT(*) FROM workbooks w $wbWhere" . ($wbWhere ? ' AND' : ' WHERE') . " DATE_FORMAT(w.lesson_date, '%Y-%m') = ?";
    $st = db()->prepare($q);
    $st->execute(array_merge($wbP, [$month]));
    $wbMonthly[$month] = (int)$st->fetchColumn();
}
$monthLabels = array_map(function ($m) {
    $b = ad_to_bs($m . '-01');
    return $b ? $b['month_name'] . ' ' . substr((string)$b['year'], 2) : date('M y', strtotime($m . '-01'));
}, array_keys($wbMonthly));
$axisLabels = array_map(function ($m) {
    $b = ad_to_bs($m . '-01');
    return $b ? substr($b['month_name'], 0, 3) : date('M', strtotime($m . '-01'));
}, array_keys($wbMonthly));
$axisMap = array_combine(array_keys($wbMonthly), $axisLabels);

// ---- Worksheet teacher-wise ----
$st = db()->prepare(
    "SELECT u.name AS teacher_name,
            COUNT(*) AS uploads,
            SUM(ws.status='published') AS published,
            SUM(ws.downloads_count) AS downloads
     FROM worksheets ws
     JOIN teachers t ON t.id = ws.teacher_id
     JOIN users u ON u.id = t.user_id
     $wsWhere
     GROUP BY ws.teacher_id, u.name
     ORDER BY uploads DESC"
);
$st->execute($wsP);
$wsByTeacher = $st->fetchAll();

// ---- Worksheet category-wise ----
$st = db()->prepare(
    "SELECT ws.category, COUNT(*) AS total,
            SUM(ws.status='published') AS published
     FROM worksheets ws $wsWhere GROUP BY ws.category ORDER BY total DESC"
);
$st->execute($wsP);
$wsByCategory = $st->fetchAll();

// Totals
$wbTotal = array_sum($wbStatus);
$wsTotal = array_sum($wsStatus);
$wsDownloads = array_sum(array_column($wsByTeacher, 'downloads'));

// Dropdowns
$years   = db()->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll();
$classes = db()->query("SELECT * FROM classes WHERE status='active' ORDER BY order_no")->fetchAll();
$subjects= db()->query("SELECT * FROM subjects WHERE status='active' ORDER BY name")->fetchAll();
$teachers= $isTeacher ? [] : db()->query(
    "SELECT t.id, u.name FROM teachers t JOIN users u ON u.id=t.user_id WHERE u.status='active' ORDER BY u.name"
)->fetchAll();

require __DIR__ . '/includes/header.php';
?>
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-6 col-md-3">
                <label class="form-label">Academic Year</label>
                <select name="year_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($years as $y): ?>
                        <option value="<?= (int)$y['id'] ?>" <?= $f_year === (int)$y['id'] ? 'selected' : '' ?>><?= e($y['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label">Class</label>
                <select name="class_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $f_class === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label">Subject</label>
                <select name="subject_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($subjects as $s): ?>
                        <option value="<?= (int)$s['id'] ?>" <?= $f_subject === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($teachers): ?>
                <div class="col-6 col-md-3">
                    <label class="form-label">Teacher</label>
                    <select name="teacher_id" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($teachers as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= $f_teacher === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-6 col-md-3">
                <label class="form-label">From Date (BS)</label>
                <div class="nepali-date">
                    <div class="input-group">
                        <input type="text" class="form-control form-control-sm ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                        <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                    </div>
                    <input type="hidden" name="from_date" class="ndp-ad" value="<?= e($f_from) ?>">
                </div>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label">To Date (BS)</label>
                <div class="nepali-date">
                    <div class="input-group">
                        <input type="text" class="form-control form-control-sm ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                        <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                    </div>
                    <input type="hidden" name="to_date" class="ndp-ad" value="<?= e($f_to) ?>">
                </div>
            </div>
            <div class="col-12 col-md-auto">
                <button class="btn btn-sm btn-primary"><i class="fas fa-filter me-1"></i>Generate Report</button>
                <a href="<?= url('/reports.php') ?>" class="btn btn-sm btn-light">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Summary cards -->
<div class="row g-3 mb-4">
    <?php
    $summary = [
        ['fa-book-open',    'soft-primary', $wbTotal,              'Total Workbooks'],
        ['fa-circle-check', 'soft-success', $wbStatus['approved'], 'Approved Lessons'],
        ['fa-file-lines',   'soft-info',    $wsTotal,              'Total Worksheets'],
        ['fa-download',     'soft-warning', $wsDownloads,          'Total Downloads'],
    ];
    foreach ($summary as [$icon, $tint, $value, $label]):
    ?>
        <div class="col-6 col-lg-3">
            <div class="card stat-card h-100">
                <div class="card-body">
                    <span class="stat-icon <?= $tint ?>"><i class="fas <?= $icon ?>"></i></span>
                    <div>
                        <div class="stat-value"><?= (int)$value ?></div>
                        <div class="stat-label"><?= e($label) ?></div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <!-- Workbook status + trend -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><span><span class="head-ico soft-primary"><i class="fas fa-book-open"></i></span>Workbook Status Summary</span></div>
            <div class="card-body">
                <?php
                $max = max(1, max($wbStatus));
                $colors = ['draft'=>'secondary','submitted'=>'info','approved'=>'success','rejected'=>'danger'];
                ?>
                <?php foreach ($wbStatus as $s => $n): ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold"><?= ucfirst($s) ?></span>
                            <span><?= $n ?> (<?= $wbTotal ? round($n / $wbTotal * 100) : 0 ?>%)</span>
                        </div>
                        <div class="progress">
                            <div class="progress-bar bg-<?= $colors[$s] ?>" style="width: <?= $wbTotal ? round($n / $max * 100) : 0 ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <hr>
                <div class="fw-semibold small mb-2">Workbooks per month (last 6 months)</div>
                <div class="d-flex align-items-end gap-2" style="height:110px;">
                    <?php foreach ($wbMonthly as $m => $n): ?>
                        <div class="flex-grow-1 text-center">
                            <div class="small fw-semibold"><?= $n ?></div>
                            <div class="rounded-top" style="background:var(--brand-gradient); height: <?= max(3, $n * 4) ?>px; min-width: 100%;"></div>
                            <div class="small text-muted mt-1" style="font-size:.68rem;"><?= $axisMap[$m] ?? date('M', strtotime($m . '-01')) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Worksheet status -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><span><span class="head-ico soft-success"><i class="fas fa-file-lines"></i></span>Worksheet Status Summary</span></div>
            <div class="card-body">
                <?php
                $wmax = max(1, max($wsStatus));
                $wcolors = ['draft'=>'secondary','submitted'=>'info','published'=>'success','rejected'=>'danger','archived'=>'dark'];
                ?>
                <?php foreach ($wsStatus as $s => $n): ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold"><?= ucfirst($s) ?></span>
                            <span><?= $n ?> (<?= $wsTotal ? round($n / $wsTotal * 100) : 0 ?>%)</span>
                        </div>
                        <div class="progress">
                            <div class="progress-bar bg-<?= $wcolors[$s] ?>" style="width: <?= $wsTotal ? round($n / $wmax * 100) : 0 ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <hr>
                <div class="fw-semibold small mb-2">Worksheets by category</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Category</th><th>Total</th><th>Published</th></tr></thead>
                        <tbody>
                            <?php foreach ($wsByCategory as $row): ?>
                                <tr><td><?= e(category_label($row['category'])) ?></td><td><?= (int)$row['total'] ?></td><td><?= (int)$row['published'] ?></td></tr>
                            <?php endforeach; ?>
                            <?php if (!$wsByCategory): ?><tr><td colspan="3" class="text-muted text-center">No data</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Workbook by teacher -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><span><span class="head-ico soft-primary"><i class="fas fa-chalkboard-user"></i></span>Workbook Report by Teacher</span></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead><tr><th>Teacher</th><th>Total</th><th>Draft</th><th>Submitted</th><th>Approved</th><th>Rejected</th></tr></thead>
                        <tbody>
                            <?php if (!$wbByTeacher): ?><tr><td colspan="6" class="text-center text-muted py-3">No data</td></tr><?php endif; ?>
                            <?php foreach ($wbByTeacher as $r): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($r['teacher_name']) ?></td>
                                    <td><?= (int)$r['total'] ?></td>
                                    <td><?= (int)$r['drafts'] ?></td>
                                    <td><?= (int)$r['submitted'] ?></td>
                                    <td class="text-success"><?= (int)$r['approved'] ?></td>
                                    <td class="text-danger"><?= (int)$r['rejected'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Worksheets by teacher -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><span><span class="head-ico soft-success"><i class="fas fa-file-circle-check"></i></span>Worksheet Report by Teacher</span></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead><tr><th>Teacher</th><th>Uploads</th><th>Published</th><th>Downloads</th></tr></thead>
                        <tbody>
                            <?php if (!$wsByTeacher): ?><tr><td colspan="4" class="text-center text-muted py-3">No data</td></tr><?php endif; ?>
                            <?php foreach ($wsByTeacher as $r): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($r['teacher_name']) ?></td>
                                    <td><?= (int)$r['uploads'] ?></td>
                                    <td><?= (int)$r['published'] ?></td>
                                    <td><?= (int)$r['downloads'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Workbook by class -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><span><span class="head-ico soft-primary"><i class="fas fa-school"></i></span>Workbook Report by Class</span></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead><tr><th>Class</th><th>Total</th><th>Approved</th></tr></thead>
                        <tbody>
                            <?php if (!$wbByClass): ?><tr><td colspan="3" class="text-center text-muted py-3">No data</td></tr><?php endif; ?>
                            <?php foreach ($wbByClass as $r): ?>
                                <tr><td class="fw-semibold"><?= e($r['class_name']) ?></td><td><?= (int)$r['total'] ?></td><td class="text-success"><?= (int)$r['approved'] ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Workbook by subject -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><span><span class="head-ico soft-primary"><i class="fas fa-book"></i></span>Workbook Report by Subject</span></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead><tr><th>Subject</th><th>Total</th><th>Approved</th></tr></thead>
                        <tbody>
                            <?php if (!$wbBySubject): ?><tr><td colspan="3" class="text-center text-muted py-3">No data</td></tr><?php endif; ?>
                            <?php foreach ($wbBySubject as $r): ?>
                                <tr><td class="fw-semibold"><?= e($r['subject_name']) ?></td><td><?= (int)$r['total'] ?></td><td class="text-success"><?= (int)$r['approved'] ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
