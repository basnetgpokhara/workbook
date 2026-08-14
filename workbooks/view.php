<?php
/**
 * Workbook detail view + approval workflow (admin approves/rejects, teacher submits).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$isTeacher = $me['role_slug'] === 'teacher';
$isAdmin = in_array($me['role_slug'], ['super_admin', 'admin'], true);

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare(
    "SELECT w.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name,
            ay.name AS academic_year, u.name AS teacher_name, t.user_id AS teacher_user_id
     FROM workbooks w
     JOIN classes c ON c.id = w.class_id
     JOIN sections s ON s.id = w.section_id
     JOIN subjects sub ON sub.id = w.subject_id
     JOIN academic_years ay ON ay.id = w.academic_year_id
     JOIN teachers t ON t.id = w.teacher_id
     JOIN users u ON u.id = t.user_id
     WHERE w.id = ?"
);
$st->execute([$id]);
$wb = $st->fetch();

if (!$wb) {
    flash_set('error', 'Workbook not found.');
    redirect('/workbooks/index.php');
}

// Access control
$isOwner = $isTeacher && (int)$wb['teacher_user_id'] === (int)$me['id'];
if (!$isOwner && !$isAdmin) {
    flash_set('error', 'You cannot view another teacher\'s workbook.');
    redirect('/workbooks/index.php');
}

// ---- POST: submit / approve / reject ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'submit' && $isOwner && in_array($wb['status'], ['draft', 'rejected'], true)) {
        db()->prepare("UPDATE workbooks SET status = 'submitted', admin_remark = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE id = ?")->execute([$id]);
        log_activity('submit', 'workbooks', 'Workbook #' . $id . ' submitted for approval');
        flash_set('success', 'Workbook submitted for approval.');
    }

    if (($action === 'approve' || $action === 'reject') && $isAdmin && $wb['status'] === 'submitted') {
        $remark = trim($_POST['admin_remark'] ?? '');
        if ($action === 'reject' && $remark === '') {
            flash_set('error', 'A remark is required when rejecting a workbook.');
            redirect('/workbooks/view.php?id=' . $id);
        }
        $newStatus = $action === 'approve' ? 'approved' : 'rejected';
        db()->prepare("UPDATE workbooks SET status = ?, admin_remark = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?")
           ->execute([$newStatus, $remark ?: null, $me['id'], $id]);
        log_activity($action, 'workbooks', 'Workbook #' . $id . ' was ' . $newStatus . ' by ' . $me['name']);
        notify_user((int)$wb['teacher_user_id'], 'Workbook ' . ucfirst($newStatus),
            'Your lesson plan "' . $wb['lesson_title'] . '" was ' . $newStatus . '. ' . ($remark ? 'Remark: ' . $remark : ''),
            'workbook_' . $newStatus);
        flash_set($action === 'approve' ? 'success' : 'info', 'Workbook ' . $newStatus . '. The teacher has been notified.');
    }

    if ($action === 'delete') {
        $canDelete = $isAdmin || $isOwner;
        if ($canDelete) {
            db()->prepare("DELETE FROM workbooks WHERE id = ?")->execute([$id]);
            log_activity('delete', 'workbooks', 'Deleted workbook #' . $id);
            flash_set('success', 'Workbook deleted successfully.');
            redirect('/workbooks/index.php');
        }
        flash_set('error', 'You do not have permission to delete this workbook.');
    }

    redirect('/workbooks/view.php?id=' . $id);
}

$page_title = 'Workbook Detail';
$active = 'workbooks';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <a href="<?= url('/workbooks/index.php') ?>" class="btn btn-sm btn-light mb-1"><i class="fas fa-arrow-left me-1"></i>Back</a>
        <?= status_badge($wb['status']) ?>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/workbooks/print.php?id=' . $wb['id']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print me-1"></i>Print / PDF</a>
        <?php
            $canEditWb = $isAdmin || $isOwner;
            $canDeleteWb = $isAdmin || $isOwner;
            ?>
            <?php if ($canEditWb): ?>
                <a href="<?= url('/workbooks/form.php?id=' . $wb['id']) ?>" class="btn btn-warning btn-sm"><i class="fas fa-pen me-1"></i>Edit</a>
            <?php endif; ?>
            <?php if ($isOwner && in_array($wb['status'], ['draft', 'rejected'], true)): ?>
                <form method="post" class="d-inline" data-confirm="Submit this lesson plan for approval?">
                    <?= csrf_field() ?><input type="hidden" name="action" value="submit">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane me-1"></i>Submit</button>
                </form>
            <?php endif; ?>
            <?php if ($isAdmin && $wb['status'] === 'submitted'): ?>
                <form method="post" class="d-inline">
                    <?= csrf_field() ?><input type="hidden" name="action" value="approve">
                    <button type="submit" class="btn btn-success btn-sm" data-confirm="Approve this workbook?"><i class="fas fa-check me-1"></i>Approve</button>
                </form>
                <button type="button" class="btn btn-danger btn-sm" data-mdb-toggle="modal" data-mdb-target="#rejectModal"><i class="fas fa-xmark me-1"></i>Reject</button>
            <?php endif; ?>
            <?php if ($canDeleteWb): ?>
                <form method="post" class="d-inline" data-confirm="Delete this workbook?">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$wb['id'] ?>">
                    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fas fa-trash me-1"></i>Delete</button>
                </form>
            <?php endif; ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="row g-3 small">
            <div class="col-md-3"><div class="text-muted">Teacher</div><div class="fw-semibold"><?= e($wb['teacher_name']) ?></div></div>
            <div class="col-md-3"><div class="text-muted">Class / Section</div><div class="fw-semibold"><?= e($wb['class_name'] . ' - ' . $wb['section_name']) ?></div></div>
            <div class="col-md-2"><div class="text-muted">Subject</div><div class="fw-semibold"><?= e($wb['subject_name']) ?></div></div>
            <div class="col-md-2"><div class="text-muted">Lesson Date</div><div class="fw-semibold"><?= format_date($wb['lesson_date']) ?></div></div>
            <div class="col-md-2"><div class="text-muted">Academic Year</div><div class="fw-semibold"><?= e($wb['academic_year']) ?></div></div>
        </div>
        <hr>
        <h4 class="mb-1"><?= e($wb['lesson_title']) ?></h4>
        <div class="text-muted small mb-3">
            <?php if ($wb['period']): ?><span class="me-3"><i class="fas fa-clock me-1"></i><?= e($wb['period']) ?></span><?php endif; ?>
            <?php if ($wb['chapter']): ?><span class="me-3"><i class="fas fa-book me-1"></i><?= e($wb['chapter']) ?></span><?php endif; ?>
            <?php if ($wb['topic']): ?><span><i class="fas fa-tag me-1"></i><?= e($wb['topic']) ?></span><?php endif; ?>
        </div>
    </div>
</div>

<?php
$sections = [
    'Study Materials Used'     => $wb['study_material'],
    'Learning Objectives'      => $wb['learning_objectives'],
    'Teaching Methodology'     => $wb['teaching_method'],
    'Teaching Activities'      => $wb['teaching_activity'],
    'Student Activities'       => $wb['student_activity'],
    'Assessment Method'        => $wb['assessment'],
    'Homework'                 => $wb['homework'],
    'Remarks'                  => $wb['remarks'],
    'Next Lesson Plan'         => $wb['next_lesson_plan'],
];
?>
<div class="card mb-3">
    <div class="card-header bg-white fw-semibold"><i class="fas fa-list-check me-2 text-primary"></i>Lesson Plan Details</div>
    <div class="card-body">
        <?php foreach ($sections as $title => $value): ?>
            <?php if ($value !== '' && $value !== null): ?>
                <div class="mb-3">
                    <div class="fw-semibold text-primary small text-uppercase mb-1"><?= e($title) ?></div>
                    <div class="text-dark"><?= nl2br(e($value)) ?></div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($wb['admin_remark']): ?>
    <div class="card mb-3 border-start border-4 <?= $wb['status'] === 'rejected' ? 'border-danger' : 'border-success' ?>">
        <div class="card-body">
            <div class="fw-semibold small text-uppercase text-muted mb-1">Admin <?= $wb['status'] === 'rejected' ? 'Rejection' : 'Remark' ?> (<?= format_datetime($wb['reviewed_at']) ?>)</div>
            <div class="text-dark"><?= nl2br(e($wb['admin_remark'])) ?></div>
        </div>
    </div>
<?php endif; ?>

<div class="text-muted small mb-3">
    Created: <?= format_datetime($wb['created_at']) ?> &nbsp;•&nbsp; Updated: <?= format_datetime($wb['updated_at']) ?>
</div>

<!-- Reject modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reject">
                <div class="modal-header">
                    <h5 class="modal-title" id="rejectModalLabel">Reject Workbook</h5>
                    <button type="button" class="btn-close" data-mdb-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label small fw-semibold">Reason / Remark *</label>
                    <textarea name="admin_remark" class="form-control" rows="3" placeholder="Explain why this lesson plan is rejected..." required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-mdb-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject Workbook</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
