<?php
/**
 * Print / Download the weekly teacher timetable (browser print -> PDF, or download as HTML).
 * Available to teacher (own timetable), admin and super_admin (any teacher).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me       = current_user();
$isAdmin  = in_array($me['role_slug'], ['super_admin', 'admin'], true);

if ($isAdmin) {
    require_permission('manage_assignments');
    $teacherId = (int)($_GET['teacher_id'] ?? 0);
    if (!$teacherId) {
        flash_set('error', 'Select a teacher first.');
        redirect('/timetable/index.php');
    }
} else {
    $teacherId = (int)(current_teacher()['id'] ?? 0);
    if (!$teacherId) {
        flash_set('error', 'No teacher profile is linked to your account.');
        redirect('/dashboard.php');
    }
}

// Active academic year
$yearId = (int)db()->query("SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1")->fetchColumn();
if (!$yearId) {
    flash_set('error', 'No active academic year is set.');
    redirect('/dashboard.php');
}

// Teacher
$tSt = db()->prepare("SELECT t.id, u.name FROM teachers t JOIN users u ON u.id = t.user_id WHERE t.id = ?");
$tSt->execute([$teacherId]);
$teacher = $tSt->fetch();
if (!$teacher) {
    flash_set('error', 'Teacher not found.');
    redirect('/timetable/index.php');
}
$yearName = db()->query("SELECT name FROM academic_years WHERE id = " . (int)$yearId)->fetchColumn();

$week = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday'];
$periodsPerDay = max(1, (int)get_setting('periods_per_day', '10'));
$scheduleA = period_schedule_times('a');
$scheduleB = period_schedule_times('b');

$classOrderById = [];
foreach (db()->query("SELECT id, order_no FROM classes") as $c) {
    $classOrderById[(int)$c['id']] = (int)$c['order_no'];
}

// Breaks between periods, keyed by the period they follow
$breaksByAfter = [];
foreach (period_breaks() as $br) {
    $breaksByAfter[(int)$br['after']] = $br;
}

/** "HH:MM" -> friendly 12-hour label ("1:25 PM"), '' when empty. */
function ptime_label(?string $hm): string
{
    if (!$hm) {
        return '';
    }
    $q = explode(':', $hm);
    if (count($q) < 2) {
        return $hm;
    }
    return date('g:i A', mktime((int)$q[0], (int)$q[1]));
}

/** Per-cell schedule time label (for the class in that cell), '' when none set. */
function pcell_time(int $classId, int $p, array $orderById, array $sA, array $sB): string
{
    if (!isset($orderById[$classId])) {
        return '';
    }
    $sc = period_schedule_group($orderById[$classId]) === 'b' ? $sB : $sA;
    $st = ptime_label($sc['start'][$p] ?? '');
    $en = ptime_label($sc['end'][$p] ?? '');
    return $st === '' ? '' : ($en === '' ? $st : $st . ' – ' . $en);
}

/** Period-row time: schedule A/B times shown compactly ("1:25 PM – 2:10 PM / 12:40 PM – 1:20 PM"); '' when neither set. */
function row_time(int $p, array $sA, array $sB): string
{
    $mk = static function (array $sched) use ($p): string {
        $s = ptime_label($sched['start'][$p] ?? '');
        $e = ptime_label($sched['end'][$p] ?? '');
        if ($s === '' && $e === '') { return ''; }
        if ($s === '') { return '– ' . $e; }
        return $e === '' ? $s : $s . ' – ' . $e;
    };
    $a = $mk($sA);
    $b = $mk($sB);
    if ($a === '' && $b === '') { return ''; }
    if ($a !== '' && $b !== '' && $a === $b) { return $a; }
    if ($a !== '' && $b !== '') { return $a . '  /  ' . $b; }
    return $a !== '' ? $a : $b;
}

// Load the timetable grid with names
$rows = db()->prepare(
    "SELECT tt.day, tt.period_no, tt.class_id, tt.activity,
            c.name AS cn, s.name AS sn, sub.name AS subn
     FROM teacher_timetable tt
     LEFT JOIN classes c ON c.id = tt.class_id
     LEFT JOIN sections s ON s.id = tt.section_id
     LEFT JOIN subjects sub ON sub.id = tt.subject_id
     WHERE tt.teacher_id = ? AND tt.academic_year_id = ?"
);
$rows->execute([$teacherId, $yearId]);
$grid = [];        // grid[day][period] = ['cid'=>..,'label'=>..]
$subjectCounts = []; // subject name -> number of class periods
foreach ($rows->fetchAll() as $r) {
    $d = (int)$r['day'];
    $p = (int)$r['period_no'];
    if ($p >= 0 && $p < $periodsPerDay) {
        if ($r['activity']) {
            $grid[$d][$p] = ['cid' => 0, 'label' => 'Department Meeting'];
        } else {
            $grid[$d][$p] = [
                'cid'   => (int)$r['class_id'],
                'label' => $r['cn'] . ' - ' . $r['sn'] . ' · ' . $r['subn'],
            ];
            $subjectCounts[$r['subn']] = ($subjectCounts[$r['subn']] ?? 0) + 1;
        }
    }
}
$totalPeriods = 0;
foreach ($grid as $dayCells) {
    $totalPeriods += count($dayCells);
}
$subjectLine = '';
if ($subjectCounts) {
    arsort($subjectCounts);
    $parts = [];
    foreach ($subjectCounts as $name => $count) {
        $parts[] = $name . ' (' . $count . ')';
    }
    $subjectLine = implode(', ', $parts);
}

$school       = get_setting('school_name', 'School');
$schoolAddress = get_setting('school_address', '');
$todayIdx      = (int)date('N');

// Optional: force a file download (self-contained print-ready HTML)
if (isset($_GET['download'])) {
    $safeName = preg_replace('/[^A-Za-z0-9_-]+/', '_', ($teacher['name'] ?? 'teacher'));
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $safeName . '_Timetable.html"');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Timetable | <?= e($teacher['name']) ?></title>
    <?= favicon_link() ?>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Arial, sans-serif; color: #111; margin: 0; padding: 24px; }
        .letterhead { text-align: center; border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 14px; }
        .letter-logo { max-height: 60px; margin-bottom: 6px; }
        .letterhead h1 { margin: 0; font-size: 22px; }
        .letterhead p { margin: 2px 0; font-size: 12px; color: #444; }
        .title { text-align: center; font-size: 16px; font-weight: 700; margin: 4px 0 14px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 12px; }
        .meta td { border: 1px solid #aaa; padding: 5px 8px; }
        .meta td:first-child { background: #f0f0f0; font-weight: 600; width: 130px; }
        .wrap { overflow-x: auto; }
        .tt { width: 100%; border-collapse: collapse; font-size: 12px; }
        .tt th, .tt td { border: 1px solid #aaa; padding: 6px 8px; text-align: center; vertical-align: middle; }
        .tt th { background: #f0f0f0; font-weight: 600; }
        .tt td.pname { font-weight: 600; white-space: nowrap; }
        .tt td.today { background: #eef4ff; }
        .cell-time { display: block; font-size: 10px; color: #555; margin-top: 3px; }
        .free { color: #999; }
        .tt td.break-row { background: #f7f7f7; font-weight: 600; }
        .tt td.break-row .cell-time { font-weight: 400; }
        .btn-bar { position: fixed; top: 12px; right: 12px; display: flex; gap: 8px; }
        .btn-bar button { padding: 8px 14px; cursor: pointer; border: 1px solid #999; border-radius: 4px; background: #fff; font-size: 13px; }
        .footer-note { margin-top: 24px; text-align: center; font-size: 11px; color: #555; }
        @media print {
            .btn-bar { display: none; }
            body { padding: 0; }
        }
    </style>
</head>
<body>
<div class="btn-bar">
    <button onclick="window.print()"><i class="fa fa-print"></i> Print / Save PDF</button>
    <?php if (!isset($_GET['download'])): ?>
        <button onclick="location.href='<?= e('/timetable/print.php?teacher_id=' . $teacherId . '&download=1') ?>'"><i class="fa fa-download"></i> Download</button>
    <?php endif; ?>
</div>

<div class="letterhead">
    <?php $appLogo = get_setting('school_logo'); ?>
    <?php if ($appLogo): ?>
        <img class="letter-logo" src="<?= e(url('/uploads/photos/' . rawurlencode($appLogo))) ?>" alt="">
    <?php endif; ?>
    <h1><?= e($school) ?></h1>
    <?php if ($schoolAddress): ?><p><?= e($schoolAddress) ?></p><?php endif; ?>
    <p>Weekly Teacher Timetable</p>
</div>

<table class="meta">
    <tr>
        <td>Teacher</td><td><?= e($teacher['name']) ?></td>
        <td>Academic Year</td><td><?= e($yearName) ?></td>
    </tr>
    <tr>
        <td>Days</td><td>Monday – Friday</td>
        <td>Periods / day</td><td><?= (int)$periodsPerDay ?></td>
    </tr>
    <tr>
        <td>Total Periods</td><td><?= (int)$totalPeriods ?></td>
        <td>Subjects</td><td><?= $subjectLine !== '' ? e($subjectLine) : '—' ?></td>
    </tr>
</table>

<div class="wrap">
    <table class="tt">
        <thead>
            <tr>
                <th>Period</th>
                <?php foreach ($week as $dayIdx => $dayName): ?>
                    <th class="<?= $dayIdx === $todayIdx ? 'today' : '' ?>"><?= e($dayName) ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php for ($p = 0; $p < $periodsPerDay; $p++): ?>
                <tr>
                    <td class="pname">Period <?= $p ?>
                                <?php $rt = row_time($p, $scheduleA, $scheduleB); ?>
                                <?php if ($rt !== ''): ?><span class="cell-time"><?= e($rt) ?></span><?php endif; ?>
                            </td>
                    <?php foreach ($week as $dayIdx => $dayName): ?>
                        <?php $cell = $grid[$dayIdx][$p] ?? null; ?>
                        <td class="<?= $dayIdx === $todayIdx ? 'today' : '' ?>">
                            <?php if ($cell): ?>
                                <?= e($cell['label']) ?>
                                <?php $ct = pcell_time($cell['cid'], $p, $classOrderById, $scheduleA, $scheduleB); ?>
                                <?php if ($ct !== ''): ?><span class="cell-time"><?= e($ct) ?></span><?php endif; ?>
                            <?php else: ?>
                                <span class="free">—</span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
                <?php if (isset($breaksByAfter[$p])): $br = $breaksByAfter[$p]; ?>
                    <tr>
                        <td colspan="<?= count($week) + 1 ?>" class="break-row">
                            <?= e(break_entry_note($br, $scheduleA, $scheduleB)) ?>
                        </td>
                    </tr>
                <?php endif; ?>
            <?php endfor; ?>
        </tbody>
    </table>
</div>

<div class="footer-note">Generated by <?= e(APP_SHORT_NAME) ?> on <?= format_datetime(date('Y-m-d H:i:s')) ?></div>
</body>
</html>