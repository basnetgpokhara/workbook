<?php
/**
 * Public worksheet view — no login required.
 * Only published worksheets are exposed here; draft / submitted / rejected /
 * archived worksheets stay inside the admin panel (worksheets/view.php).
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$schoolName = get_setting('school_name', 'Green Valley School');

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare(
    "SELECT ws.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name,
            ay.name AS academic_year, u.name AS teacher_name
     FROM worksheets ws
     JOIN classes c ON c.id = ws.class_id
     JOIN sections s ON s.id = ws.section_id
     JOIN subjects sub ON sub.id = ws.subject_id
     JOIN academic_years ay ON ay.id = ws.academic_year_id
     JOIN teachers t ON t.id = ws.teacher_id
     JOIN users u ON u.id = t.user_id
     WHERE ws.id = ? AND ws.status = 'published'"
);
$st->execute([$id]);
$ws = $st->fetch();

$files = [];
if ($ws) {
    $st = db()->prepare("SELECT * FROM worksheet_files WHERE worksheet_id = ? ORDER BY id");
    $st->execute([$id]);
    $files = $st->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $ws ? e($ws['worksheet_title']) . ' | ' . e($schoolName) : e($schoolName) . ' | Worksheet' ?></title>
    <?= favicon_link() ?>
    <link rel="stylesheet" href="<?= url('/assets/mdb/css/mdb.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/fontawesome/css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/app.css') ?>">
    <style>
        .topbar { background:#0d1523; color:#cbd5e1; }
        .sheet-card { border-radius: var(--radius-lg); }
        .file-link:hover { text-decoration:none; }
    </style>
</head>
<body>
<div class="topbar py-2">
    <div class="container d-flex justify-content-between align-items-center">
        <span class="fw-bold d-inline-flex align-items-center" style="color:#fff;">
            <?php $appLogo = get_setting('school_logo'); ?>
            <?php if ($appLogo): ?>
                <img src="<?= e(url('/uploads/photos/' . rawurlencode($appLogo))) ?>" class="me-2 rounded-2" style="height:26px; width:auto;" alt="">
            <?php else: ?>
                <i class="fa-solid fa-book-open me-2"></i>
            <?php endif; ?>
            <?= e($schoolName) ?>
        </span>
        <a class="btn btn-outline-light btn-sm btn-rounded px-3" href="<?= url('/') ?>"><i class="fa-solid fa-arrow-left me-1"></i>Back to Home</a>
    </div>
</div>

<div class="container py-4">
    <?php if (!$ws): ?>
        <div class="card sheet-card">
            <div class="card-body text-center py-5">
                <i class="fa-solid fa-file-circle-question fa-3x text-muted mb-3"></i>
                <h4 class="fw-bold">Worksheet not found</h4>
                <p class="text-muted mb-3">This worksheet is not available — it may have been removed or is not published yet.</p>
                <a href="<?= url('/') ?>" class="btn btn-primary btn-rounded"><i class="fa-solid fa-house me-1"></i>Back to Home</a>
            </div>
        </div>
    <?php else: ?>
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= url('/') ?>">Home</a></li>
                <li class="breadcrumb-item active" aria-current="page">Worksheet</li>
            </ol>
        </nav>

        <div class="card sheet-card mb-3">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <h3 class="fw-bold mb-1"><?= e($ws['worksheet_title']) ?></h3>
                        <div class="text-muted small">
                            <?php if ($ws['chapter']): ?><span class="me-3"><i class="fa-solid fa-book me-1"></i><?= e($ws['chapter']) ?></span><?php endif; ?>
                            <?php if ($ws['topic']): ?><span><i class="fa-solid fa-tag me-1"></i><?= e($ws['topic']) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <div class="text-end">
                        <span class="badge soft-muted"><?= e(category_label($ws['category'])) ?></span>
                        <?= difficulty_badge($ws['difficulty']) ?>
                    </div>
                </div>
                <div class="row g-3 small mt-1">
                    <div class="col-md-3"><div class="text-muted">Teacher</div><div class="fw-semibold"><?= e($ws['teacher_name']) ?></div></div>
                    <div class="col-md-3"><div class="text-muted">Class / Section</div><div class="fw-semibold"><?= e($ws['class_name'] . ' - ' . $ws['section_name']) ?></div></div>
                    <div class="col-md-2"><div class="text-muted">Subject</div><div class="fw-semibold"><?= e($ws['subject_name']) ?></div></div>
                    <div class="col-md-2"><div class="text-muted">Marks / Duration</div><div class="fw-semibold"><?= (int)$ws['marks'] ?> / <?= e($ws['duration'] ?: '-') ?></div></div>
                    <div class="col-md-2"><div class="text-muted">Downloads</div><div class="fw-semibold"><i class="fa-solid fa-download me-1 text-muted"></i><?= (int)$ws['downloads_count'] ?></div></div>
                </div>
                <div class="text-muted small mt-3">
                    Publish: <?= format_date($ws['publish_date']) ?> &nbsp;•&nbsp; Expiry: <?= format_date($ws['expiry_date']) ?> &nbsp;•&nbsp; Academic Year: <?= e($ws['academic_year']) ?>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-lg-6">
                <div class="card sheet-card h-100">
                    <div class="card-header"><span><span class="head-ico soft-primary"><i class="fa-solid fa-align-left"></i></span>Description</span></div>
                    <div class="card-body"><?= nl2br(e($ws['description'] ?: 'No description.')) ?></div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card sheet-card h-100">
                    <div class="card-header"><span><span class="head-ico soft-info"><i class="fa-solid fa-list"></i></span>Instructions</span></div>
                    <div class="card-body"><?= nl2br(e($ws['instructions'] ?: 'No instructions.')) ?></div>
                </div>
            </div>
        </div>

        <div class="card sheet-card mb-3">
            <div class="card-header"><span><span class="head-ico soft-violet"><i class="fa-solid fa-paperclip"></i></span>Files</span><span class="text-muted small fw-normal"><?= count($files) ?> file<?= count($files) === 1 ? '' : 's' ?></span></div>
            <div class="card-body">
                <?php if (!$files): ?>
                    <div class="empty-state"><i class="fas fa-folder-open"></i><p>No files uploaded for this worksheet yet.</p></div>
                <?php else: ?>
                    <div class="list-group">
                        <?php foreach ($files as $f): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <span><i class="fa-solid fa-file me-2 text-muted"></i><?= e($f['file_name']) ?>
                                    <span class="text-muted small ms-2">(<?= file_size_human($f['file_size']) ?>)</span>
                                </span>
                                <a href="<?= url('/worksheets/download.php?id=' . $ws['id'] . '&file=' . $f['id']) ?>" class="btn btn-success btn-sm btn-rounded file-link"><i class="fa-solid fa-download me-1"></i>Download</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<script src="<?= url('/assets/mdb/js/mdb.min.js') ?>"></script>
</body>
</html>
