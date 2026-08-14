<?php
/**
 * Workbook (lesson plan) list with filters.
 * Teachers see their own lesson plans; admins see all.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$isTeacher = $me['role_slug'] === 'teacher';
$teacherId = $isTeacher ? (current_teacher()['id'] ?? 0) : 0;
$isAdmin = in_array($me['role_slug'], ['super_admin', 'admin'], true);

$page_title = 'Workbook';
$active = 'workbooks';

// ---- Filters ----
$f_status  = $_GET['status'] ?? '';
$f_class   = (int)($_GET['class_id'] ?? 0);
$f_subject = (int)($_GET['subject_id'] ?? 0);
$f_teacher = (int)($_GET['teacher_id'] ?? 0);
$f_from    = trim($_GET['from_date'] ?? '');
$f_to      = trim($_GET['to_date'] ?? '');
$f_q       = trim($_GET['q'] ?? '');
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 15;

// Validate date-range inputs (DB stores AD dates as YYYY-MM-DD).
if ($f_from && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_from)) { $f_from = ''; }
if ($f_to   && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_to))   { $f_to = ''; }

$where = [];
$params = [];
if ($isTeacher) { $where[] = "w.teacher_id = ?"; $params[] = $teacherId; }
if (in_array($f_status, ['draft','submitted','approved','rejected'], true)) { $where[] = "w.status = ?"; $params[] = $f_status; }
if ($f_class) { $where[] = "w.class_id = ?"; $params[] = $f_class; }
if ($f_subject) { $where[] = "w.subject_id = ?"; $params[] = $f_subject; }
if ($f_teacher) { $where[] = "w.teacher_id = ?"; $params[] = $f_teacher; }
if ($f_from) { $where[] = "w.lesson_date >= ?"; $params[] = $f_from; }
if ($f_to)   { $where[] = "w.lesson_date <= ?"; $params[] = $f_to; }
if ($f_q !== '') {
    $where[] = "(w.lesson_title LIKE ? OR w.topic LIKE ? OR w.chapter LIKE ?)";
    $like = "%$f_q%"; $params[] = $like; $params[] = $like; $params[] = $like;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$baseSql = "FROM workbooks w
            JOIN classes c ON c.id = w.class_id
            JOIN sections s ON s.id = w.section_id
            JOIN subjects sub ON sub.id = w.subject_id
            JOIN teachers t ON t.id = w.teacher_id
            JOIN users u ON u.id = t.user_id
            $whereSql";

$cnt = db()->prepare("SELECT COUNT(*) $baseSql");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
[$page, $offset, $totalPages] = paginate($page, $total, $perPage);

$st = db()->prepare(
    "SELECT w.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name,
            u.name AS teacher_name
     $baseSql ORDER BY w.lesson_date DESC, w.id DESC LIMIT $perPage OFFSET $offset"
);
$st->execute($params);
$list = $st->fetchAll();

// Bulk-print URL that carries over the currently applied filters.
$printParams = array_filter([
    'status'     => $f_status,
    'class_id'   => $f_class ?: null,
    'subject_id' => $f_subject ?: null,
    'teacher_id' => $f_teacher ?: null,
    'q'          => $f_q,
    'from_date'  => $f_from,
    'to_date'    => $f_to,
], fn($v) => $v !== '' && $v !== null);
$printUrl = url('/workbooks/print_all.php') . ($printParams ? '?' . http_build_query($printParams) : '');

// Dropdown data
$classes  = db()->query("SELECT * FROM classes WHERE status='active' ORDER BY order_no")->fetchAll();
$subjects = db()->query("SELECT * FROM subjects WHERE status='active' ORDER BY name")->fetchAll();
$teachers = db()->query(
    "SELECT t.id, u.name FROM teachers t JOIN users u ON u.id=t.user_id WHERE u.status='active' ORDER BY u.name"
)->fetchAll();

// Status tabs with live counts (respecting the teacher scope).
$tabWhere = $isTeacher ? 'WHERE teacher_id = ?' : '';
$tabParams = $isTeacher ? [$teacherId] : [];
$statusCounts = ['' => 0, 'draft' => 0, 'submitted' => 0, 'approved' => 0, 'rejected' => 0];
$stC = db()->prepare("SELECT status, COUNT(*) AS c FROM workbooks $tabWhere GROUP BY status");
$stC->execute($tabParams);
foreach ($stC->fetchAll() as $row) {
    $statusCounts[$row['status']] = (int)$row['c'];
    $statusCounts[''] += (int)$row['c'];
}

$activeFilters = count(array_filter([$f_class, $f_subject, $f_teacher, $f_from, $f_to, $f_q !== '' ? 1 : 0]));

$page_subtitle = $isTeacher
    ? 'Your daily lesson plans — create, submit and track approvals.'
    : 'All lesson plans submitted by teaching staff.';
$page_actions = '';
if ($total > 0) {
    $page_actions .= '<a href="' . e($printUrl) . '" target="_blank" class="btn btn-light" title="Print every lesson plan matching the current filters">'
        . '<i class="fas fa-print me-2"></i>Print All (' . $total . ')</a>';
}
if ($isTeacher) {
    $page_actions .= '<a href="' . url('/workbooks/form.php') . '" class="btn btn-primary"><i class="fas fa-plus me-2"></i>New Lesson Plan</a>';
}

/** Build a URL for this page keeping the current filters but changing one key. */
$tabUrl = function (string $status) {
    $q = $_GET;
    unset($q['page']);
    if ($status === '') { unset($q['status']); } else { $q['status'] = $status; }
    return url('/workbooks/index.php') . ($q ? '?' . http_build_query($q) : '');
};

require __DIR__ . '/../includes/header.php';
?>

<!-- Status tabs ---------------------------------------------------------- -->
<div class="d-flex flex-wrap gap-2 mb-3">
    <?php
    $tabs = ['' => 'All', 'draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected'];
    foreach ($tabs as $key => $label):
        $on = $f_status === $key;
    ?>
        <a href="<?= e($tabUrl($key)) ?>" class="btn btn-sm <?= $on ? 'btn-primary' : 'btn-light' ?>">
            <?= e($label) ?>
            <span class="badge <?= $on ? 'bg-light text-dark' : 'bg-secondary' ?> ms-1"><?= (int)($statusCounts[$key] ?? 0) ?></span>
        </a>
    <?php endforeach; ?>
</div>

<!-- Filters -------------------------------------------------------------- -->
<div class="card filter-card mb-3">
    <div class="card-header" role="button" data-mdb-collapse-init data-mdb-toggle="collapse" data-mdb-target="#wbFilters" aria-expanded="true">
        <span><span class="head-ico soft-muted"><i class="fas fa-sliders"></i></span>Filters
            <?php if ($activeFilters): ?><span class="badge bg-primary ms-1"><?= $activeFilters ?> active</span><?php endif; ?>
        </span>
        <?php if ($activeFilters || $f_status): ?>
            <a href="<?= url('/workbooks/index.php') ?>" class="small"><i class="fas fa-rotate-left me-1"></i>Reset</a>
        <?php endif; ?>
    </div>
    <div class="collapse show" id="wbFilters">
        <div class="card-body">
            <form method="get" class="row g-2 align-items-end">
                <input type="hidden" name="status" value="<?= e($f_status) ?>">
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label">Class</label>
                    <select name="class_id" class="form-select form-select-sm">
                        <option value="">All classes</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $f_class === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label">Subject</label>
                    <select name="subject_id" class="form-select form-select-sm">
                        <option value="">All subjects</option>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?= (int)$sub['id'] ?>" <?= $f_subject === (int)$sub['id'] ? 'selected' : '' ?>><?= e($sub['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if (!$isTeacher): ?>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="form-label">Teacher</label>
                        <select name="teacher_id" class="form-select form-select-sm">
                            <option value="">All teachers</option>
                            <?php foreach ($teachers as $t): ?>
                                <option value="<?= (int)$t['id'] ?>" <?= $f_teacher === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label">From date (BS)</label>
                    <div class="nepali-date">
                        <div class="input-group">
                            <input type="text" class="form-control form-control-sm ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                            <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                        </div>
                        <input type="hidden" name="from_date" class="ndp-ad" value="<?= e($f_from) ?>">
                    </div>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label">To date (BS)</label>
                    <div class="nepali-date">
                        <div class="input-group">
                            <input type="text" class="form-control form-control-sm ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                            <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                        </div>
                        <input type="hidden" name="to_date" class="ndp-ad" value="<?= e($f_to) ?>">
                    </div>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label">Search</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-magnifying-glass"></i></span>
                        <input type="text" name="q" class="form-control form-control-sm" placeholder="Title, topic or chapter" value="<?= e($f_q) ?>">
                    </div>
                </div>
                <div class="col-12 col-xl-auto d-flex gap-2">
                    <button class="btn btn-sm btn-primary"><i class="fas fa-filter me-1"></i>Apply</button>
                    <a href="<?= url('/workbooks/index.php') ?>" class="btn btn-sm btn-light">Reset</a>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Results -------------------------------------------------------------- -->
<div class="card">
    <div class="card-header">
        <span><span class="head-ico soft-primary"><i class="fas fa-book-open"></i></span>Lesson Plans</span>
        <span class="text-muted small fw-normal"><?= $total ?> record<?= $total === 1 ? '' : 's' ?></span>
    </div>
    <div class="card-body p-0">
        <?php if (!$list): ?>
            <div class="empty-state">
                <i class="fas fa-book"></i>
                <p class="mb-3">No lesson plans match these filters.</p>
                <?php if ($isTeacher): ?>
                    <a href="<?= url('/workbooks/form.php') ?>" class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i>Create your first lesson plan</a>
                <?php else: ?>
                    <a href="<?= url('/workbooks/index.php') ?>" class="btn btn-sm btn-light">Clear filters</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Lesson</th>
                            <?php if (!$isTeacher): ?><th>Teacher</th><?php endif; ?>
                            <th>Class</th><th>Subject</th><th>Date</th><th>Status</th><th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($list as $wb): ?>
                            <?php
                                $isOwner = $isTeacher && (int)$wb['teacher_id'] === $teacherId;
                                $canEdit = $isAdmin || $isOwner;
                            ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/workbooks/view.php?id=' . $wb['id']) ?>" class="fw-semibold"><?= e(mb_strimwidth($wb['lesson_title'], 0, 45, '…')) ?></a>
                                    <?php if ($wb['chapter'] || $wb['topic']): ?>
                                        <div class="text-muted small"><?= e($wb['chapter'] ? $wb['chapter'] . ' / ' : '') ?><?= e(mb_strimwidth($wb['topic'] ?? '', 0, 30, '…')) ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php if (!$isTeacher): ?><td><?= e($wb['teacher_name']) ?></td><?php endif; ?>
                                <td><span class="badge bg-secondary"><?= e($wb['class_name'] . '-' . $wb['section_name']) ?></span></td>
                                <td><?= e($wb['subject_name']) ?></td>
                                <td class="fc-nowrap text-muted"><?= format_date($wb['lesson_date']) ?></td>
                                <td><?= status_badge($wb['status']) ?></td>
                                <td class="text-end fc-nowrap">
                                    <a href="<?= url('/workbooks/view.php?id=' . $wb['id']) ?>" class="btn btn-sm btn-outline-primary btn-icon" title="View"><i class="fas fa-eye"></i></a>
                                    <a href="<?= url('/workbooks/print.php?id=' . $wb['id']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary btn-icon" title="Print / PDF"><i class="fas fa-print"></i></a>
                                    <?php if ($canEdit): ?>
                                        <a href="<?= url('/workbooks/form.php?id=' . $wb['id']) ?>" class="btn btn-sm btn-outline-warning btn-icon" title="Edit"><i class="fas fa-pen"></i></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="card-footer py-3">
            <?= pagination_links($page, $totalPages) ?>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
