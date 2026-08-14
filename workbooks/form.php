<?php
/**
 * Workbook (Daily Lesson Plan) create/edit form.
 * Teachers create/edit their own drafts; admins/super admins can edit any existing plan.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$isAdmin = in_array($me['role_slug'], ['super_admin', 'admin'], true);
$isTeacher = $me['role_slug'] === 'teacher';
if (!$isAdmin && !$isTeacher) {
    flash_set('error', 'You do not have permission to access this page.');
    redirect('/dashboard.php');
}

$teacher = null;
$teacherId = 0;
if ($isTeacher) {
    $teacher = current_teacher();
    $teacherId = (int)$teacher['id'];
}
$editTeacherId = $teacherId; // teacher the workbook belongs to
$isAdminEdit = false;

$editing = null;
if (isset($_GET['id'])) {
    $st = db()->prepare("SELECT * FROM workbooks WHERE id = ?");
    $st->execute([(int)$_GET['id']]);
    $editing = $st->fetch() ?: null;
    $editTeacherId = $editing ? (int)$editing['teacher_id'] : 0;
    if (!$editing) {
        flash_set('error', 'Workbook not found.');
        redirect('/workbooks/index.php');
    }
    if ($isTeacher) {
        if ((int)$editing['teacher_id'] !== $teacherId) {
            flash_set('error', 'You can only edit your own workbooks.');
            redirect('/workbooks/index.php');
        }
    } else {
        $isAdminEdit = true;
    }
} elseif (!$isTeacher) {
    flash_set('info', 'Only teachers create lesson plans. Admins can edit an existing workbook.');
    redirect('/workbooks/index.php');
}

// Teacher's available assignments for the form (active academic year)
$assignments = db()->prepare(
    "SELECT ta.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name,
            ay.id AS year_id, ay.name AS year_name
     FROM teacher_assignments ta
     JOIN classes c ON c.id = ta.class_id
     JOIN sections s ON s.id = ta.section_id
     JOIN subjects sub ON sub.id = ta.subject_id
     JOIN academic_years ay ON ay.id = ta.academic_year_id
     WHERE ta.teacher_id = ? AND ta.status = 'active' AND ay.is_active = 1
     ORDER BY c.order_no"
);
$assignments->execute([$teacherId]);
$assignments = $assignments->fetchAll();

// Class / section / subject option lists (role-aware).
// Teachers see only their assigned options; admins see all active ones.
$classOpts = [];
$sectionOpts = [];
$subjectOpts = [];
if ($isTeacher) {
    foreach ($assignments as $a) {
        $classOpts[(int)$a['class_id']]     = $a['class_name'];
        $sectionOpts[(int)$a['section_id']] = $a['section_name'];
        $subjectOpts[(int)$a['subject_id']] = $a['subject_name'];
    }
} else {
    foreach (db()->query("SELECT id, name FROM classes WHERE status='active' ORDER BY order_no, name") as $r) { $classOpts[(int)$r['id']] = $r['name']; }
    foreach (db()->query("SELECT id, name FROM sections WHERE status='active' ORDER BY name") as $r) { $sectionOpts[(int)$r['id']] = $r['name']; }
    foreach (db()->query("SELECT id, name FROM subjects WHERE status='active' ORDER BY name") as $r) { $subjectOpts[(int)$r['id']] = $r['name']; }
}

// ---- Teacher's fixed weekly timetable (active year) for auto-fill ----
$ttByDay = [];
$activeYearId = (int)(db()->query("SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1")->fetchColumn());
if ($activeYearId) {
    $ttSt = db()->prepare(
        "SELECT tt.day, tt.period_no, tt.class_id, tt.section_id, tt.subject_id,
                c.name AS class_name, s.name AS section_name, sub.name AS subject_name
         FROM teacher_timetable tt
         JOIN classes c ON c.id = tt.class_id
         JOIN sections s ON s.id = tt.section_id
         JOIN subjects sub ON sub.id = tt.subject_id
         WHERE tt.teacher_id = ? AND tt.academic_year_id = ? AND tt.status = 'active'
         ORDER BY tt.day, tt.period_no"
    );
    $ttSt->execute([$teacherId, $activeYearId]);
    foreach ($ttSt->fetchAll() as $r) {
        $ttByDay[(int)$r['day']][(int)$r['period_no']] = [
            'class_id'   => (int)$r['class_id'],
            'section_id' => (int)$r['section_id'],
            'subject_id' => (int)$r['subject_id'],
            'label'      => $r['class_name'] . ' - ' . $r['section_name'] . ' · ' . $r['subject_name'],
        ];
    }
}

// Periods that ALREADY have a lesson plan for a given date —
// these are disabled in the timetable panel so the teacher cannot create them twice.
$busyByDate = [];
$bsy = db()->prepare("SELECT id, lesson_date, period FROM workbooks WHERE teacher_id = ?");
$bsy->execute([$editTeacherId]);
foreach ($bsy->fetchAll() as $bw) {
    if ($editing && (int)$editing['id'] === (int)$bw['id']) {
        continue; // the workbook currently being edited stays selectable
    }
    if ((int)$bw['lesson_date'] && preg_match('/([0-9]+)/', (string)$bw['period'], $bm)) {
        $busyByDate[$bw['lesson_date']][] = (int)$bm[1];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'save_draft';

    $lesson_date = $_POST['lesson_date'] ?? '';
    $class_id    = (int)($_POST['class_id'] ?? 0);
    $section_id  = (int)($_POST['section_id'] ?? 0);
    $subject_id  = (int)($_POST['subject_id'] ?? 0);

    // Pick academic year: existing workbook's year, else the selected assignment's year, else active year.
    $year_id = $editing ? (int)$editing['academic_year_id'] : 0;
    if (!$year_id) {
        foreach ($assignments as $a) {
            if ((int)$a['class_id'] === $class_id && (int)$a['section_id'] === $section_id && (int)$a['subject_id'] === $subject_id) {
                $year_id = (int)$a['year_id'];
                break;
            }
        }
    }
    if (!$year_id) {
        $year_id = (int)(db()->query("SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1")->fetchColumn());
    }

    // Status: admins editing keep the existing status; teachers draft/submit normally.
    if ($isAdminEdit && $editing) {
        $newStatus = $editing['status'];
    } else {
        $newStatus = $action === 'submit' ? 'submitted' : 'draft';
    }

    $fields = [
        'academic_year_id' => $year_id,
        'class_id'    => $class_id,
        'section_id'  => $section_id,
        'subject_id'  => $subject_id,
        'period'      => trim($_POST['period'] ?? ''),
        'lesson_date' => $lesson_date,
        'chapter'     => trim($_POST['chapter'] ?? ''),
        'topic'       => trim($_POST['topic'] ?? ''),
        'lesson_title'=> trim($_POST['lesson_title'] ?? ''),
        'study_material'   => trim($_POST['study_material'] ?? ''),
        'learning_objectives' => trim($_POST['learning_objectives'] ?? ''),
        'teaching_method' => trim($_POST['teaching_method'] ?? ''),
        'teaching_activity' => trim($_POST['teaching_activity'] ?? ''),
        'student_activity'  => trim($_POST['student_activity'] ?? ''),
        'assessment'  => trim($_POST['assessment'] ?? ''),
        'homework'    => trim($_POST['homework'] ?? ''),
        'remarks'     => trim($_POST['remarks'] ?? ''),
        'next_lesson_plan' => trim($_POST['next_lesson_plan'] ?? ''),
        'status'      => $newStatus,
    ];

    if ($lesson_date === '' || $fields['lesson_title'] === '' || !$class_id || !$section_id || !$subject_id) {
        flash_set('error', 'Lesson date, lesson title, class, section and subject are required.');
        redirect('/workbooks/' . ($editing ? 'form.php?id=' . $editing['id'] : 'form.php'));
    }

    // Server-side guard: only ONE lesson plan per teacher + day + period.
    if ($lesson_date !== '' && $fields['period'] !== '') {
        if (preg_match('/([0-9]+)/', $fields['period'], $pm)) {
            $perNum = (int)$pm[1];
            $ownId = $editing ? (int)$editing['id'] : 0;
            $any = db()->prepare("SELECT id, period FROM workbooks WHERE teacher_id = ? AND lesson_date = ?");
            $any->execute([$editTeacherId, $lesson_date]);
            foreach ($any->fetchAll() as $crow) {
                if ((int)$crow['id'] === $ownId) {
                    continue;
                }
                if (preg_match('/([0-9]+)/', (string)$crow['period'], $rm) && (int)$rm[1] === $perNum) {
                    flash_set('error', 'A lesson plan already exists for this day and period. Edit it instead of creating a new one.');
                    redirect('/workbooks/' . ($editing ? 'form.php?id=' . $editing['id'] : 'form.php'));
                }
            }
        }
    }

    try {
        if ($editing) {
            $set = implode(' = ?, ', array_keys($fields)) . ' = ?';
            $sql = "UPDATE workbooks SET $set WHERE id = ? AND teacher_id = ?";
            $params = array_values($fields);
            $params[] = (int)$editing['id'];
            $params[] = $editTeacherId;
            db()->prepare($sql)->execute($params);
            $workbookId = (int)$editing['id'];
            log_activity($action === 'submit' ? 'submit' : 'update', 'workbooks', 'Workbook #' . $workbookId . ' ' . ($action === 'submit' ? 'submitted for approval' : 'updated'));
        } else {
            $cols = implode(', ', array_keys($fields));
            $marks = implode(', ', array_fill(0, count($fields), '?'));
            $params = array_values($fields);
            array_unshift($params, $teacherId); // teacher_id is the FIRST column, so it must be the FIRST param
            $sql = "INSERT INTO workbooks (teacher_id, $cols) VALUES (?, $marks)";
            db()->prepare($sql)->execute($params);
            $workbookId = (int)db()->lastInsertId();
            log_activity($action === 'submit' ? 'submit' : 'create', 'workbooks', 'Workbook #' . $workbookId . ' ' . ($action === 'submit' ? 'submitted for approval' : 'created'));
        }
        flash_set($action === 'submit' ? 'success' : 'info', $action === 'submit' ? 'Workbook submitted for admin approval.' : 'Workbook saved as draft.');
    } catch (Throwable $e) {
        flash_set('error', 'Could not save the workbook: ' . ($e->getMessage() ?? 'unknown error'));
    }
    redirect('/workbooks/view.php?id=' . $workbookId);
}

// Value helper for the form
function fv($k) {
    global $editing, $_POST;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        return $_POST[$k] ?? '';
    }
    return $editing[$k] ?? '';
}
// Array helper for selects
function sel($k, $v) {
    global $editing;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        return isset($_POST[$k]) && (int)$_POST[$k] === (int)$v;
    }
    return $editing && (int)$editing[$k] === (int)$v;
}

if (!$editing && !$assignments) {
    flash_set('error', 'You have no assignments for the active academic year. Please contact the admin.');
    redirect('/workbooks/index.php');
}

$page_title = $editing ? 'Edit Lesson Plan' : 'New Lesson Plan';
$active = 'workbooks';
require __DIR__ . '/../includes/header.php';
?>
<form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_draft">

    <!-- Lesson meta -->
    <div class="card mb-3">
        <div class="card-header bg-white fw-semibold"><i class="fas fa-circle-info me-2 text-primary"></i>Lesson Details</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Lesson Date *</label>
                    <div class="nepali-date">
                        <div class="input-group">
                            <input type="text" class="form-control ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                            <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                        </div>
                        <input type="hidden" name="lesson_date" class="ndp-ad" value="<?= e(fv('lesson_date') ?: date('Y-m-d')) ?>" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Period</label>
                    <input type="text" name="period" class="form-control" placeholder="e.g. Period 3" value="<?= e(fv('period')) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Chapter</label>
                    <input type="text" name="chapter" class="form-control" placeholder="e.g. Chapter 1: Integers" value="<?= e(fv('chapter')) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Topic</label>
                    <input type="text" name="topic" class="form-control" placeholder="e.g. Adding Integers" value="<?= e(fv('topic')) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Class *</label>
                    <select name="class_id" class="form-select" required>
                        <option value="">-- Select --</option>
                        <?php foreach ($classOpts as $cid => $cname): ?>
                            <option value="<?= (int)$cid ?>" <?= sel('class_id', $cid) ? 'selected' : '' ?>><?= e($cname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Section *</label>
                    <select name="section_id" class="form-select" required>
                        <option value="">-- Select --</option>
                        <?php foreach ($sectionOpts as $sid => $sname): ?>
                            <option value="<?= (int)$sid ?>" <?= sel('section_id', $sid) ? 'selected' : '' ?>><?= e($sname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Subject *</label>
                    <select name="subject_id" class="form-select" required>
                        <option value="">-- Select --</option>
                        <?php foreach ($subjectOpts as $sjid => $sjname): ?>
                            <option value="<?= (int)$sjid ?>" <?= sel('subject_id', $sjid) ? 'selected' : '' ?>><?= e($sjname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Lesson Title *</label>
                    <input type="text" name="lesson_title" class="form-control" placeholder="e.g. Adding Integers" value="<?= e(fv('lesson_title')) ?>" required>
                </div>
            </div>
        </div>
    </div>

    <!-- Timetable slot -->
    <div class="card mb-3" id="ttPanelCard"<?= $ttByDay ? '' : ' style="display:none;"' ?>>
        <div class="card-header bg-white fw-semibold">
            <i class="fas fa-calendar-week me-2 text-primary"></i>Timetable Slot
            <span class="text-muted small fw-normal">— click a period to auto-fill class, section &amp; subject</span>
        </div>
        <div class="card-body">
            <div class="small text-muted mb-2" id="ttDayLabel"></div>
            <div id="ttChips" class="d-flex flex-wrap gap-2"></div>
        </div>
    </div>

    <!-- Plan content -->
    <div class="card mb-3">
        <div class="card-header bg-white fw-semibold"><i class="fas fa-list-check me-2 text-primary"></i>Lesson Plan</div>
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label small fw-semibold">Study Materials Used</label>
                <textarea name="study_material" class="form-control" rows="2"><?= e(fv('study_material')) ?></textarea>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Learning Objectives</label>
                <textarea name="learning_objectives" class="form-control" rows="2"><?= e(fv('learning_objectives')) ?></textarea>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Teaching Methodology</label>
                <textarea name="teaching_method" class="form-control" rows="2"><?= e(fv('teaching_method')) ?></textarea>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Teaching Activities</label>
                    <textarea name="teaching_activity" class="form-control" rows="3"><?= e(fv('teaching_activity')) ?></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Student Activities</label>
                    <textarea name="student_activity" class="form-control" rows="3"><?= e(fv('student_activity')) ?></textarea>
                </div>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Assessment Method</label>
                    <textarea name="assessment" class="form-control" rows="2"><?= e(fv('assessment')) ?></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Homework</label>
                    <textarea name="homework" class="form-control" rows="2"><?= e(fv('homework')) ?></textarea>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Remarks</label>
                    <textarea name="remarks" class="form-control" rows="2"><?= e(fv('remarks')) ?></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Next Lesson Plan</label>
                    <textarea name="next_lesson_plan" class="form-control" rows="2"><?= e(fv('next_lesson_plan')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <?php if ($isAdminEdit): ?>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Update Lesson Plan</button>
            <a href="<?= url('/workbooks/index.php') ?>" class="btn btn-light">Cancel</a>
        <?php else: ?>
            <button type="submit" name="action" value="save_draft" class="btn btn-secondary"><i class="fas fa-file-circle-check me-2"></i>Save as Draft</button>
            <button type="submit" name="action" value="submit" class="btn btn-primary" data-confirm="Submit this lesson plan for admin approval?"><i class="fas fa-paper-plane me-2"></i>Submit for Approval</button>
            <a href="<?= url('/workbooks/index.php') ?>" class="btn btn-light">Cancel</a>
        <?php endif; ?>
    </div>
</form>

<script>
// Fixed weekly timetable → auto-fill period / class / section / subject in the form.
window.__WBT = <?= json_encode($ttByDay, JSON_UNESCAPED_UNICODE) ?>;
// Periods per date that already have a lesson plan — these are disabled so they can't be created twice.
window.__WB_BUSY = <?= json_encode($busyByDate, JSON_UNESCAPED_UNICODE) ?>;
(function () {
    if (!window.__WBT || Object.keys(window.__WBT).length === 0) {
        return;
    }
    var dateInput = document.querySelector('[name=lesson_date]');
    var periodInput = document.querySelector('[name=period]');
    var classSel = document.querySelector('[name=class_id]');
    var secSel = document.querySelector('[name=section_id]');
    var subSel = document.querySelector('[name=subject_id]');
    var card = document.getElementById('ttPanelCard');
    var dayLabel = document.getElementById('ttDayLabel');
    var chips = document.getElementById('ttChips');
    var weeks = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    function renderDate(dateStr) {
        var d = new Date(dateStr + 'T00:00:00');
        if (isNaN(d.getTime())) {
            dayLabel.textContent = '';
            chips.innerHTML = '';
            return;
        }
        var dnum = d.getDay(); // 1 = Mon .. 5 = Fri, 0=Sun, 6=Sat
        var slots = window.__WBT[dnum];
        var busy = (window.__WB_BUSY && window.__WB_BUSY[dateStr]) ? window.__WB_BUSY[dateStr] : [];
        if (dnum >= 1 && dnum <= 5) {
            dayLabel.textContent = 'Fixed schedule for ' + weeks[dnum] + ' — periods already planned are disabled. Pick a remaining period.';
        } else {
            dayLabel.textContent = 'Selected date is a weekend (Mon–Fri only).';
        }
        if (!slots) {
            chips.innerHTML = (dnum >= 1 && dnum <= 5) ? '<span class="text-muted small">No classes scheduled for this day.</span>' : '';
            return;
        }
        var html = '';
        Object.keys(slots).sort(function (a, b) { return a - b; }).forEach(function (p) {
            var s = slots[p];
            var done = busy.indexOf(Number(p)) !== -1;
            html += '<button type="button" class="btn btn-sm tt-chip ' + (done ? 'btn-outline-secondary tt-done disabled' : 'btn-outline-primary') + '"'
                 + (done ? ' disabled' : '')
                 + ' data-period="' + p + '" data-class="' + s.class_id + '" data-section="' + s.section_id + '" data-subject="' + s.subject_id + '">'
                 + (done ? '<i class="fa-solid fa-circle-check text-success me-1"></i>Done · ' : 'P' + p + ' · ')
                 + s.label + '</button>';
        });
        chips.innerHTML = html;
    }

    chips.addEventListener('click', function (ev) {
        var b = ev.target.closest('.tt-chip');
        if (!b) { return; }
        if (periodInput) { periodInput.value = 'Period ' + b.getAttribute('data-period'); }
        if (classSel) { classSel.value = b.getAttribute('data-class'); }
        if (secSel) { secSel.value = b.getAttribute('data-section'); }
        if (subSel) { subSel.value = b.getAttribute('data-subject'); }
        Array.prototype.forEach.call(chips.querySelectorAll('.tt-chip'), function (x) {
            x.classList.toggle('btn-primary', x === b);
            x.classList.toggle('btn-outline-primary', x !== b);
        });
    });

    if (dateInput) {
        dateInput.addEventListener('change', function () { renderDate(this.value); });
    }
    if (dateInput && dateInput.value) {
        renderDate(dateInput.value);
    }
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
