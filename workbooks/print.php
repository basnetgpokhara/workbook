<?php
/**
 * Print-friendly lesson plan (browser print to PDF).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$isAdmin = in_array($me['role_slug'], ['super_admin', 'admin'], true);
$isTeacher = $me['role_slug'] === 'teacher';

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare(
    "SELECT w.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name,
            ay.name AS academic_year, u.name AS teacher_name, t.user_id AS teacher_user_id,
            t.signature AS teacher_signature, d.name AS department_name
     FROM workbooks w
     JOIN classes c ON c.id = w.class_id
     JOIN sections s ON s.id = w.section_id
     JOIN subjects sub ON sub.id = w.subject_id
     JOIN academic_years ay ON ay.id = w.academic_year_id
     JOIN teachers t ON t.id = w.teacher_id
     JOIN users u ON u.id = t.user_id
     LEFT JOIN departments d ON d.id = t.department_id
     WHERE w.id = ?"
);
$st->execute([$id]);
$wb = $st->fetch();

if (!$wb) {
    flash_set('error', 'Workbook not found.');
    redirect('/workbooks/index.php');
}
$isOwner = $isTeacher && (int)$wb['teacher_user_id'] === (int)$me['id'];
if (!$isOwner && !$isAdmin) {
    flash_set('error', 'You cannot view another teacher\'s workbook.');
    redirect('/workbooks/index.php');
}

$school = get_setting('school_name', 'School');
$schoolAddress = get_setting('school_address', '');
$principalName = get_setting('principal_name', '');
$principalSignature = get_setting('principal_signature', '');

$sections = [
    'Period'                  => $wb['period'],
    'Chapter'                 => $wb['chapter'],
    'Topic'                   => $wb['topic'],
    'Study Materials Used'    => $wb['study_material'],
    'Learning Objectives'     => $wb['learning_objectives'],
    'Teaching Methodology'    => $wb['teaching_method'],
    'Teaching Activities'     => $wb['teaching_activity'],
    'Student Activities'      => $wb['student_activity'],
    'Assessment Method'       => $wb['assessment'],
    'Homework'                => $wb['homework'],
    'Remarks'                 => $wb['remarks'],
    'Next Lesson Plan'        => $wb['next_lesson_plan'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Lesson Plan | <?= e($school) ?></title>
    <?= favicon_link() ?>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Arial, sans-serif; color: #111; margin: 0; padding: 24px; }
        .letterhead { text-align: center; border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 14px; }
        .letter-logo { max-height: 60px; margin-bottom: 6px; }
        .letterhead h1 { margin: 0; font-size: 22px; }
        .letterhead p { margin: 2px 0; font-size: 12px; color: #444; }
        .title { text-align: center; font-size: 16px; font-weight: 700; margin: 6px 0 14px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 12px; }
        .meta td { border: 1px solid #aaa; padding: 5px 8px; }
        .meta td:first-child { background: #f0f0f0; font-weight: 600; width: 130px; }
        .row { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 12px; page-break-inside: avoid; }
        .row td { border: 1px solid #aaa; padding: 5px 8px; vertical-align: top; }
        .row td:first-child { background: #f0f0f0; font-weight: 600; width: 130px; }
        .btn { position: fixed; top: 12px; right: 12px; padding: 8px 16px; cursor: pointer; }
        .footer-note { margin-top: 26px; font-size: 11px; color: #555; }
        .sig { margin-top: 40px; display: flex; justify-content: space-between; font-size: 12px; }
        .sig-block { width: 45%; text-align: center; }
        .sig-block img { display: block; margin: 0 auto 6px; max-height: 56px; }
        .sig-label { border-top: 1px solid #333; padding-top: 4px; }
        .sig-name { font-weight: 600; }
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
<div class="title"><?= e($wb['lesson_title']) ?></div>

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

<div class="footer-note">Generated by <?= e(APP_SHORT_NAME) ?> on <?= format_datetime(date('Y-m-d H:i:s')) ?></div>
</body>
</html>
