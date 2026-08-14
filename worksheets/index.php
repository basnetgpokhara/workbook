<?php
/**
 * Worksheet list with filters.
 * Teachers see their own worksheets; admins see all.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$isTeacher = $me['role_slug'] === 'teacher';
$teacherId = $isTeacher ? (current_teacher()['id'] ?? 0) : 0;
$isAdmin = in_array($me['role_slug'], ['super_admin', 'admin'], true);

$page_title = 'Worksheets';
$active = 'worksheets';

// ---- Filters ----
$f_status  = $_GET['status'] ?? '';
$f_class   = (int)($_GET['class_id'] ?? 0);
$f_subject = (int)($_GET['subject_id'] ?? 0);
$f_teacher = (int)($_GET['teacher_id'] ?? 0);
$f_cat     = $_GET['category'] ?? '';
$f_q       = trim($_GET['q'] ?? '');
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 15;

$where = [];
$params = [];
if ($isTeacher) { $where[] = "ws.teacher_id = ?"; $params[] = $teacherId; }
if (in_array($f_status, ['draft','submitted','published','rejected','archived'], true)) { $where[] = "ws.status = ?"; $params[] = $f_status; }
if ($f_class) { $where[] = "ws.class_id = ?"; $params[] = $f_class; }
if ($f_subject) { $where[] = "ws.subject_id = ?"; $params[] = $f_subject; }
if ($f_teacher) { $where[] = "ws.teacher_id = ?"; $params[] = $f_teacher; }
if ($f_cat !== '') { $where[] = "ws.category = ?"; $params[] = $f_cat; }
if ($f_q !== '') {
    $where[] = "(ws.worksheet_title LIKE ? OR ws.topic LIKE ? OR ws.chapter LIKE ?)";
    $like = "%$f_q%"; $params[] = $like; $params[] = $like; $params[] = $like;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$baseSql = "FROM worksheets ws
            JOIN classes c ON c.id = ws.class_id
            JOIN sections s ON s.id = ws.section_id
            JOIN subjects sub ON sub.id = ws.subject_id
            JOIN teachers t ON t.id = ws.teacher_id
            JOIN users u ON u.id = t.user_id
            $whereSql";

$cnt = db()->prepare("SELECT COUNT(*) $baseSql");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
[$page, $offset, $totalPages] = paginate($page, $total, $perPage);

$st = db()->prepare(
    "SELECT ws.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name,
            u.name AS teacher_name,
            (SELECT COUNT(*) FROM worksheet_files wf WHERE wf.worksheet_id = ws.id) AS file_count,
            (SELECT wf.id FROM worksheet_files wf WHERE wf.worksheet_id = ws.id ORDER BY wf.id LIMIT 1) AS first_file_id
     $baseSql ORDER BY ws.id DESC LIMIT $perPage OFFSET $offset"
);
$st->execute($params);
$list = $st->fetchAll();

// Dropdown data
$classes  = db()->query("SELECT * FROM classes WHERE status='active' ORDER BY order_no")->fetchAll();
$subjects = db()->query("SELECT * FROM subjects WHERE status='active' ORDER BY name")->fetchAll();
$teachers = db()->query(
    "SELECT t.id, u.name FROM teachers t JOIN users u ON u.id=t.user_id WHERE u.status='active' ORDER BY u.name"
)->fetchAll();
$cats = ['practice','homework','revision','class_test','unit_test','project','assignment','activity_sheet'];

// Status tabs with live counts (respecting the teacher scope).
$tabWhere = $isTeacher ? 'WHERE teacher_id = ?' : '';
$tabParams = $isTeacher ? [$teacherId] : [];
$statusCounts = ['' => 0, 'draft' => 0, 'submitted' => 0, 'published' => 0, 'rejected' => 0, 'archived' => 0];
$stC = db()->prepare("SELECT status, COUNT(*) AS c FROM worksheets $tabWhere GROUP BY status");
$stC->execute($tabParams);
foreach ($stC->fetchAll() as $row) {
    $statusCounts[$row['status']] = (int)$row['c'];
    $statusCounts[''] += (int)$row['c'];
}

$activeFilters = count(array_filter([$f_class, $f_subject, $f_teacher, $f_cat !== '' ? 1 : 0, $f_q !== '' ? 1 : 0]));

$page_subtitle = $isTeacher
    ? 'Practice sheets, homework and tests you share with your classes.'
    : 'All worksheets uploaded by teaching staff.';
$page_actions = $isTeacher
    ? '<a href="' . url('/worksheets/form.php') . '" class="btn btn-primary"><i class="fas fa-plus me-2"></i>New Worksheet</a>'
    : '';

/** Build a URL for this page keeping the current filters but changing the status. */
$tabUrl = function (string $status) {
    $q = $_GET;
    unset($q['page']);
    if ($status === '') { unset($q['status']); } else { $q['status'] = $status; }
    return url('/worksheets/index.php') . ($q ? '?' . http_build_query($q) : '');
};

// Category tint for the badge chips.
$catTint = [
    'practice'       => 'soft-primary',
    'homework'       => 'soft-warning',
    'revision'       => 'soft-info',
    'class_test'     => 'soft-danger',
    'unit_test'      => 'soft-danger',
    'project'        => 'soft-violet',
    'assignment'     => 'soft-success',
    'activity_sheet' => 'soft-muted',
];

require __DIR__ . '/../includes/header.php';
?>

<!-- Status tabs ---------------------------------------------------------- -->
<div class="d-flex flex-wrap gap-2 mb-3">
    <?php
    $tabs = ['' => 'All', 'draft' => 'Draft', 'submitted' => 'Submitted', 'published' => 'Published', 'rejected' => 'Rejected', 'archived' => 'Archived'];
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
    <div class="card-header" role="button" data-mdb-collapse-init data-mdb-toggle="collapse" data-mdb-target="#wsFilters" aria-expanded="true">
        <span><span class="head-ico soft-muted"><i class="fas fa-sliders"></i></span>Filters
            <?php if ($activeFilters): ?><span class="badge bg-primary ms-1"><?= $activeFilters ?> active</span><?php endif; ?>
        </span>
        <?php if ($activeFilters || $f_status): ?>
            <a href="<?= url('/worksheets/index.php') ?>" class="small"><i class="fas fa-rotate-left me-1"></i>Reset</a>
        <?php endif; ?>
    </div>
    <div class="collapse show" id="wsFilters">
        <div class="card-body">
            <form method="get" class="row g-2 align-items-end">
                <input type="hidden" name="status" value="<?= e($f_status) ?>">
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label">Category</label>
                    <select name="category" class="form-select form-select-sm">
                        <option value="">All categories</option>
                        <?php foreach ($cats as $c): ?>
                            <option value="<?= $c ?>" <?= $f_cat === $c ? 'selected' : '' ?>><?= e(category_label($c)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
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
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label">Search</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-magnifying-glass"></i></span>
                        <input type="text" name="q" class="form-control form-control-sm" placeholder="Title, topic or chapter" value="<?= e($f_q) ?>">
                    </div>
                </div>
                <div class="col-12 col-xl-auto d-flex gap-2">
                    <button class="btn btn-sm btn-primary"><i class="fas fa-filter me-1"></i>Apply</button>
                    <a href="<?= url('/worksheets/index.php') ?>" class="btn btn-sm btn-light">Reset</a>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Results -------------------------------------------------------------- -->
<div class="card">
    <div class="card-header">
        <span><span class="head-ico soft-success"><i class="fas fa-file-lines"></i></span>Worksheets</span>
        <span class="text-muted small fw-normal"><?= $total ?> record<?= $total === 1 ? '' : 's' ?></span>
    </div>
    <div class="card-body p-0">
        <?php if (!$list): ?>
            <div class="empty-state">
                <i class="fas fa-file-circle-question"></i>
                <p class="mb-3">No worksheets match these filters.</p>
                <?php if ($isTeacher): ?>
                    <a href="<?= url('/worksheets/form.php') ?>" class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i>Upload your first worksheet</a>
                <?php else: ?>
                    <a href="<?= url('/worksheets/index.php') ?>" class="btn btn-sm btn-light">Clear filters</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Worksheet</th>
                            <?php if (!$isTeacher): ?><th>Teacher</th><?php endif; ?>
                            <th>Class</th><th>Subject</th><th>Category</th><th>Downloads</th><th>Status</th><th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($list as $ws): ?>
                            <?php
                                $wsOwner = $isTeacher && (int)$ws['teacher_id'] === $teacherId;
                                $canDownload = (int)$ws['first_file_id'] && ($ws['status'] === 'published' || $isAdmin || $wsOwner);
                                $canManage = $isAdmin || $wsOwner;
                            ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/worksheets/view.php?id=' . $ws['id']) ?>" class="fw-semibold"><?= e(mb_strimwidth($ws['worksheet_title'], 0, 40, '…')) ?></a>
                                    <div class="text-muted small">
                                        <?= e($ws['chapter'] ? $ws['chapter'] . ' / ' : '') ?><?= e(mb_strimwidth($ws['topic'] ?? '', 0, 30, '…')) ?>
                                        <?php if ((int)$ws['file_count'] > 1): ?>
                                            <span class="ms-1"><i class="fas fa-paperclip"></i> <?= (int)$ws['file_count'] ?> files</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <?php if (!$isTeacher): ?><td><?= e($ws['teacher_name']) ?></td><?php endif; ?>
                                <td><span class="badge bg-secondary"><?= e($ws['class_name'] . '-' . $ws['section_name']) ?></span></td>
                                <td><?= e($ws['subject_name']) ?></td>
                                <td><span class="badge <?= e($catTint[$ws['category']] ?? 'soft-muted') ?>"><?= e(category_label($ws['category'])) ?></span></td>
                                <td class="text-muted"><i class="fas fa-download me-1"></i><?= (int)$ws['downloads_count'] ?></td>
                                <td><?= status_badge($ws['status']) ?></td>
                                <td class="text-end fc-nowrap">
                                    <a href="<?= url('/worksheets/view.php?id=' . $ws['id']) ?>" class="btn btn-sm btn-outline-primary btn-icon" title="View"><i class="fas fa-eye"></i></a>
                                    <?php if ($canManage): ?>
                                        <a href="<?= url('/worksheets/form.php?id=' . $ws['id']) ?>" class="btn btn-sm btn-outline-warning btn-icon" title="Edit"><i class="fas fa-pen"></i></a>
                                    <?php endif; ?>
                                    <?php if ((int)$ws['first_file_id']): ?>
                                        <?php if ($canDownload): ?>
                                            <a href="<?= url('/worksheets/download.php?id=' . $ws['id'] . '&file=' . (int)$ws['first_file_id']) ?>" class="btn btn-sm btn-outline-success btn-icon" title="Download"><i class="fas fa-download"></i></a>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-outline-secondary btn-icon" disabled title="Not available for download"><i class="fas fa-download"></i></button>
                                        <?php endif; ?>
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
