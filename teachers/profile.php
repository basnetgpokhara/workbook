<?php
/**
 * Teacher profile view (photo, contact, qualification, assignments, work).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['super_admin', 'admin']);

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare(
    "SELECT t.*, u.name, u.email, u.phone, u.status, u.photo, u.created_at AS joined,
            d.name AS department_name
     FROM teachers t
     JOIN users u ON u.id = t.user_id
     LEFT JOIN departments d ON d.id = t.department_id
     WHERE t.id = ?"
);
$st->execute([$id]);
$teacher = $st->fetch();

if (!$teacher) {
    flash_set('error', 'Teacher not found.');
    redirect('/teachers/index.php');
}

$page_title = 'Teacher Profile';
$active = 'teachers';

// Assignments
$st = db()->prepare(
    "SELECT ta.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name,
            ay.name AS academic_year, ay.is_active
     FROM teacher_assignments ta
     JOIN classes c ON c.id = ta.class_id
     JOIN sections s ON s.id = ta.section_id
     JOIN subjects sub ON sub.id = ta.subject_id
     JOIN academic_years ay ON ay.id = ta.academic_year_id
     WHERE ta.teacher_id = ?
     ORDER BY ay.id DESC, c.order_no"
);
$st->execute([$id]);
$assignments = $st->fetchAll();

// Work stats
$wbSt = db()->prepare("SELECT COUNT(*) FROM workbooks WHERE teacher_id = ?");
$wbSt->execute([$id]);
$workbookCount = (int)$wbSt->fetchColumn();
$wsSt = db()->prepare("SELECT COUNT(*) FROM worksheets WHERE teacher_id = ?");
$wsSt->execute([$id]);
$worksheetCount = (int)$wsSt->fetchColumn();

require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body text-center p-4">
                <?php if ($teacher['photo']): ?>
                    <img src="<?= e(url('/uploads/photos/' . rawurlencode($teacher['photo']))) ?>" class="rounded-circle mb-3" width="96" height="96" style="object-fit:cover;" alt="">
                <?php else: ?>
                    <span class="avatar d-inline-flex align-items-center justify-content-center rounded-circle bg-primary text-white mb-3" style="width:96px;height:96px;font-size:2rem;"><i class="fas fa-user"></i></span>
                <?php endif; ?>
                <h5 class="mb-1"><?= e($teacher['name']) ?></h5>
                <div class="text-muted small mb-2"><?= e($teacher['designation'] ?: 'Teacher') ?></div>
                <?= status_badge($teacher['status']) ?>
                <hr>
                <div class="text-start small">
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Email</span><span class="fw-semibold text-end"><?= e($teacher['email']) ?></span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Phone</span><span class="fw-semibold"><?= e($teacher['phone'] ?: '-') ?></span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Department</span><span class="fw-semibold"><?= e($teacher['department_name'] ?? '-') ?></span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Qualification</span><span class="fw-semibold text-end"><?= e($teacher['qualification'] ?? '-') ?></span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Join Date</span><span class="fw-semibold"><?= format_date($teacher['join_date']) ?></span></div>
                </div>
                <a href="<?= url('/teachers/index.php?edit=' . $teacher['id']) ?>" class="btn btn-outline-primary btn-sm w-100 mt-3"><i class="fas fa-pen me-1"></i>Edit Teacher</a>
                <a href="<?= url('/assignments/index.php?teacher_id=' . $teacher['id']) ?>" class="btn btn-outline-secondary btn-sm w-100 mt-2"><i class="fas fa-user-tag me-1"></i>Manage Assignments</a>
            </div>
        </div>
        <div class="card mt-3">
            <div class="card-body">
                <div class="row text-center">
                    <div class="col-6">
                        <div class="h3 fw-bold text-primary mb-0"><?= $workbookCount ?></div>
                        <div class="text-muted small">Workbooks</div>
                    </div>
                    <div class="col-6">
                        <div class="h3 fw-bold text-success mb-0"><?= $worksheetCount ?></div>
                        <div class="text-muted small">Worksheets</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><span><span class="head-ico soft-primary"><i class="fas fa-user-tag"></i></span>Assigned Classes, Sections &amp; Subjects</span></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Academic Year</th><th>Class</th><th>Section</th><th>Subject</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php if (!$assignments): ?>
                                <tr><td colspan="5"><div class="empty-state"><i class="fas fa-user-tag"></i><p>No assignments yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($assignments as $a): ?>
                                    <tr>
                                        <td><?= e($a['academic_year']) ?> <?= $a['is_active'] ? '<span class="badge bg-primary ms-1">Current</span>' : '' ?></td>
                                        <td class="fw-semibold"><?= e($a['class_name']) ?></td>
                                        <td><?= e($a['section_name']) ?></td>
                                        <td><?= e($a['subject_name']) ?></td>
                                        <td><?= status_badge($a['status']) ?></td>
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
