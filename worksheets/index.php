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

require __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach (['draft'=>'Draft','submitted'=>'Submitted','published'=>'Published','rejected'=>'Rejected','archived'=>'Archived'] as $k=>$v): ?>
                        <option value="<?= $k ?>" <?= $f_status === $k ? 'selected' : '' ?>><?= $v ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Category</label>
                <select name="category" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($cats as $c): ?>
                        <option value="<?= $c ?>" <?= $f_cat === $c ? 'selected' : '' ?>><?= e(category_label($c)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Class</label>
                <select name="class_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $f_class === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Subject</label>
                <select name="subject_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?= (int)$sub['id'] ?>" <?= $f_subject === (int)$sub['id'] ? 'selected' : '' ?>><?= e($sub['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (!$isTeacher): ?>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Teacher</label>
                    <select name="teacher_id" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($teachers as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= $f_teacher === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Keyword</label>
                <input type="text" name="q" class="form-control form-control-sm" placeholder="Title / topic / chapter" value="<?= e($f_q) ?>">
            </div>
            <div class="col-6 col-md-auto">
                <button class="btn btn-sm btn-primary"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="<?= url('/worksheets/index.php') ?>" class="btn btn-sm btn-light">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="fas fa-file-lines me-2 text-success"></i>Worksheets (<?= $total ?>)</span>
        <?php if ($isTeacher): ?>
            <a href="<?= url('/worksheets/form.php') ?>" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i>New Worksheet</a>
        <?php endif; ?>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Title</th>
                        <?php if (!$isTeacher): ?><th>Teacher</th><?php endif; ?>
                        <th>Class</th><th>Subject</th><th>Category</th><th>Downloads</th><th>Status</th><th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$list): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No worksheets found. Adjust the filter or try a different keyword.</td></tr>
                    <?php else: ?>
                        <?php foreach ($list as $ws): ?>
                            <?php
                                $wsOwner = $isTeacher && (int)$ws['teacher_id'] === $teacherId;
                                $canDownload = (int)$ws['first_file_id'] && ($ws['status'] === 'published' || $isAdmin || $wsOwner);
                                $canManage = $isAdmin || $wsOwner;
                            ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/worksheets/view.php?id=' . $ws['id']) ?>" class="text-decoration-none fw-semibold"><?= e(mb_strimwidth($ws['worksheet_title'], 0, 40, '…')) ?></a>
                                    <div class="text-muted small"><?= e($ws['chapter'] ? $ws['chapter'] . ' / ' : '') ?><?= e(mb_strimwidth($ws['topic'] ?? '', 0, 30, '…')) ?></div>
                                </td>
                                <?php if (!$isTeacher): ?><td><?= e($ws['teacher_name']) ?></td><?php endif; ?>
                                <td><?= e($ws['class_name'] . '-' . $ws['section_name']) ?></td>
                                <td><?= e($ws['subject_name']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= e(category_label($ws['category'])) ?></span></td>
                                <td><i class="fas fa-download me-1 text-muted"></i><?= (int)$ws['downloads_count'] ?></td>
                                <td><?= status_badge($ws['status']) ?></td>
                                <td class="text-end fc-nowrap">
                                    <a href="<?= url('/worksheets/view.php?id=' . $ws['id']) ?>" class="btn btn-sm btn-outline-primary" title="View"><i class="fas fa-eye"></i></a>
                                    <?php if ($canManage): ?>
                                        <a href="<?= url('/worksheets/form.php?id=' . $ws['id']) ?>" class="btn btn-sm btn-outline-warning" title="Edit"><i class="fas fa-pen"></i></a>
                                    <?php endif; ?>
                                    <?php if ((int)$ws['first_file_id']): ?>
                                        <?php if ($canDownload): ?>
                                            <a href="<?= url('/worksheets/download.php?id=' . $ws['id'] . '&file=' . (int)$ws['first_file_id']) ?>" class="btn btn-sm btn-outline-success" title="Download"><i class="fas fa-download"></i></a>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Not available for download"><i class="fas fa-download"></i></button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white py-3">
            <?= pagination_links($page, $totalPages) ?>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
