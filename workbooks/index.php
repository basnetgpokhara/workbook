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

require __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach (['draft'=>'Draft','submitted'=>'Submitted','approved'=>'Approved','rejected'=>'Rejected'] as $k=>$v): ?>
                        <option value="<?= $k ?>" <?= $f_status === $k ? 'selected' : '' ?>><?= $v ?></option>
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
                <label class="form-label small mb-1">From Date (BS)</label>
                <div class="nepali-date">
                    <div class="input-group">
                        <input type="text" class="form-control form-control-sm ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                        <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                    </div>
                    <input type="hidden" name="from_date" class="ndp-ad" value="<?= e($f_from) ?>">
                </div>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">To Date (BS)</label>
                <div class="nepali-date">
                    <div class="input-group">
                        <input type="text" class="form-control form-control-sm ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                        <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                    </div>
                    <input type="hidden" name="to_date" class="ndp-ad" value="<?= e($f_to) ?>">
                </div>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Keyword</label>
                <input type="text" name="q" class="form-control form-control-sm" placeholder="Title / topic / chapter" value="<?= e($f_q) ?>">
            </div>
            <div class="col-6 col-md-auto">
                <button class="btn btn-sm btn-primary"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="<?= url('/workbooks/index.php') ?>" class="btn btn-sm btn-light">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="fas fa-book-open me-2 text-primary"></i>Workbook — Lesson Plans (<?= $total ?>)</span>
        <div class="d-flex gap-2">
            <?php if ($total > 0): ?>
                <a href="<?= e($printUrl) ?>" target="_blank" class="btn btn-outline-secondary btn-sm" title="Print all lesson plans matching the current filters"><i class="fas fa-print me-1"></i>Print All (<?= $total ?>)</a>
            <?php endif; ?>
            <?php if ($isTeacher): ?>
                <a href="<?= url('/workbooks/form.php') ?>" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i>New Lesson Plan</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Lesson Title</th>
                        <?php if (!$isTeacher): ?><th>Teacher</th><?php endif; ?>
                        <th>Class</th><th>Subject</th><th>Date</th><th>Status</th><th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$list): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No lesson plans found. Adjust the filter or try a different keyword.</td></tr>
                    <?php else: ?>
                        <?php foreach ($list as $wb): ?>
                            <?php
                                $isOwner = $isTeacher && (int)$wb['teacher_id'] === $teacherId;
                                $canEdit = $isAdmin || $isOwner;
                            ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/workbooks/view.php?id=' . $wb['id']) ?>" class="text-decoration-none fw-semibold"><?= e(mb_strimwidth($wb['lesson_title'], 0, 45, '…')) ?></a>
                                    <div class="text-muted small"><?= e($wb['chapter'] ? $wb['chapter'] . ' / ' : '') ?><?= e(mb_strimwidth($wb['topic'] ?? '', 0, 30, '…')) ?></div>
                                </td>
                                <?php if (!$isTeacher): ?><td><?= e($wb['teacher_name']) ?></td><?php endif; ?>
                                <td><?= e($wb['class_name'] . '-' . $wb['section_name']) ?></td>
                                <td><?= e($wb['subject_name']) ?></td>
                                <td><?= format_date($wb['lesson_date']) ?></td>
                                <td><?= status_badge($wb['status']) ?></td>
                                <td class="text-end fc-nowrap">
                                    <a href="<?= url('/workbooks/view.php?id=' . $wb['id']) ?>" class="btn btn-sm btn-outline-primary" title="View"><i class="fas fa-eye"></i></a>
                                    <a href="<?= url('/workbooks/print.php?id=' . $wb['id']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Print / PDF"><i class="fas fa-print"></i></a>
                                    <?php if ($canEdit): ?>
                                        <a href="<?= url('/workbooks/form.php?id=' . $wb['id']) ?>" class="btn btn-sm btn-outline-warning" title="Edit"><i class="fas fa-pen"></i></a>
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
