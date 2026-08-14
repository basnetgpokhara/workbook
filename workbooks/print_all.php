<?php
/**
 * Bulk print — renders every workbook matching the current filters as a
 * print-friendly document (browser print / save as PDF). Opened from the
 * "Print All" button on the workbook list, carrying over its filters.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$isAdmin = in_array($me['role_slug'], ['super_admin', 'admin'], true);
$isTeacher = $me['role_slug'] === 'teacher';
$teacherId = $isTeacher ? (current_teacher()['id'] ?? 0) : 0;

// ---- Filters (mirror workbooks/index.php) ----
$f_status  = $_GET['status'] ?? '';
$f_class   = (int)($_GET['class_id'] ?? 0);
$f_subject = (int)($_GET['subject_id'] ?? 0);
$f_teacher = (int)($_GET['teacher_id'] ?? 0);
$f_from    = trim($_GET['from_date'] ?? '');
$f_to      = trim($_GET['to_date'] ?? '');
$f_q       = trim($_GET['q'] ?? '');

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

$st = db()->prepare(
    "SELECT w.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name,
            ay.name AS academic_year, u.name AS teacher_name, t.signature AS teacher_signature,
            d.name AS department_name
     FROM workbooks w
     JOIN classes c ON c.id = w.class_id
     JOIN sections s ON s.id = w.section_id
     JOIN subjects sub ON sub.id = w.subject_id
     JOIN academic_years ay ON ay.id = w.academic_year_id
     JOIN teachers t ON t.id = w.teacher_id
     JOIN users u ON u.id = t.user_id
     LEFT JOIN departments d ON d.id = t.department_id
     $whereSql
     ORDER BY w.lesson_date ASC, w.teacher_id ASC, w.id ASC"
);
$st->execute($params);
$list = $st->fetchAll();

$school = get_setting('school_name', 'School');
$schoolAddress = get_setting('school_address', '');
$principalName = get_setting('principal_name', '');
$principalSignature = get_setting('principal_signature', '');

// Describe the applied date filter for the cover line.
$rangeLabel = '';
if ($f_from && $f_to) {
    $rangeLabel = format_date($f_from) . ' — ' . format_date($f_to);
} elseif ($f_from) {
    $rangeLabel = 'from ' . format_date($f_from);
} elseif ($f_to) {
    $rangeLabel = 'up to ' . format_date($f_to);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>All Lesson Plans | <?= e($school) ?></title>
    <?= favicon_link() ?>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Arial, sans-serif; color: #111; margin: 0; padding: 24px; }
        .letterhead { text-align: center; border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 14px; }
        .letter-logo { max-height: 60px; margin-bottom: 6px; }
        .letterhead h1 { margin: 0; font-size: 22px; }
        .letterhead p { margin: 2px 0; font-size: 12px; color: #444; }
        .cover { font-size: 12px; margin-bottom: 18px; }
        .cover strong { display: block; text-align: center; font-size: 15px; margin-bottom: 4px; }
        .title { font-size: 15px; font-weight: 700; margin: 6px 0 10px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 12px; }
        .meta td { border: 1px solid #aaa; padding: 4px 8px; }
        .meta td:first-child { background: #f0f0f0; font-weight: 600; width: 130px; }
        .row { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 12px; page-break-inside: avoid; }
        .row td { border: 1px solid #aaa; padding: 4px 8px; vertical-align: top; }
        .row td:first-child { background: #f0f0f0; font-weight: 600; width: 130px; }
        .wb-page { page-break-after: always; }
        .wb-page:last-child { page-break-after: auto; }
        .sig { margin-top: 26px; display: flex; justify-content: space-between; font-size: 12px; }
        .sig-block { width: 45%; text-align: center; }
        .sig-block img { display: block; margin: 0 auto 6px; max-height: 56px; }
        .sig-label { border-top: 1px solid #333; padding-top: 4px; }
        .sig-name { font-weight: 600; }
        .btn { position: fixed; top: 12px; right: 12px; padding: 8px 16px; cursor: pointer; }
        .footer-note { margin-top: 14px; font-size: 11px; color: #555; }
        @media print {
            .btn { display: none; }
            body { padding: 0; }
        }
    </style>
</head>
<body>
<button class="btn" onclick="window.print()"><i class="fa fa-print"></i> Print / Save PDF</button>

<div class="letterhead">
    <?php $appLogo = get_setting('school_logo'); ?>
    <?php if ($appLogo): ?>
        <img class="letter-logo" src="<?= e(url('/uploads/photos/' . rawurlencode($appLogo))) ?>" alt="">
    <?php endif; ?>
    <h1><?= e($school) ?></h1>
    <?php if ($schoolAddress): ?><p><?= e($schoolAddress) ?></p><?php endif; ?>
    <p>Daily Lesson Plan (Workbook)</p>
</div>

<div class="cover">
    <strong>Workbook — All Lesson Plans (<?= count($list) ?>)</strong>
    <?php if ($rangeLabel): ?>
        <div style="text-align:center;">Date range: <?= e($rangeLabel) ?></div>
    <?php endif; ?>
</div>

<?php if (!$list): ?>
    <p style="font-size:13px;">No lesson plans match the applied filters.</p>
<?php else: ?>
    <?php foreach ($list as $i => $wb): ?>
        <?php
        $sections = [
            'Period'               => $wb['period'],
            'Chapter'              => $wb['chapter'],
            'Topic'                => $wb['topic'],
            'Study Materials Used' => $wb['study_material'],
            'Learning Objectives'  => $wb['learning_objectives'],
            'Teaching Methodology' => $wb['teaching_method'],
            'Teaching Activities'  => $wb['teaching_activity'],
            'Student Activities'   => $wb['student_activity'],
            'Assessment Method'    => $wb['assessment'],
            'Homework'             => $wb['homework'],
            'Remarks'              => $wb['remarks'],
            'Next Lesson Plan'     => $wb['next_lesson_plan'],
        ];
        ?>
        <div class="wb-page">
            <div class="title"><?= ($i + 1) ?>. <?= e($wb['lesson_title']) ?></div>

            <table class="meta">
                <tr>
                    <td>Teacher</td><td><?= e($wb['teacher_name']) ?></td>
                    <td>Date</td><td><?= format_date($wb['lesson_date']) ?></td>
                </tr>
                <tr>
                    <td>Class / Section</td><td><?= e($wb['class_name'] . ' - ' . $wb['section_name']) ?></td>
                    <td>Subject</td><td><?= e($wb['subject_name']) ?></td>
                </tr>
                <tr>
                    <td>Academic Year</td><td><?= e($wb['academic_year']) ?></td>
                    <td>Status</td><td><?= ucfirst($wb['status']) ?></td>
                </tr>
            </table>

            <?php foreach ($sections as $label => $value): ?>
                <?php if ($value !== '' && $value !== null): ?>
                    <table class="row">
                        <tr><td><?= e($label) ?></td><td><?= nl2br(e($value)) ?></td></tr>
                    </table>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($wb['admin_remark']): ?>
                <table class="row">
                    <tr><td>Admin Remark</td><td><?= nl2br(e($wb['admin_remark'])) ?></td></tr>
                </table>
            <?php endif; ?>

            <div class="sig">
                <div class="sig-block">
                    <?php if ($wb['teacher_signature']): ?>
                        <img src="<?= e(url('/uploads/photos/' . rawurlencode($wb['teacher_signature']))) ?>" alt="Teacher's signature">
                    <?php endif; ?>
                    <div class="sig-label">Teacher's Signature</div>
                </div>
                <div class="sig-block">
                    <?php if ($principalSignature): ?>
                        <img src="<?= e(url('/uploads/photos/' . rawurlencode($principalSignature))) ?>" alt="Principal's signature">
                    <?php endif; ?>
                    <div class="sig-label">Principal / Admin Signature</div>
                    <?php if ($principalName): ?>
                        <div class="sig-name"><?= e($principalName) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="footer-note">Generated by <?= e(APP_SHORT_NAME) ?> on <?= format_datetime(date('Y-m-d H:i:s')) ?></div>
</body>
</html>
