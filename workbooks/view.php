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

$page_title = 'Lesson Plan';
$active = 'workbooks';

$canEditWb   = $isAdmin || $isOwner;
$canDeleteWb = $isAdmin || $isOwner;

require __DIR__ . '/../includes/header.php';
?>

<!-- Action bar ----------------------------------------------------------- -->
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
        <a href="<?= url('/workbooks/index.php') ?>" class="btn btn-sm btn-light"><i class="fas fa-arrow-left me-1"></i>Back</a>
        <?= status_badge($wb['status']) ?>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= url('/workbooks/print.php?id=' . $wb['id']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fas fa-print me-1"></i>Print / PDF</a>
        <?php if ($canEditWb): ?>
            <a href="<?= url('/workbooks/form.php?id=' . $wb['id']) ?>" class="btn btn-sm btn-outline-warning"><i class="fas fa-pen me-1"></i>Edit</a>
        <?php endif; ?>
        <?php if ($isOwner && in_array($wb['status'], ['draft', 'rejected'], true)): ?>
            <form method="post" class="d-inline" data-confirm="Submit this lesson plan for approval?">
                <?= csrf_field() ?><input type="hidden" name="action" value="submit">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-paper-plane me-1"></i>Submit for approval</button>
            </form>
        <?php endif; ?>
        <?php if ($isAdmin && $wb['status'] === 'submitted'): ?>
            <form method="post" class="d-inline">
                <?= csrf_field() ?><input type="hidden" name="action" value="approve">
                <button type="submit" class="btn btn-sm btn-success" data-confirm="Approve this workbook?"><i class="fas fa-check me-1"></i>Approve</button>
            </form>
            <button type="button" class="btn btn-sm btn-danger" data-mdb-toggle="modal" data-mdb-target="#rejectModal"><i class="fas fa-xmark me-1"></i>Reject</button>
        <?php endif; ?>
        <?php if ($canDeleteWb): ?>
            <form method="post" class="d-inline" data-confirm="Delete this workbook? This cannot be undone.">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$wb['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger btn-icon" title="Delete"><i class="fas fa-trash"></i></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <!-- Main column -->
    <div class="col-lg-8">
        <!-- Lesson header -->
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h4 fw-bold mb-2"><?= e($wb['lesson_title']) ?></h2>
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($wb['period']): ?><span class="chip"><i class="fas fa-clock"></i><?= e($wb['period']) ?></span><?php endif; ?>
                    <?php if ($wb['chapter']): ?><span class="chip"><i class="fas fa-book"></i><?= e($wb['chapter']) ?></span><?php endif; ?>
                    <?php if ($wb['topic']): ?><span class="chip"><i class="fas fa-tag"></i><?= e($wb['topic']) ?></span><?php endif; ?>
                    <span class="chip"><i class="fas fa-calendar-day"></i><?= format_date($wb['lesson_date']) ?></span>
                </div>
            </div>
        </div>

        <?php
        $sections = [
            'Study Materials Used' => ['fa-boxes-stacked', $wb['study_material']],
            'Learning Objectives'  => ['fa-bullseye',      $wb['learning_objectives']],
            'Teaching Methodology' => ['fa-lightbulb',     $wb['teaching_method']],
            'Teaching Activities'  => ['fa-person-chalkboard', $wb['teaching_activity']],
            'Student Activities'   => ['fa-children',      $wb['student_activity']],
            'Assessment Method'    => ['fa-clipboard-check', $wb['assessment']],
            'Homework'             => ['fa-house-laptop',  $wb['homework']],
            'Remarks'              => ['fa-comment-dots',  $wb['remarks']],
            'Next Lesson Plan'     => ['fa-forward',       $wb['next_lesson_plan']],
        ];
        $filled = array_filter($sections, fn($s) => $s[1] !== '' && $s[1] !== null);
        ?>
        <div class="card mb-3">
            <div class="card-header">
                <span><span class="head-ico soft-primary"><i class="fas fa-list-check"></i></span>Lesson Plan Details</span>
                <span class="text-muted small fw-normal"><?= count($filled) ?> of <?= count($sections) ?> sections filled</span>
            </div>
            <div class="card-body">
                <?php if (!$filled): ?>
                    <div class="empty-state"><i class="fas fa-file-pen"></i><p>No lesson details have been filled in yet.</p></div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($filled as $title => [$icon, $value]): ?>
                            <div class="col-md-6">
                                <div class="h-100 p-3 rounded-3" style="background:var(--surface-2); border:1px solid var(--border);">
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <span class="head-ico soft-primary"><i class="fas <?= $icon ?>"></i></span>
                                        <span class="fw-semibold small text-uppercase" style="letter-spacing:.05em;"><?= e($title) ?></span>
                                    </div>
                                    <div style="font-size:.875rem;"><?= nl2br(e($value)) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($wb['admin_remark']): ?>
            <?php $rejected = $wb['status'] === 'rejected'; ?>
            <div class="card mb-3" style="border-left:4px solid <?= $rejected ? 'var(--accent-rose)' : 'var(--accent-green)' ?>;">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="head-ico <?= $rejected ? 'soft-danger' : 'soft-success' ?>">
                            <i class="fas <?= $rejected ? 'fa-circle-xmark' : 'fa-circle-check' ?>"></i>
                        </span>
                        <span class="fw-semibold small text-uppercase" style="letter-spacing:.05em;">
                            Admin <?= $rejected ? 'rejection' : 'remark' ?>
                        </span>
                        <span class="text-muted small ms-auto"><?= format_datetime($wb['reviewed_at']) ?></span>
                    </div>
                    <div style="font-size:.9rem;"><?= nl2br(e($wb['admin_remark'])) ?></div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Sidebar -->
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header"><span><span class="head-ico soft-muted"><i class="fas fa-circle-info"></i></span>Details</span></div>
            <div class="card-body">
                <?php
                $meta = [
                    ['fa-chalkboard-user', 'Teacher',       $wb['teacher_name']],
                    ['fa-school',          'Class / Section', $wb['class_name'] . ' - ' . $wb['section_name']],
                    ['fa-book',            'Subject',       $wb['subject_name']],
                    ['fa-calendar-day',    'Lesson date',   format_date($wb['lesson_date'])],
                    ['fa-calendar-days',   'Academic year', $wb['academic_year']],
                ];
                foreach ($meta as [$icon, $label, $value]):
                ?>
                    <div class="d-flex align-items-center gap-3 py-2" style="border-bottom:1px solid var(--border);">
                        <span class="head-ico soft-muted"><i class="fas <?= $icon ?>"></i></span>
                        <div class="min-w-0">
                            <div class="text-muted" style="font-size:.72rem; text-transform:uppercase; letter-spacing:.06em;"><?= e($label) ?></div>
                            <div class="fw-semibold" style="font-size:.875rem;"><?= e($value) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="text-muted small pt-3">
                    <div>Created <?= format_datetime($wb['created_at']) ?></div>
                    <div>Updated <?= format_datetime($wb['updated_at']) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Reject modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reject">
                <div class="modal-header">
                    <h5 class="modal-title" id="rejectModalLabel">Reject lesson plan</h5>
                    <button type="button" class="btn-close" data-mdb-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label">Reason / remark *</label>
                    <textarea name="admin_remark" class="form-control" rows="3" placeholder="Explain why this lesson plan is rejected…" required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-mdb-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject lesson plan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
