<?php
/**
 * Teacher Timetable (fixed weekly schedule, Monday - Friday x periods).
 * - Admin / Super Admin: pick a teacher and edit their grid.
 * - Teacher: view their own fixed grid (read-only).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$role = $me['role_slug'];
$isAdmin = in_array($role, ['super_admin', 'admin'], true);
$isTeacher = $role === 'teacher';

if ($isAdmin) {
    require_permission('manage_assignments');
}
if ($isTeacher) {
    $teacherId = (int)(current_teacher()['id'] ?? 0);
    if (!$teacherId) {
        flash_set('error', 'No teacher profile linked to your account.');
        redirect('/dashboard.php');
    }
    $canEdit = false;
} else {
    $teacherId = (int)($_GET['teacher_id'] ?? 0);
    $canEdit = true;
}

$page_title = ($isTeacher ? 'My ' : '') . 'Timetable';
$active = 'timetable';

// Active academic year
$yearSt = db()->query("SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1");
$yearId = (int)$yearSt->fetchColumn();
if (!$yearId) {
    flash_set('error', 'No active academic year is set.');
    redirect('/dashboard.php');
}

$week = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday'];
$periodsPerDay = max(1, (int)get_setting('periods_per_day', '10'));

// Per-class-level bell schedules (group A = lower classes, group B = higher classes)
$scheduleA = period_schedule_times('a');
$scheduleB = period_schedule_times('b');

// class_id -> order_no, to resolve which schedule a cell's class uses
$classOrderById = [];
foreach (db()->query("SELECT id, order_no FROM classes") as $c) {
    $classOrderById[(int)$c['id']] = (int)$c['order_no'];
}

// Breaks between periods, keyed by the period they follow
$breaksByAfter = [];
foreach (period_breaks() as $br) {
    $breaksByAfter[(int)$br['after']] = $br;
}

/** Format "HH:MM" as a friendly 12-hour label ("7:30 AM"), or '' when empty. */
function period_time_label(?string $hm): string
{
    if (!$hm) {
        return '';
    }
    $p = explode(':', $hm);
    if (count($p) < 2) {
        return $hm;
    }
    $h = (int)$p[0];
    $m = (int)$p[1];
    return date('g:i A', mktime($h, $m));
}

/** Combine start + end into a range like "7:00 AM – 8:40 AM"; falls back to start only; '' when empty. */
function period_time_range(?string $start, ?string $end): string
{
    $s = period_time_label($start);
    if ($s === '') {
        return '';
    }
    $e = period_time_label($end);
    return $e === '' ? $s : $s . ' – ' . $e;
}

/** Label for one timetable cell: the schedule time of the cell's class for a given period ('' when the class has no time set). */
function cell_period_time(int $classId, int $period, array $classOrderById, array $scheduleA, array $scheduleB): string
{
    if (!isset($classOrderById[$classId])) {
        return '';
    }
    $sched = period_schedule_group($classOrderById[$classId]) === 'b' ? $scheduleB : $scheduleA;
    return period_time_range($sched['start'][$period] ?? '', $sched['end'][$period] ?? '');
}

// ---- Admin: teacher picker ----
$teachers = [];
if ($isAdmin) {
    $teachers = db()->query(
        "SELECT t.id, u.name FROM teachers t JOIN users u ON u.id = t.user_id
         WHERE u.status = 'active' ORDER BY u.name"
    )->fetchAll();
    if (!$teacherId && $teachers) {
        $teacherId = (int)$teachers[0]['id'];
    }
    if (!$teacherId) {
        flash_set('error', 'No teachers available. Add a teacher first.');
        redirect('/dashboard.php');
    }
}

// Load teacher meta
$tSt = db()->prepare(
    "SELECT t.id, u.name, u.photo FROM teachers t JOIN users u ON u.id = t.user_id WHERE t.id = ?"
);
$tSt->execute([$teacherId]);
$teacher = $tSt->fetch();
if (!$teacher) {
    flash_set('error', 'Teacher not found.');
    redirect('/timetable/index.php');
}

// Options for each cell = the teacher's active assignments for this year
$assignments = [];
$st = db()->prepare(
    "SELECT ta.class_id, ta.section_id, ta.subject_id, c.name AS class_name,
            s.name AS section_name, sub.name AS subject_name
     FROM teacher_assignments ta
     JOIN classes c ON c.id = ta.class_id
     JOIN sections s ON s.id = ta.section_id
     JOIN subjects sub ON sub.id = ta.subject_id
     WHERE ta.teacher_id = ? AND ta.academic_year_id = ? AND ta.status = 'active'
     ORDER BY c.order_no, s.name, sub.name"
);
$st->execute([$teacherId, $yearId]);
$assignments = $st->fetchAll();

// ---- Save (admin) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
    csrf_check();
    $cells = $_POST['cell'] ?? [];

    try {
        db()->beginTransaction();
        // Clear existing rows for this teacher + year, then rebuild from the form.
        db()->prepare("DELETE FROM teacher_timetable WHERE teacher_id = ? AND academic_year_id = ?")
           ->execute([$teacherId, $yearId]);

        $upsertClass = db()->prepare(
            "INSERT INTO teacher_timetable (teacher_id, academic_year_id, day, period_no, class_id, section_id, subject_id, activity, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, 'active')"
        );
        $upsertMeeting = db()->prepare(
            "INSERT INTO teacher_timetable (teacher_id, academic_year_id, day, period_no, class_id, section_id, subject_id, activity, status)
             VALUES (?, ?, ?, ?, NULL, NULL, NULL, 'dept_meeting', 'active')"
        );
        $count = 0;
        foreach ($week as $dayIdx => $dayName) {
            for ($p = 0; $p < $periodsPerDay; $p++) {
                $val = trim($cells[$dayIdx][$p] ?? '');
                if ($val === '') {
                    continue;
                }
                if ($val === 'DEPT') {
                    $upsertMeeting->execute([$teacherId, $yearId, $dayIdx, $p]);
                    $count++;
                    continue;
                }
                [$classId, $secId, $subId] = array_pad(explode('|', $val), 3, 0);
                $classId = (int)$classId;
                $secId = (int)$secId;
                $subId = (int)$subId;
                if (!$classId || !$secId || !$subId) {
                    continue;
                }
                $upsertClass->execute([$teacherId, $yearId, $dayIdx, $p, $classId, $secId, $subId]);
                $count++;
            }
        }
        db()->commit();
        log_activity('update', 'timetable', "Updated {$count} timetable slots for teacher '{$teacher['name']}'");
        flash_set('success', 'Timetable saved (' . $count . ' slots).');
    } catch (Throwable $e) {
        db()->rollBack();
        flash_set('error', 'Could not save timetable: ' . $e->getMessage());
    }
    redirect('/timetable/index.php?teacher_id=' . $teacherId);
}

// ---- Load current timetable for the grid ----
$tt = db()->prepare(
    "SELECT tt.day, tt.period_no, tt.class_id, tt.section_id, tt.subject_id, tt.activity
     FROM teacher_timetable tt
     WHERE tt.teacher_id = ? AND tt.academic_year_id = ?"
);
$tt->execute([$teacherId, $yearId]);
$grid = []; // grid[day][period] = "classId|secId|subId" or "DEPT"
foreach ($tt->fetchAll() as $row) {
    if ((int)$row['period_no'] >= 0 && (int)$row['period_no'] < $periodsPerDay) {
        $grid[(int)$row['day']][(int)$row['period_no']] =
            $row['activity'] ? 'DEPT' : ($row['class_id'] . '|' . $row['section_id'] . '|' . $row['subject_id']);
    }
}

// Build option label map keyed by "classId|secId|subId"
$optMap = [];
foreach ($assignments as $a) {
    $optMap[$a['class_id'] . '|' . $a['section_id'] . '|' . $a['subject_id']] =
        $a['class_name'] . ' - ' . $a['section_name'] . ' · ' . $a['subject_name'];
}
// Also map grid values to names for read-only display (in case assignment was removed)
$gt = db()->prepare(
    "SELECT tt.day, tt.period_no, tt.class_id, tt.activity,
            c.name AS class_name, s.name AS section_name, sub.name AS subject_name
     FROM teacher_timetable tt
     LEFT JOIN classes c ON c.id = tt.class_id
     LEFT JOIN sections s ON s.id = tt.section_id
     LEFT JOIN subjects sub ON sub.id = tt.subject_id
     WHERE tt.teacher_id = ? AND tt.academic_year_id = ?"
);
$gt->execute([$teacherId, $yearId]);
$ttLabels = [];
foreach ($gt->fetchAll() as $r) {
    $ttLabels[(int)$r['day']][(int)$r['period_no']] = [
        'label'    => $r['activity'] ? 'Department Meeting' : ($r['class_name'] . ' - ' . $r['section_name'] . ' · ' . $r['subject_name']),
        'class_id' => $r['class_id'] === null ? 0 : (int)$r['class_id'],
    ];
}

$todayIdx = (int)date('N'); // 1=Mon..7=Sun -> only highlight 1-5

require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex align-items-center gap-2">
        <?php if ($teacher['photo']): ?>
            <img src="<?= e(url('/uploads/photos/' . rawurlencode($teacher['photo']))) ?>" class="avatar-sm" style="object-fit:cover;" alt="">
        <?php else: ?>
            <span class="avatar-sm d-inline-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary"><i class="fas fa-user"></i></span>
        <?php endif; ?>
        <div>
            <h5 class="mb-0"><?= $canEdit ? 'Timetable: ' : 'My ' ?><?= e($teacher['name']) ?></h5>
            <div class="text-muted small"><?= $week[1] ?> – <?= $week[5] ?> · Period 0 – <?= $periodsPerDay - 1 ?></div>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if ($isAdmin): ?>
            <form method="get" class="d-flex align-items-center">
                <select name="teacher_id" class="form-select form-select-sm" onchange="this.form.submit()" style="min-width:220px;">
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= (int)$t['id'] === $teacherId ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
        <a href="<?= url('/timetable/print.php?teacher_id=' . $teacherId) ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Print or download this timetable">
            <i class="fas fa-print me-1"></i>Print / Download
        </a>
    </div>
</div>

<?php if ($canEdit && !$assignments): ?>
    <div class="alert alert-warning py-2 small">
        <i class="fas fa-triangle-exclamation me-2"></i>This teacher has no active assignments for the current academic year.
        <a href="<?= url('/assignments/index.php?teacher_id=' . $teacherId) ?>" class="text-primary">Assign classes & subjects first</a>.
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="fas fa-calendar-week me-2 text-primary"></i>Weekly Timetable</span>
        <span class="small text-muted">Today highlighted in blue</span>
    </div>
    <div class="card-body p-0 overflow-auto">
        <?php if ($canEdit): ?>
        <form method="post">
            <?= csrf_field() ?>
            <table class="table table-bordered align-middle mb-0 text-center">
                <thead class="table-light">
                    <tr>
                        <th style="min-width:110px;">Period</th>
                        <?php foreach ($week as $dayIdx => $dayName): ?>
                            <th class="<?= $dayIdx === $todayIdx ? 'table-primary' : '' ?>" style="min-width:150px;"><?= e($dayName) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php for ($p = 0; $p < $periodsPerDay; $p++): ?>
                        <tr>
                            <td class="fw-semibold text-start">Period <?= $p ?></td>
                            <?php foreach ($week as $dayIdx => $dayName): ?>
                                <?php $key = $grid[$dayIdx][$p] ?? ''; ?>
                                <td class="<?= $dayIdx === $todayIdx ? 'table-primary' : '' ?>">
                                    <select name="cell[<?= $dayIdx ?>][<?= $p ?>]" class="form-select form-select-sm">
                                        <option value="">— free —</option>
                                        <option value="DEPT" <?= $key === 'DEPT' ? 'selected' : '' ?>>Department Meeting</option>
                                        <?php foreach ($assignments as $a): ?>
                                            <?php $optVal = $a['class_id'] . '|' . $a['section_id'] . '|' . $a['subject_id']; ?>
                                            <option value="<?= e($optVal) ?>" <?= $key === $optVal ? 'selected' : '' ?>>
                                                <?= e($a['class_name'] . ' - ' . $a['section_name'] . ' · ' . $a['subject_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ($key !== ''): ?>
                                        <?php $cid = (int)explode('|', $key)[0]; $ct = cell_period_time($cid, $p, $classOrderById, $scheduleA, $scheduleB); ?>
                                        <?php if ($ct !== ''): ?><div class="small text-muted mt-1"><?= e($ct) ?></div><?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                        <?php if (isset($breaksByAfter[$p])): $br = $breaksByAfter[$p]; ?>
                            <tr>
                                <td colspan="<?= count($week) + 1 ?>" class="text-center bg-light py-1">
                                    <i class="fas fa-mug-hot me-1 text-info"></i><span class="small"><?= e(break_entry_note($br, $scheduleA, $scheduleB)) ?></span>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endfor; ?>
                </tbody>
            </table>
            <div class="card-footer bg-white d-flex align-items-center gap-2">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save me-2"></i>Save Timetable</button>
                <span class="text-muted small">Leave a cell as “— free —” to clear it. Cells draw from this teacher’s active assignments.</span>
            </div>
        </form>
        <?php else: ?>
            <table class="table table-hover align-middle mb-0 text-center">
                <thead class="table-light">
                    <tr>
                        <th style="min-width:110px;">Period</th>
                        <?php foreach ($week as $dayIdx => $dayName): ?>
                            <th class="<?= $dayIdx === $todayIdx ? 'table-primary' : '' ?>" style="min-width:140px;"><?= e($dayName) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php for ($p = 0; $p < $periodsPerDay; $p++): ?>
                        <tr>
                            <td class="fw-semibold">Period <?= $p ?></td>
                            <?php foreach ($week as $dayIdx => $dayName): ?>
                                <?php $label = $ttLabels[$dayIdx][$p] ?? null; ?>
                                <td class="<?= $dayIdx === $todayIdx ? 'table-primary' : '' ?>">
                                    <?php if ($label && !empty($label['label'])): ?>
                                        <span class="badge bg-primary bg-opacity-10 text-primary"><?= e($label['label']) ?></span>
                                        <?php $ct = cell_period_time((int)$label['class_id'], $p, $classOrderById, $scheduleA, $scheduleB); ?>
                                        <?php if ($ct !== ''): ?><div class="small text-muted mt-1"><?= e($ct) ?></div><?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                        <?php if (isset($breaksByAfter[$p])): $br = $breaksByAfter[$p]; ?>
                            <tr>
                                <td colspan="<?= count($week) + 1 ?>" class="text-center bg-light py-1">
                                    <i class="fas fa-mug-hot me-1 text-info"></i><span class="small"><?= e(break_entry_note($br, $scheduleA, $scheduleB)) ?></span>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endfor; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>