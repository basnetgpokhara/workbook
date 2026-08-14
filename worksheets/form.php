<?php
/**
 * Worksheet create/edit form with file upload.
 * Teachers create/edit their own drafts; admins/super admins can edit any existing worksheet.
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
$editTeacherId = $teacherId;
$isAdminEdit = false;

$editing = null;
if (isset($_GET['id'])) {
    $st = db()->prepare("SELECT * FROM worksheets WHERE id = ?");
    $st->execute([(int)$_GET['id']]);
    $editing = $st->fetch() ?: null;
    $editTeacherId = $editing ? (int)$editing['teacher_id'] : 0;
    if (!$editing) {
        flash_set('error', 'Worksheet not found.');
        redirect('/worksheets/index.php');
    }
    if ($isTeacher) {
        if ((int)$editing['teacher_id'] !== $teacherId) {
            flash_set('error', 'You can only edit your own worksheets.');
            redirect('/worksheets/index.php');
        }
    } else {
        $isAdminEdit = true;
    }
} elseif (!$isTeacher) {
    flash_set('info', 'Only teachers create worksheets. Admins can edit an existing worksheet.');
    redirect('/worksheets/index.php');
}

// Teacher's assignments
$assignments = db()->prepare(
    "SELECT ta.*, c.name AS class_name, s.name AS section_name, sub.name AS subject_name,
            ay.id AS year_id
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

// Class / section / subject options (teachers = assignments; admins = all active).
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

// Teacher's fixed timetable (active year), keyed by weekday → period.
// Used to show that day's subjects for the worksheet once a Worksheet Date is chosen.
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

$cats = ['practice','homework','revision','class_test','unit_test','project','assignment','activity_sheet'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'save_draft';

    $class_id   = (int)($_POST['class_id'] ?? 0);
    $section_id = (int)($_POST['section_id'] ?? 0);
    $subject_id = (int)($_POST['subject_id'] ?? 0);
    $title      = trim($_POST['worksheet_title'] ?? '');

    $year_id = $editing ? (int)$editing['academic_year_id'] : 0;
    foreach ($assignments as $a) {
        if ((int)$a['class_id'] === $class_id && (int)$a['section_id'] === $section_id && (int)$a['subject_id'] === $subject_id) {
            $year_id = (int)$a['year_id'];
            break;
        }
    }
    if (!$year_id) {
        $year_id = (int)(db()->query("SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1")->fetchColumn());
    }

    $periodNo = isset($_POST['period_no']) && $_POST['period_no'] !== '' ? (int)$_POST['period_no'] : null;

    // Status: admins editing keep the existing status; teachers draft/submit normally.
    if ($isAdminEdit && $editing) {
        $newStatus = $editing['status'];
    } else {
        $newStatus = $action === 'submit' ? 'submitted' : 'draft';
    }

    $fields = [
        'academic_year_id' => $year_id,
        'class_id'   => $class_id,
        'section_id' => $section_id,
        'subject_id' => $subject_id,
        'worksheet_title' => $title,
        'category'   => in_array($_POST['category'] ?? '', $cats, true) ? $_POST['category'] : 'practice',
        'chapter'    => trim($_POST['chapter'] ?? ''),
        'topic'      => trim($_POST['topic'] ?? ''),
        'description'=> trim($_POST['description'] ?? ''),
        'instructions' => trim($_POST['instructions'] ?? ''),
        'difficulty' => in_array($_POST['difficulty'] ?? '', ['easy','medium','hard'], true) ? $_POST['difficulty'] : 'medium',
        'marks'      => (int)($_POST['marks'] ?? 0),
        'duration'   => trim($_POST['duration'] ?? ''),
        'publish_date' => $_POST['publish_date'] ?: null,
        'period_no'  => $periodNo,
        'expiry_date'  => $_POST['expiry_date'] ?: null,
        'status'     => $newStatus,
    ];

    if ($title === '' || !$class_id || !$section_id || !$subject_id) {
        flash_set('error', 'Worksheet title, class, section and subject are required.');
        redirect('/worksheets/' . ($editing ? 'form.php?id=' . $editing['id'] : 'form.php'));
    }

    // Only one worksheet per teacher + day + period.
    $publishDate = $fields['publish_date'];
    if ($periodNo && $publishDate) {
        $selfId = $editing ? (int)$editing['id'] : 0;
        $dc = db()->prepare("SELECT id FROM worksheets WHERE teacher_id = ? AND publish_date = ? AND period_no = ? AND id <> ? LIMIT 1");
        $dc->execute([$editTeacherId, $publishDate, $periodNo, $selfId]);
        $dupId = $dc->fetchColumn();
        if ($dupId) {
            flash_set('error', 'A worksheet already exists for this teacher on this day and period. Edit it instead.');
            redirect('/worksheets/view.php?id=' . (int)$dupId);
        }
    }

    // Validate + upload answer key
    $answerKey = '';
    if (!empty($_FILES['answer_key']['name']) && $_FILES['answer_key']['error'] === UPLOAD_ERR_OK) {
        [$ok, $res] = upload_file($_FILES['answer_key'], WORKSHEET_UPLOAD_DIR, ALLOWED_EXTENSIONS, MAX_UPLOAD_SIZE);
        if (!$ok) {
            flash_set('error', 'Answer key: ' . $res);
            redirect('/worksheets/' . ($editing ? 'form.php?id=' . $editing['id'] : 'form.php'));
        }
        $answerKey = $res;
    }

    try {
        db()->beginTransaction();

        if ($editing) {
            $set = implode(' = ?, ', array_keys($fields)) . ' = ?';
            $params = array_values($fields);
            if ($answerKey !== '') {
                $set .= ", answer_key = ?";
                $params[] = $answerKey;
            }
            $params[] = (int)$editing['id'];
            $params[] = $editTeacherId;
            db()->prepare("UPDATE worksheets SET $set WHERE id = ? AND teacher_id = ?")->execute($params);
            $worksheetId = (int)$editing['id'];
        } else {
            $cols = implode(', ', array_keys($fields));
            $marksSql = implode(', ', array_fill(0, count($fields), '?'));
            $params = array_values($fields);
            array_unshift($params, $teacherId); // teacher_id is the FIRST column, so it must be the FIRST param
            db()->prepare("INSERT INTO worksheets (teacher_id, $cols) VALUES (?, $marksSql)")->execute($params);
            $worksheetId = (int)db()->lastInsertId();

            if ($answerKey !== '') {
                db()->prepare("UPDATE worksheets SET answer_key = ? WHERE id = ?")->execute([$answerKey, $worksheetId]);
            }
        }

        // Upload worksheet files (multiple)
        $uploadedAny = false;
        if (!empty($_FILES['files']['name'][0]) && $_FILES['files']['name'][0] !== '') {
            foreach ($_FILES['files']['name'] as $i => $fname) {
                if ($_FILES['files']['error'][$i] !== UPLOAD_ERR_OK) {
                    continue;
                }
                if ($_FILES['files']['size'][$i] > MAX_UPLOAD_SIZE) {
                    throw new RuntimeException('One of the files exceeds the 10 MB limit.');
                }
                $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
                if (!in_array($ext, ALLOWED_EXTENSIONS, true)) {
                    throw new RuntimeException('File type "' . $ext . '" is not allowed.');
                }
                $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (!is_dir(WORKSHEET_UPLOAD_DIR)) {
                    mkdir(WORKSHEET_UPLOAD_DIR, 0775, true);
                }
                if (!move_uploaded_file($_FILES['files']['tmp_name'][$i], WORKSHEET_UPLOAD_DIR . '/' . $filename)) {
                    throw new RuntimeException('Failed to save uploaded file.');
                }
                db()->prepare(
                    "INSERT INTO worksheet_files (worksheet_id, file_name, file_path, file_size, mime_type) VALUES (?, ?, ?, ?, ?)"
                )->execute([$worksheetId, $fname, $filename, $_FILES['files']['size'][$i], $_FILES['files']['type'][$i] ?? '']);
                $uploadedAny = true;
            }
        }

        db()->commit();

        // Set primary file_path on create if any file uploaded
        if (!$editing && $uploadedAny) {
            $f = db()->prepare("SELECT file_path FROM worksheet_files WHERE worksheet_id = ? ORDER BY id LIMIT 1");
            $f->execute([$worksheetId]);
            $primary = $f->fetchColumn();
            if ($primary) {
                db()->prepare("UPDATE worksheets SET file_path = ? WHERE id = ?")->execute([$primary, $worksheetId]);
            }
        }

        log_activity($action === 'submit' ? 'submit' : ($editing ? 'update' : 'create'), 'worksheets',
            'Worksheet #' . $worksheetId . ' (' . ($action === 'submit' ? 'submitted for approval' : 'saved') . ')');
        flash_set($action === 'submit' ? 'success' : 'info',
            $action === 'submit' ? 'Worksheet submitted for admin approval.' : 'Worksheet saved as draft.');
    } catch (Throwable $e) {
        db()->rollBack();
        flash_set('error', 'Could not save worksheet: ' . ($e->getMessage() ?? 'unknown error'));
    }
    redirect('/worksheets/view.php?id=' . $worksheetId);
}

function wfv($k) {
    global $editing;
    return $editing[$k] ?? '';
}
function wsel($k, $v) {
    global $editing;
    return $editing && (int)$editing[$k] === (int)$v;
}

if (!$editing && !$assignments) {
    flash_set('error', 'You have no assignments for the active academic year. Please contact the admin.');
    redirect('/worksheets/index.php');
}

// Existing files (edit mode)
$existingFiles = [];
if ($editing) {
    $st = db()->prepare("SELECT * FROM worksheet_files WHERE worksheet_id = ? ORDER BY id");
    $st->execute([(int)$editing['id']]);
    $existingFiles = $st->fetchAll();
}

$page_title = $editing ? 'Edit Worksheet' : 'New Worksheet';
$active = 'worksheets';
require __DIR__ . '/../includes/header.php';
?>
<form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_draft">

    <div class="card mb-3">
        <div class="card-header bg-white fw-semibold"><i class="fas fa-circle-info me-2 text-primary"></i>Worksheet Details</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Worksheet Title *</label>
                    <input type="text" name="worksheet_title" class="form-control" placeholder="e.g. Integer Addition Practice" value="<?= e(wfv('worksheet_title')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Category</label>
                    <select name="category" class="form-select">
                        <?php foreach ($cats as $c): ?>
                            <option value="<?= $c ?>" <?= wfv('category') === $c || ($c === 'practice' && !wfv('category')) ? 'selected' : '' ?>><?= e(category_label($c)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Class *</label>
                    <select name="class_id" class="form-select" required>
                        <option value="">-- Select --</option>
                        <?php foreach ($classOpts as $cid => $cname): ?>
                            <option value="<?= (int)$cid ?>" <?= wsel('class_id', $cid) ? 'selected' : '' ?>><?= e($cname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Section *</label>
                    <select name="section_id" class="form-select" required>
                        <option value="">-- Select --</option>
                        <?php foreach ($sectionOpts as $sid => $sname): ?>
                            <option value="<?= (int)$sid ?>" <?= wsel('section_id', $sid) ? 'selected' : '' ?>><?= e($sname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Subject *</label>
                    <select name="subject_id" class="form-select" required>
                        <option value="">-- Select --</option>
                        <?php foreach ($subjectOpts as $sjid => $sjname): ?>
                            <option value="<?= (int)$sjid ?>" <?= wsel('subject_id', $sjid) ? 'selected' : '' ?>><?= e($sjname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Difficulty</label>
                    <select name="difficulty" class="form-select">
                        <?php foreach (['easy'=>'Easy','medium'=>'Medium','hard'=>'Hard'] as $k=>$v): ?>
                            <option value="<?= $k ?>" <?= wfv('difficulty') === $k || (!$editing && $k === 'medium') ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Chapter</label>
                    <input type="text" name="chapter" class="form-control" placeholder="e.g. Chapter 1: Integers" value="<?= e(wfv('chapter')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Topic</label>
                    <input type="text" name="topic" class="form-control" placeholder="e.g. Adding Integers" value="<?= e(wfv('topic')) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Total Marks</label>
                    <input type="number" name="marks" class="form-control" min="0" value="<?= e(wfv('marks') ?: 0) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Duration</label>
                    <input type="text" name="duration" class="form-control" placeholder="e.g. 30 minutes" value="<?= e(wfv('duration')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Worksheet Date *</label>
                    <div class="nepali-date">
                        <div class="input-group">
                            <input type="text" class="form-control ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                            <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                        </div>
                        <input type="hidden" name="publish_date" class="ndp-ad" value="<?= e(wfv('publish_date') ?: date('Y-m-d')) ?>" required>
                    </div>
                    <input type="hidden" name="period_no" id="period_no" value="<?= e(wfv('period_no') ?: '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Expiry Date</label>
                    <div class="nepali-date">
                        <div class="input-group">
                            <input type="text" class="form-control ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                            <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                        </div>
                        <input type="hidden" name="expiry_date" class="ndp-ad" value="<?= e(wfv('expiry_date')) ?>">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($ttByDay): ?>
        <div class="card mb-3" id="ttPanelCard">
            <div class="card-header bg-white fw-semibold">
                <i class="fas fa-calendar-week me-2 text-primary"></i>Subjects for this Day
                <span class="text-muted small fw-normal">— shows the classes/subjects on the Worksheet Date above; click a chip to set the subject</span>
            </div>
            <div class="card-body">
                <div class="small text-muted mb-2" id="ttDayLabel"></div>
                <div id="ttChips" class="d-flex flex-wrap gap-2"></div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card mb-3">
        <div class="card-header bg-white fw-semibold"><i class="fas fa-align-left me-2 text-primary"></i>Content</div>
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label small fw-semibold">Description</label>
                <textarea name="description" class="form-control" rows="3"><?= e(wfv('description')) ?></textarea>
            </div>
            <div class="mb-0">
                <label class="form-label small fw-semibold">Instructions</label>
                <textarea name="instructions" class="form-control" rows="3"><?= e(wfv('instructions')) ?></textarea>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header bg-white fw-semibold"><i class="fas fa-paperclip me-2 text-primary"></i>Attachments</div>
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label small fw-semibold">Worksheet File(s) (PDF, DOC, images, ZIP - max 10 MB each)</label>
                <input type="file" name="files[]" class="form-control" multiple accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif,.zip">
                <?php if ($editing): ?><div class="form-text">You can upload additional files. Files are attached below.</div><?php endif; ?>
            </div>
            <div class="mb-0">
                <label class="form-label small fw-semibold">Answer Key (optional file)</label>
                <input type="file" name="answer_key" class="form-control" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.txt">
                <?php if ($editing && $editing['answer_key']): ?>
                    <div class="form-text">Current answer key: <a href="<?= url('/worksheets/download.php?id=' . $editing['id'] . '&key=1') ?>" target="_blank"><?= e(basename($editing['answer_key'])) ?></a></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($existingFiles): ?>
        <div class="card mb-3">
            <div class="card-header bg-white fw-semibold">Uploaded Files (<?= count($existingFiles) ?>)</div>
            <div class="card-body">
                <div class="list-group">
                    <?php foreach ($existingFiles as $f): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-file me-2 text-muted"></i><?= e($f['file_name']) ?> <span class="text-muted small">(<?= file_size_human($f['file_size']) ?>)</span></span>
                            <a href="<?= url('/worksheets/download.php?id=' . $editing['id'] . '&file=' . $f['id']) ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-download"></i></a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="d-flex gap-2 mb-4">
        <?php if ($isAdminEdit): ?>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Update Worksheet</button>
            <a href="<?= url('/worksheets/index.php') ?>" class="btn btn-light">Cancel</a>
        <?php else: ?>
            <button type="submit" name="action" value="save_draft" class="btn btn-secondary"><i class="fas fa-file-circle-check me-2"></i>Save as Draft</button>
            <button type="submit" name="action" value="submit" class="btn btn-primary" data-confirm="Submit this worksheet for admin approval?"><i class="fas fa-paper-plane me-2"></i>Submit for Approval</button>
            <a href="<?= url('/worksheets/index.php') ?>" class="btn btn-light">Cancel</a>
        <?php endif; ?>
    </div>
</form>

<script>
// Show the subjects of the selected Worksheet Date (from the fixed timetable)
// and auto-fill the worksheet's class / section / subject from the chosen chip.
window.__WBT = <?= json_encode($ttByDay, JSON_UNESCAPED_UNICODE) ?>;
(function () {
    var chips = document.getElementById('ttChips');
    if (!window.__WBT || Object.keys(window.__WBT).length === 0 || !chips) {
        return;
    }
    var dateInput = document.querySelector('[name=publish_date]');
    var periodInput = document.getElementById('period_no');
    var classSel  = document.querySelector('[name=class_id]');
    var secSel    = document.querySelector('[name=section_id]');
    var subSel    = document.querySelector('[name=subject_id]');
    var dayLabel  = document.getElementById('ttDayLabel');
    var weeks = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    function render(dateStr) {
        var d = new Date(dateStr + 'T00:00:00');
        if (isNaN(d.getTime())) {
            dayLabel.textContent = '';
            chips.innerHTML = '';
            return;
        }
        var dnum = d.getDay(); // 1 = Mon .. 5 = Fri, 0 = Sun, 6 = Sat
        var slots = window.__WBT[dnum];
        if (dnum >= 1 && dnum <= 5) {
            dayLabel.textContent = 'Subjects scheduled on ' + weeks[dnum] + ':';
        } else {
            dayLabel.textContent = 'This date is a weekend (worksheets are for Mon–Fri).';
        }
        if (!slots) {
            chips.innerHTML = (dnum >= 1 && dnum <= 5)
                ? '<span class="text-muted small">No classes scheduled for this day.</span>'
                : '';
            return;
        }
        var html = '';
        Object.keys(slots).sort(function (a, b) { return a - b; }).forEach(function (p) {
            var s = slots[p];
            html += '<button type="button" class="btn btn-sm btn-outline-primary tt-chip" ' +
                    'data-period="' + p + '" data-class="' + s.class_id + '" data-section="' + s.section_id + '" data-subject="' + s.subject_id + '">' +
                    'P' + p + ' · ' + s.label + '</button>';
        });
        chips.innerHTML = html;
        // Re-highlight the period already selected (e.g. when editing an existing worksheet).
        var current = periodInput ? periodInput.value : '';
        Array.prototype.forEach.call(chips.querySelectorAll('.tt-chip'), function (x) {
            var on = current !== '' && x.getAttribute('data-period') === current;
            x.classList.toggle('btn-primary', on);
            x.classList.toggle('btn-outline-primary', !on);
        });
    }

    chips.addEventListener('click', function (ev) {
        var b = ev.target.closest('.tt-chip');
        if (!b) {
            return;
        }
        if (periodInput) { periodInput.value = b.getAttribute('data-period'); }
        if (classSel) { classSel.value = b.getAttribute('data-class'); }
        if (secSel)   { secSel.value = b.getAttribute('data-section'); }
        if (subSel)   { subSel.value = b.getAttribute('data-subject'); }
        Array.prototype.forEach.call(chips.querySelectorAll('.tt-chip'), function (x) {
            x.classList.toggle('btn-primary', x === b);
            x.classList.toggle('btn-outline-primary', x !== b);
        });
    });

    if (dateInput) {
        dateInput.addEventListener('change', function () { render(this.value); });
    }
    if (dateInput && dateInput.value) {
        render(dateInput.value);
    }
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
