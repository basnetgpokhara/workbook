<?php
/**
 * Worksheet detail view + approval workflow.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$isTeacher = $me['role_slug'] === 'teacher';
$isAdmin = in_array($me['role_slug'], ['super_admin', 'admin'], true);

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare(
    "SELECT ws.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name,
            ay.name AS academic_year, u.name AS teacher_name, t.user_id AS teacher_user_id
     FROM worksheets ws
     JOIN classes c ON c.id = ws.class_id
     JOIN sections s ON s.id = ws.section_id
     JOIN subjects sub ON sub.id = ws.subject_id
     JOIN academic_years ay ON ay.id = ws.academic_year_id
     JOIN teachers t ON t.id = ws.teacher_id
     JOIN users u ON u.id = t.user_id
     WHERE ws.id = ?"
);
$st->execute([$id]);
$ws = $st->fetch();

if (!$ws) {
    flash_set('error', 'Worksheet not found.');
    redirect('/worksheets/index.php');
}

$isOwner = $isTeacher && (int)$ws['teacher_user_id'] === (int)$me['id'];
if (!$isOwner && !$isAdmin) {
    flash_set('error', 'You cannot view another teacher\'s worksheet.');
    redirect('/worksheets/index.php');
}

$files = db()->prepare("SELECT * FROM worksheet_files WHERE worksheet_id = ? ORDER BY id");
$files->execute([$id]);
$files = $files->fetchAll();

// ---- POST actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'submit' && $isOwner && in_array($ws['status'], ['draft', 'rejected'], true)) {
        db()->prepare("UPDATE worksheets SET status = 'submitted', admin_remark = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE id = ?")->execute([$id]);
        log_activity('submit', 'worksheets', 'Worksheet #' . $id . ' submitted for approval');
        flash_set('success', 'Worksheet submitted for approval.');
    }

    if (($action === 'approve' || $action === 'reject') && $isAdmin && $ws['status'] === 'submitted') {
        $remark = trim($_POST['admin_remark'] ?? '');
        if ($action === 'reject' && $remark === '') {
            flash_set('error', 'A remark is required when rejecting a worksheet.');
            redirect('/worksheets/view.php?id=' . $id);
        }
        $newStatus = $action === 'approve' ? 'published' : 'rejected';
        db()->prepare("UPDATE worksheets SET status = ?, admin_remark = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?")
           ->execute([$newStatus, $remark ?: null, $me['id'], $id]);
        log_activity($action, 'worksheets', 'Worksheet #' . $id . ' was ' . ($newStatus === 'published' ? 'published' : 'rejected'));
        notify_user((int)$ws['teacher_user_id'], 'Worksheet ' . ucfirst($newStatus),
            'Your worksheet "' . $ws['worksheet_title'] . '" was ' . $newStatus . '. ' . ($remark ? 'Remark: ' . $remark : ''),
            'worksheet_' . $newStatus);
        flash_set('success', 'Worksheet ' . $newStatus . '. The teacher has been notified.');
    }

    if ($action === 'archive' && $isAdmin && $ws['status'] === 'published') {
        db()->prepare("UPDATE worksheets SET status = 'archived' WHERE id = ?")->execute([$id]);
        log_activity('archive', 'worksheets', 'Worksheet #' . $id . ' archived');
        flash_set('info', 'Worksheet archived.');
    }

    if ($action === 'restore' && $isAdmin && $ws['status'] === 'archived') {
        db()->prepare("UPDATE worksheets SET status = 'published' WHERE id = ?")->execute([$id]);
        log_activity('restore', 'worksheets', 'Worksheet #' . $id . ' restored');
        flash_set('success', 'Worksheet restored to published.');
    }

    if ($action === 'delete_file') {
        $fileId = (int)($_POST['file_id'] ?? 0);
        $canDelete = $isAdmin || ($isOwner && in_array($ws['status'], ['draft', 'rejected'], true));
        if ($canDelete) {
            $st = db()->prepare("SELECT file_path FROM worksheet_files WHERE id = ? AND worksheet_id = ?");
            $st->execute([$fileId, $id]);
            $path = $st->fetchColumn();
            if ($path) {
                @unlink(WORKSHEET_UPLOAD_DIR . '/' . basename($path));
                db()->prepare("DELETE FROM worksheet_files WHERE id = ?")->execute([$fileId]);
                flash_set('success', 'File removed.');
            }
        }
    }

    if ($action === 'delete') {
        $canDelete = $isAdmin || $isOwner;
        if ($canDelete) {
            foreach ($files as $f) {
                @unlink(WORKSHEET_UPLOAD_DIR . '/' . basename($f['file_path']));
            }
            db()->prepare("DELETE FROM worksheets WHERE id = ?")->execute([$id]);
            log_activity('delete', 'worksheets', 'Deleted worksheet #' . $id);
            flash_set('success', 'Worksheet deleted successfully.');
            redirect('/worksheets/index.php');
        }
        flash_set('error', 'You do not have permission to delete this worksheet.');
    }

    redirect('/worksheets/view.php?id=' . $id);
}

$page_title = 'Worksheet Detail';
$active = 'worksheets';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <a href="<?= url('/worksheets/index.php') ?>" class="btn btn-sm btn-light mb-1"><i class="fas fa-arrow-left me-1"></i>Back</a>
        <?= status_badge($ws['status']) ?>
    </div>
    <div class="d-flex gap-2">
        <?php
            $canEditWs = $isAdmin || $isOwner;
            $canDeleteWs = $isAdmin || $isOwner;
            ?>
            <?php if ($canEditWs): ?>
                <a href="<?= url('/worksheets/form.php?id=' . $ws['id']) ?>" class="btn btn-warning btn-sm"><i class="fas fa-pen me-1"></i>Edit</a>
            <?php endif; ?>
            <?php if ($isOwner && in_array($ws['status'], ['draft', 'rejected'], true)): ?>
                <form method="post" class="d-inline" data-confirm="Submit this worksheet for approval?">
                    <?= csrf_field() ?><input type="hidden" name="action" value="submit">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane me-1"></i>Submit</button>
                </form>
            <?php endif; ?>
            <?php if ($canDeleteWs): ?>
                <form method="post" class="d-inline" data-confirm="Delete this worksheet and its files?">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$ws['id'] ?>">
                    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fas fa-trash me-1"></i>Delete</button>
                </form>
            <?php endif; ?>
        <?php if ($isAdmin && $ws['status'] === 'submitted'): ?>
            <form method="post" class="d-inline">
                <?= csrf_field() ?><input type="hidden" name="action" value="approve">
                <button type="submit" class="btn btn-success btn-sm" data-confirm="Publish this worksheet?"><i class="fas fa-check me-1"></i>Approve &amp; Publish</button>
            </form>
            <button type="button" class="btn btn-danger btn-sm" data-mdb-toggle="modal" data-mdb-target="#rejectModal"><i class="fas fa-xmark me-1"></i>Reject</button>
        <?php endif; ?>
        <?php if ($isAdmin && $ws['status'] === 'published'): ?>
            <form method="post" class="d-inline" data-confirm="Archive this worksheet?">
                <?= csrf_field() ?><input type="hidden" name="action" value="archive">
                <button type="submit" class="btn btn-outline-dark btn-sm"><i class="fas fa-box-archive me-1"></i>Archive</button>
            </form>
        <?php endif; ?>
        <?php if ($isAdmin && $ws['status'] === 'archived'): ?>
            <form method="post" class="d-inline" data-confirm="Restore this worksheet?">
                <?= csrf_field() ?><input type="hidden" name="action" value="restore">
                <button type="submit" class="btn btn-outline-success btn-sm"><i class="fas fa-rotate-left me-1"></i>Restore</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
            <div>
                <h4 class="mb-1"><?= e($ws['worksheet_title']) ?></h4>
                <div class="text-muted small">
                    <?php if ($ws['chapter']): ?><span class="me-3"><i class="fas fa-book me-1"></i><?= e($ws['chapter']) ?></span><?php endif; ?>
                    <?php if ($ws['topic']): ?><span><i class="fas fa-tag me-1"></i><?= e($ws['topic']) ?></span><?php endif; ?>
                </div>
            </div>
            <div class="text-end">
                <span class="badge bg-light text-dark border"><?= e(category_label($ws['category'])) ?></span>
                <?= difficulty_badge($ws['difficulty']) ?>
            </div>
        </div>
        <div class="row g-3 small">
            <div class="col-md-3"><div class="text-muted">Teacher</div><div class="fw-semibold"><?= e($ws['teacher_name']) ?></div></div>
            <div class="col-md-3"><div class="text-muted">Class / Section</div><div class="fw-semibold"><?= e($ws['class_name'] . ' - ' . $ws['section_name']) ?></div></div>
            <div class="col-md-2"><div class="text-muted">Subject</div><div class="fw-semibold"><?= e($ws['subject_name']) ?></div></div>
            <div class="col-md-2"><div class="text-muted">Marks / Duration</div><div class="fw-semibold"><?= (int)$ws['marks'] ?> / <?= e($ws['duration'] ?: '-') ?></div></div>
            <div class="col-md-2"><div class="text-muted">Downloads</div><div class="fw-semibold"><i class="fas fa-download me-1 text-muted"></i><?= (int)$ws['downloads_count'] ?></div></div>
        </div>
        <div class="text-muted small mt-2">
            Publish: <?= format_date($ws['publish_date']) ?> &nbsp;•&nbsp; Expiry: <?= format_date($ws['expiry_date']) ?> &nbsp;•&nbsp; Academic Year: <?= e($ws['academic_year']) ?>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-white fw-semibold"><i class="fas fa-align-left me-2 text-primary"></i>Description</div>
            <div class="card-body"><?= nl2br(e($ws['description'] ?: 'No description.')) ?></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-white fw-semibold"><i class="fas fa-list me-2 text-primary"></i>Instructions</div>
            <div class="card-body"><?= nl2br(e($ws['instructions'] ?: 'No instructions.')) ?></div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header bg-white fw-semibold"><i class="fas fa-paperclip me-2 text-primary"></i>Files (<?= count($files) ?>)</div>
    <div class="card-body">
        <?php if (!$files): ?>
            <p class="text-muted small mb-0">No files uploaded.</p>
        <?php else: ?>
            <div class="list-group">
                <?php foreach ($files as $f): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <span>
                            <i class="fas fa-file me-2 text-muted"></i><?= e($f['file_name']) ?>
                            <span class="text-muted small ms-2">(<?= file_size_human($f['file_size']) ?>)</span>
                        </span>
                        <div class="d-flex gap-2">
                            <a href="<?= url('/worksheets/download.php?id=' . $ws['id'] . '&file=' . $f['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-download me-1"></i>Download</a>
                            <?php if ($isAdmin || ($isOwner && in_array($ws['status'], ['draft', 'rejected'], true))): ?>
                                <form method="post" class="d-inline" data-confirm="Delete this file?">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="delete_file"><input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($ws['answer_key'] && ($isOwner || $isAdmin)): ?>
            <div class="mt-3">
                <a href="<?= url('/worksheets/download.php?id=' . $ws['id'] . '&key=1') ?>" class="btn btn-sm btn-outline-success"><i class="fas fa-key me-1"></i>Download Answer Key</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($ws['admin_remark']): ?>
    <div class="card mb-3 border-start border-4 <?= $ws['status'] === 'rejected' ? 'border-danger' : 'border-success' ?>">
        <div class="card-body">
            <div class="fw-semibold small text-uppercase text-muted mb-1">Admin Remark (<?= format_datetime($ws['reviewed_at']) ?>)</div>
            <div class="text-dark"><?= nl2br(e($ws['admin_remark'])) ?></div>
        </div>
    </div>
<?php endif; ?>

<!-- Reject modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reject">
                <div class="modal-header">
                    <h5 class="modal-title">Reject Worksheet</h5>
                    <button type="button" class="btn-close" data-mdb-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label small fw-semibold">Reason / Remark *</label>
                    <textarea name="admin_remark" class="form-control" rows="3" required placeholder="Explain why this worksheet is rejected..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-mdb-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject Worksheet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
