<?php
/**
 * Teacher Assignment Management: assign a teacher to class + section + subject + year.
 * Teachers only see subjects they are assigned.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['super_admin', 'admin']);
require_permission('manage_assignments');

$page_title = 'Assignments';
$active = 'assignments';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $teacher   = (int)($_POST['teacher_id'] ?? 0);
        $year      = (int)($_POST['academic_year_id'] ?? 0);
        $class     = (int)($_POST['class_id'] ?? 0);
        $section   = (int)($_POST['section_id'] ?? 0);
        $subject   = (int)($_POST['subject_id'] ?? 0);
        $status    = $_POST['status'] === 'inactive' ? 'inactive' : 'active';
        if ($teacher && $year && $class && $section && $subject) {
            try {
                db()->prepare(
                    "INSERT INTO teacher_assignments (teacher_id, academic_year_id, class_id, section_id, subject_id, status)
                     VALUES (?, ?, ?, ?, ?, ?)"
                )->execute([$teacher, $year, $class, $section, $subject, $status]);
                log_activity('assign', 'assignments', "Assigned teacher #{$teacher} to class #{$class}-#{$section} subject #{$subject} year #{$year}");

                // Notify the teacher about the new assignment
                $tSt = db()->prepare("SELECT user_id FROM teachers WHERE id = ?");
                $tSt->execute([$teacher]);
                $uid = $tSt->fetchColumn();
                if ($uid) {
                    $cSt = db()->prepare("SELECT c.name, s.name, sub.name FROM classes c, sections s, subjects sub WHERE c.id=? AND s.id=? AND sub.id=?");
                    $cSt->execute([$class, $section, $subject]);
                    $info = $cSt->fetch();
                    notify_user((int)$uid, 'New Assignment', 'You have been assigned to ' . $info['name'] . '-' . $info[1] . ' / ' . $info[2], 'assignment');
                }
                flash_set('success', 'Assignment created successfully.');
            } catch (Throwable $e) {
                flash_set('error', 'Could not create assignment (it may already exist).');
            }
        } else {
            flash_set('error', 'Please select a teacher, year, class, section and subject.');
        }
        redirect('/assignments/index.php');
    }

    if ($action === 'update') {
        $id        = (int)($_POST['id'] ?? 0);
        $teacher   = (int)($_POST['teacher_id'] ?? 0);
        $year      = (int)($_POST['academic_year_id'] ?? 0);
        $class     = (int)($_POST['class_id'] ?? 0);
        $section   = (int)($_POST['section_id'] ?? 0);
        $subject   = (int)($_POST['subject_id'] ?? 0);
        $status    = $_POST['status'] === 'inactive' ? 'inactive' : 'active';
        if ($id && $teacher && $year && $class && $section && $subject) {
            // Must not collide with another existing assignment (unique key).
            $dup = db()->prepare(
                "SELECT COUNT(*) FROM teacher_assignments
                 WHERE teacher_id=? AND academic_year_id=? AND class_id=? AND section_id=? AND subject_id=? AND id<>?"
            );
            $dup->execute([$teacher, $year, $class, $section, $subject, $id]);
            if ((int)$dup->fetchColumn() > 0) {
                flash_set('error', 'That teacher already has this class / section / subject for that year.');
                redirect('/assignments/index.php?edit=' . $id);
            }
            try {
                db()->prepare(
                    "UPDATE teacher_assignments
                     SET teacher_id=?, academic_year_id=?, class_id=?, section_id=?, subject_id=?, status=?
                     WHERE id=?"
                )->execute([$teacher, $year, $class, $section, $subject, $status, $id]);
                log_activity('update', 'assignments', "Updated assignment #{$id} to teacher #{$teacher} / class #{$class}-#{$section} / subject #{$subject} / year #{$year}");

                // Notify the teacher about the updated assignment
                $tSt = db()->prepare("SELECT user_id FROM teachers WHERE id = ?");
                $tSt->execute([$teacher]);
                $uid = $tSt->fetchColumn();
                if ($uid) {
                    $cSt = db()->prepare("SELECT c.name, s.name, sub.name FROM classes c, sections s, subjects sub WHERE c.id=? AND s.id=? AND sub.id=?");
                    $cSt->execute([$class, $section, $subject]);
                    $info = $cSt->fetch();
                    notify_user((int)$uid, 'Assignment Updated', 'Your assignment has been updated to ' . $info['name'] . '-' . $info[1] . ' / ' . $info[2], 'assignment');
                }
                flash_set('success', 'Assignment updated successfully.');
            } catch (Throwable $e) {
                flash_set('error', 'Could not update assignment.');
            }
        } else {
            flash_set('error', 'Please select a teacher, year, class, section and subject.');
        }
        redirect('/assignments/index.php' . ($id ? '?edit=' . $id : ''));
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare("UPDATE teacher_assignments SET status = IF(status='active','inactive','active') WHERE id = ?")->execute([$id]);
        flash_set('success', 'Assignment status updated.');
        redirect('/assignments/index.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare("DELETE FROM teacher_assignments WHERE id = ?")->execute([$id]);
        log_activity('unassign', 'assignments', "Removed assignment #{$id}");
        flash_set('success', 'Assignment removed.');
        redirect('/assignments/index.php');
    }
}

// Lists for the form
$teachers  = db()->query(
    "SELECT t.id, u.name FROM teachers t JOIN users u ON u.id = t.user_id WHERE u.status='active' ORDER BY u.name"
)->fetchAll();
$years     = db()->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll();
$classes   = db()->query("SELECT * FROM classes WHERE status='active' ORDER BY order_no")->fetchAll();
$sections  = db()->query("SELECT * FROM sections WHERE status='active' ORDER BY name")->fetchAll();
$subjects  = db()->query("SELECT * FROM subjects WHERE status='active' ORDER BY name")->fetchAll();

// Edit mode (pre-fill the form)
$editing = null;
if (isset($_GET['edit'])) {
    $st = db()->prepare("SELECT * FROM teacher_assignments WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    $editing = $st->fetch() ?: null;
}

// Filters
$f = [
    'teacher_id'       => (int)($_GET['teacher_id'] ?? 0),
    'academic_year_id' => (int)($_GET['academic_year_id'] ?? 0),
    'class_id'         => (int)($_GET['class_id'] ?? 0),
    'section_id'       => (int)($_GET['section_id'] ?? 0),
    'subject_id'       => (int)($_GET['subject_id'] ?? 0),
    'status'           => trim($_GET['status'] ?? ''),
];
$where  = [];
$params = [];
foreach ($f as $k => $v) {
    if ($k === 'status') {
        if ($v === 'active' || $v === 'inactive') {
            $where[]  = 'ta.status = ?';
            $params[] = $v;
        }
    } elseif ($v > 0) {
        $where[]  = 'ta.' . $k . ' = ?';
        $params[] = $v;
    }
}
$sql = "SELECT ta.*, u.name AS teacher_name, c.name AS class_name, s.name AS section_name,
               sub.name AS subject_name, ay.name AS academic_year, ay.is_active
        FROM teacher_assignments ta
        JOIN teachers t ON t.id = ta.teacher_id
        JOIN users u ON u.id = t.user_id
        JOIN classes c ON c.id = ta.class_id
        JOIN sections s ON s.id = ta.section_id
        JOIN subjects sub ON sub.id = ta.subject_id
        JOIN academic_years ay ON ay.id = ta.academic_year_id";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY u.name, ay.id DESC, c.order_no';
$st = db()->prepare($sql);
$st->execute($params);
$list = $st->fetchAll();
$hasFilter = (bool)$where;

require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-semibold"><i class="fas <?= $editing ? 'fa-pen' : 'fa-plus' ?> me-2 text-primary"></i><?= $editing ? 'Edit Assignment' : 'New Assignment' ?></div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                    <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Teacher *</label>
                        <select name="teacher_id" class="form-select" required>
                            <option value="">-- Select Teacher --</option>
                            <?php foreach ($teachers as $t): ?>
                                <option value="<?= (int)$t['id'] ?>" <?= ($editing && (int)$editing['teacher_id'] === (int)$t['id']) || $f['teacher_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Academic Year *</label>
                        <select name="academic_year_id" class="form-select" required>
                            <?php foreach ($years as $y): ?>
                                <option value="<?= (int)$y['id'] ?>" <?= $editing ? ((int)$editing['academic_year_id'] === (int)$y['id'] ? 'selected' : '') : ($y['is_active'] ? 'selected' : '') ?>><?= e($y['name']) ?> <?= $y['is_active'] ? '(current)' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-7 mb-3">
                            <label class="form-label small fw-semibold">Class *</label>
                            <select name="class_id" class="form-select" required>
                                <option value="">-- Class --</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>" <?= $editing && (int)$editing['class_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-5 mb-3">
                            <label class="form-label small fw-semibold">Section *</label>
                            <select name="section_id" class="form-select" required>
                                <option value="">-- Sec --</option>
                                <?php foreach ($sections as $s): ?>
                                    <option value="<?= (int)$s['id'] ?>" <?= $editing && (int)$editing['section_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Subject *</label>
                        <select name="subject_id" class="form-select" required>
                            <option value="">-- Select Subject --</option>
                            <?php foreach ($subjects as $sub): ?>
                                <option value="<?= (int)$sub['id'] ?>" <?= $editing && (int)$editing['subject_id'] === (int)$sub['id'] ? 'selected' : '' ?>><?= e($sub['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select">
                            <option value="active" <?= !$editing || $editing['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= $editing && $editing['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i><?= $editing ? 'Update Assignment' : 'Assign Teacher' ?></button>
                    <?php if ($editing): ?><a href="<?= url('/assignments/index.php') ?>" class="btn btn-light">Cancel</a><?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span><i class="fas fa-list-check me-2 text-primary"></i>Assignments (<?= count($list) ?>)</span>
                <?php if ($hasFilter): ?>
                    <a href="<?= url('/assignments/index.php') ?>" class="small"><i class="fas fa-xmark me-1"></i>Clear filters</a>
                <?php endif; ?>
            </div>
            <div class="card-body border-bottom">
                <form method="get" class="row g-2 align-items-end">
                    <div class="col-auto">
                        <label class="form-label small fw-semibold mb-1">Teacher</label>
                        <select name="teacher_id" class="form-select form-select-sm" style="min-width:160px;">
                            <option value="">All teachers</option>
                            <?php foreach ($teachers as $t): ?>
                                <option value="<?= (int)$t['id'] ?>" <?= $f['teacher_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <label class="form-label small fw-semibold mb-1">Year</label>
                        <select name="academic_year_id" class="form-select form-select-sm" style="min-width:150px;">
                            <option value="">All years</option>
                            <?php foreach ($years as $y): ?>
                                <option value="<?= (int)$y['id'] ?>" <?= $f['academic_year_id'] === (int)$y['id'] ? 'selected' : '' ?>><?= e($y['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <label class="form-label small fw-semibold mb-1">Class</label>
                        <select name="class_id" class="form-select form-select-sm">
                            <option value="">All classes</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= $f['class_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <label class="form-label small fw-semibold mb-1">Section</label>
                        <select name="section_id" class="form-select form-select-sm">
                            <option value="">All</option>
                            <?php foreach ($sections as $s): ?>
                                <option value="<?= (int)$s['id'] ?>" <?= $f['section_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <label class="form-label small fw-semibold mb-1">Subject</label>
                        <select name="subject_id" class="form-select form-select-sm" style="min-width:150px;">
                            <option value="">All subjects</option>
                            <?php foreach ($subjects as $sub): ?>
                                <option value="<?= (int)$sub['id'] ?>" <?= $f['subject_id'] === (int)$sub['id'] ? 'selected' : '' ?>><?= e($sub['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <label class="form-label small fw-semibold mb-1">Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All</option>
                            <option value="active" <?= $f['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= $f['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-sm btn-primary"><i class="fas fa-filter me-1"></i>Filter</button>
                    </div>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Teacher</th><th>Year</th><th>Class</th><th>Sec</th><th>Subject</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <?php if (!$list): ?>
                                <tr><td colspan="7" class="text-center text-muted py-4">No assignments yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($list as $row): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($row['teacher_name']) ?></td>
                                        <td><?= e($row['academic_year']) ?> <?= $row['is_active'] ? '<i class="fas fa-circle-check text-primary ms-1" title="Current year"></i>' : '' ?></td>
                                        <td><?= e($row['class_name']) ?></td>
                                        <td><?= e($row['section_name']) ?></td>
                                        <td><?= e($row['subject_name']) ?></td>
                                        <td><?= status_badge($row['status']) ?></td>
                                        <td class="text-end fc-nowrap">
                                            <a href="<?= url('/assignments/index.php?edit=' . $row['id']) ?>" class="btn btn-sm btn-outline-primary" title="Edit assignment"><i class="fas fa-pen"></i></a>
                                            <form method="post" class="d-inline" data-confirm="Toggle status?">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fas fa-toggle-on"></i></button>
                                            </form>
                                            <form method="post" class="d-inline" data-confirm="Remove this assignment?">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
