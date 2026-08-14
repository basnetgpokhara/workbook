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

$page_title = 'Worksheet';
$active = 'worksheets';

$canEditWs   = $isAdmin || $isOwner;
$canDeleteWs = $isAdmin || $isOwner;
$canDropFile = $isAdmin || ($isOwner && in_array($ws['status'], ['draft', 'rejected'], true));

/** Font Awesome icon for a file name. */
$fileIcon = function (string $name): string {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return match (true) {
        $ext === 'pdf' => 'fa-file-pdf',
        in_array($ext, ['doc', 'docx'], true) => 'fa-file-word',
        in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true) => 'fa-file-image',
        $ext === 'zip' => 'fa-file-zipper',
        $ext === 'txt' => 'fa-file-lines',
        default => 'fa-file',
    };
};

require __DIR__ . '/../includes/header.php';
?>

<!-- Action bar ----------------------------------------------------------- -->
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
        <a href="<?= url('/worksheets/index.php') ?>" class="btn btn-sm btn-light"><i class="fas fa-arrow-left me-1"></i>Back</a>
        <?= status_badge($ws['status']) ?>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canEditWs): ?>
            <a href="<?= url('/worksheets/form.php?id=' . $ws['id']) ?>" class="btn btn-sm btn-outline-warning"><i class="fas fa-pen me-1"></i>Edit</a>
        <?php endif; ?>
        <?php if ($isOwner && in_array($ws['status'], ['draft', 'rejected'], true)): ?>
            <form method="post" class="d-inline" data-confirm="Submit this worksheet for approval?">
                <?= csrf_field() ?><input type="hidden" name="action" value="submit">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-paper-plane me-1"></i>Submit for approval</button>
            </form>
        <?php endif; ?>
        <?php if ($isAdmin && $ws['status'] === 'submitted'): ?>
            <form method="post" class="d-inline">
                <?= csrf_field() ?><input type="hidden" name="action" value="approve">
                <button type="submit" class="btn btn-sm btn-success" data-confirm="Publish this worksheet?"><i class="fas fa-check me-1"></i>Approve &amp; publish</button>
            </form>
            <button type="button" class="btn btn-sm btn-danger" data-mdb-toggle="modal" data-mdb-target="#rejectModal"><i class="fas fa-xmark me-1"></i>Reject</button>
        <?php endif; ?>
        <?php if ($isAdmin && $ws['status'] === 'published'): ?>
            <form method="post" class="d-inline" data-confirm="Archive this worksheet?">
                <?= csrf_field() ?><input type="hidden" name="action" value="archive">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fas fa-box-archive me-1"></i>Archive</button>
            </form>
        <?php endif; ?>
        <?php if ($isAdmin && $ws['status'] === 'archived'): ?>
            <form method="post" class="d-inline" data-confirm="Restore this worksheet?">
                <?= csrf_field() ?><input type="hidden" name="action" value="restore">
                <button type="submit" class="btn btn-sm btn-outline-success"><i class="fas fa-rotate-left me-1"></i>Restore</button>
            </form>
        <?php endif; ?>
        <?php if ($canDeleteWs): ?>
            <form method="post" class="d-inline" data-confirm="Delete this worksheet and its files?">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$ws['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger btn-icon" title="Delete"><i class="fas fa-trash"></i></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <!-- Main column -->
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                    <h2 class="h4 fw-bold mb-0"><?= e($ws['worksheet_title']) ?></h2>
                    <div class="d-flex gap-2">
                        <span class="badge soft-primary"><?= e(category_label($ws['category'])) ?></span>
                        <?= difficulty_badge($ws['difficulty']) ?>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <?php if ($ws['chapter']): ?><span class="chip"><i class="fas fa-book"></i><?= e($ws['chapter']) ?></span><?php endif; ?>
                    <?php if ($ws['topic']): ?><span class="chip"><i class="fas fa-tag"></i><?= e($ws['topic']) ?></span><?php endif; ?>
                    <?php if ($ws['marks']): ?><span class="chip"><i class="fas fa-star"></i><?= (int)$ws['marks'] ?> marks</span><?php endif; ?>
                    <?php if ($ws['duration']): ?><span class="chip"><i class="fas fa-hourglass-half"></i><?= e($ws['duration']) ?></span><?php endif; ?>
                    <span class="chip"><i class="fas fa-download"></i><?= (int)$ws['downloads_count'] ?> downloads</span>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header"><span><span class="head-ico soft-primary"><i class="fas fa-align-left"></i></span>Description</span></div>
                    <div class="card-body" style="font-size:.875rem;">
                        <?= $ws['description'] ? nl2br(e($ws['description'])) : '<span class="text-muted">No description provided.</span>' ?>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header"><span><span class="head-ico soft-info"><i class="fas fa-list-ol"></i></span>Instructions</span></div>
                    <div class="card-body" style="font-size:.875rem;">
                        <?= $ws['instructions'] ? nl2br(e($ws['instructions'])) : '<span class="text-muted">No instructions provided.</span>' ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Files -->
        <div class="card mb-3">
            <div class="card-header">
                <span><span class="head-ico soft-violet"><i class="fas fa-paperclip"></i></span>Attachments</span>
                <span class="text-muted small fw-normal"><?= count($files) ?> file<?= count($files) === 1 ? '' : 's' ?></span>
            </div>
            <div class="card-body">
                <?php if (!$files): ?>
                    <div class="empty-state"><i class="fas fa-folder-open"></i><p>No files uploaded for this worksheet.</p></div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($files as $f): ?>
                            <div class="d-flex justify-content-between align-items-center gap-3 p-2 rounded-3"
                                 style="background:var(--surface-2); border:1px solid var(--border);">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="head-ico soft-muted"><i class="fas <?= $fileIcon($f['file_name']) ?>"></i></span>
                                    <div class="min-w-0">
                                        <div class="fw-semibold text-truncate" style="font-size:.85rem;"><?= e($f['file_name']) ?></div>
                                        <div class="text-muted" style="font-size:.72rem;"><?= file_size_human($f['file_size']) ?></div>
                                    </div>
                                </div>
                                <div class="d-flex gap-2">
                                    <a href="<?= url('/worksheets/download.php?id=' . $ws['id'] . '&file=' . $f['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-download me-1"></i>Download</a>
                                    <?php if ($canDropFile): ?>
                                        <form method="post" class="d-inline" data-confirm="Delete this file?">
                                            <?= csrf_field() ?><input type="hidden" name="action" value="delete_file"><input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger btn-icon" title="Delete file"><i class="fas fa-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($ws['answer_key'] && ($isOwner || $isAdmin)): ?>
                    <div class="mt-3">
                        <a href="<?= url('/worksheets/download.php?id=' . $ws['id'] . '&key=1') ?>" class="btn btn-sm btn-outline-success"><i class="fas fa-key me-1"></i>Download answer key</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($ws['admin_remark']): ?>
            <?php $rejected = $ws['status'] === 'rejected'; ?>
            <div class="card mb-3" style="border-left:4px solid <?= $rejected ? 'var(--accent-rose)' : 'var(--accent-green)' ?>;">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="head-ico <?= $rejected ? 'soft-danger' : 'soft-success' ?>">
                            <i class="fas <?= $rejected ? 'fa-circle-xmark' : 'fa-circle-check' ?>"></i>
                        </span>
                        <span class="fw-semibold small text-uppercase" style="letter-spacing:.05em;">Admin remark</span>
                        <span class="text-muted small ms-auto"><?= format_datetime($ws['reviewed_at']) ?></span>
                    </div>
                    <div style="font-size:.9rem;"><?= nl2br(e($ws['admin_remark'])) ?></div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Sidebar -->
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><span><span class="head-ico soft-muted"><i class="fas fa-circle-info"></i></span>Details</span></div>
            <div class="card-body">
                <?php
                $meta = [
                    ['fa-chalkboard-user', 'Teacher',         $ws['teacher_name']],
                    ['fa-school',          'Class / Section', $ws['class_name'] . ' - ' . $ws['section_name']],
                    ['fa-book',            'Subject',         $ws['subject_name']],
                    ['fa-calendar-check',  'Publish date',    format_date($ws['publish_date'])],
                    ['fa-calendar-xmark',  'Expiry date',     format_date($ws['expiry_date'])],
                    ['fa-calendar-days',   'Academic year',   $ws['academic_year']],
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
                    <div>Created <?= format_datetime($ws['created_at']) ?></div>
                    <div>Updated <?= format_datetime($ws['updated_at']) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Reject modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reject">
                <div class="modal-header">
                    <h5 class="modal-title">Reject worksheet</h5>
                    <button type="button" class="btn-close" data-mdb-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label">Reason / remark *</label>
                    <textarea name="admin_remark" class="form-control" rows="3" required placeholder="Explain why this worksheet is rejected…"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-mdb-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject worksheet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
