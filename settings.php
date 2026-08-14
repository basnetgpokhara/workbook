<?php
/**
 * School / System settings (super admin only).
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['super_admin']);
require_permission('manage_settings');

$page_title = 'School Settings';
$active = 'settings';

$logoError = '';
$faviconError = '';
$principalSigError = '';
$saved = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $fields = [
        'school_name'    => trim($_POST['school_name'] ?? ''),
        'school_address' => trim($_POST['school_address'] ?? ''),
        'school_phone'   => trim($_POST['school_phone'] ?? ''),
        'school_email'   => trim($_POST['school_email'] ?? ''),
        'session_timeout'=> (string)max(300, (int)($_POST['session_timeout'] ?? 3600)),
        'max_upload_size'=> (string)max(1, (int)($_POST['max_upload_size'] ?? 10)),
        'periods_per_day' => (string)max(1, (int)($_POST['periods_per_day'] ?? 10)),
        'principal_name' => trim($_POST['principal_name'] ?? ''),
        // ---- Home page customization ----
        'home_stats_title' => trim($_POST['home_stats_title'] ?? 'Trusted across the school'),
        'home_hero1_badge' => trim($_POST['home_hero1_badge'] ?? 'Digital Lesson Planning'),
        'home_hero1_title' => trim($_POST['home_hero1_title'] ?? 'Plan lessons digitally. Share workbooks & worksheets with ease.'),
        'home_hero1_sub'   => trim($_POST['home_hero1_sub'] ?? 'Replace the paper workbook with a modern, secure platform where teachers plan daily lessons and manage worksheets by class, subject, section and period.'),
        'home_hero2_badge' => trim($_POST['home_hero2_badge'] ?? 'Smart Worksheet Repository'),
        'home_hero2_title' => trim($_POST['home_hero2_title'] ?? 'A digital repository for every class & subject.'),
        'home_hero2_sub'   => trim($_POST['home_hero2_sub'] ?? 'Upload, approve and download worksheets — practice sheets, tests, projects and assignments — searchable and tied to your fixed timetable.'),
        'home_hero3_badge' => trim($_POST['home_hero3_badge'] ?? 'Secure & Role-Based'),
        'home_hero3_title' => trim($_POST['home_hero3_title'] ?? 'One platform. Three roles — Super Admin, Admin, Teacher.'),
        'home_hero3_sub'   => trim($_POST['home_hero3_sub'] ?? 'Full control for administrators, focused daily teaching for teachers, and a safe approval workflow in between.'),
        'home_about_title' => trim($_POST['home_about_title'] ?? 'A complete hub for our school'),
        'home_about_sub'   => trim($_POST['home_about_sub'] ?? 'Our digital Workbook & Worksheet Management System helps teachers keep a daily record of every lesson, stay consistent with their fixed timetable, and share the right worksheets with the right classes — all in one place.'),
        'home_wb_title'    => trim($_POST['home_wb_title'] ?? 'Every lesson, logged and approved.'),
        'home_wb_sub'      => trim($_POST['home_wb_sub'] ?? 'Teachers create structured daily lesson plans, submit them for review, get them approved, and print or export any lesson in seconds.'),
        'home_ws_title'    => trim($_POST['home_ws_title'] ?? 'Right worksheet, right class, right day.'),
        'home_ws_sub'      => trim($_POST['home_ws_sub'] ?? 'From practice sheets to unit tests — upload once, and it is organized, searchable and downloadable by class, subject, teacher and topic.'),
    ];
    foreach ($fields as $k => $v) {
        set_setting($k, $v);
    }

    // Bell schedules: two class-level groups ("a"/"b") + the class order_no split.
    $ppd = max(1, (int)($_POST['periods_per_day'] ?? 10));
    $san = static function (string $field) use ($ppd): array {
        $out = [];
        for ($p = 0; $p < $ppd; $p++) {
            $t       = trim($_POST[$field][$p] ?? '');
            $out[]   = preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $t) ? $t : '';
        }
        return $out;
    };
    set_setting('schedule_a_name', trim($_POST['schedule_a_name'] ?? '') ?: 'Primary (Nursery – Grade 6)');
    set_setting('schedule_b_name', trim($_POST['schedule_b_name'] ?? '') ?: 'Secondary (Grade 7–12)');
    set_setting('period_schedule_split_order_no', (string)max(1, (int)($_POST['period_schedule_split_order_no'] ?? 9)));
    set_setting('schedule_a_start_times', json_encode($san('period_a_start_time')));
    set_setting('schedule_a_end_times',   json_encode($san('period_a_end_time')));
    set_setting('schedule_b_start_times', json_encode($san('period_b_start_time')));
    set_setting('schedule_b_end_times',   json_encode($san('period_b_end_time')));

    // Breaks between periods (set separately for each class group: a = lower, b = higher)
    $afterOpts     = range(0, max(0, $ppd - 2));
    $breakAfters   = $_POST['break_after'] ?? [];
    $breakALabels  = $_POST['break_a_label'] ?? [];
    $breakAMins    = $_POST['break_a_minutes'] ?? [];
    $breakBLabels  = $_POST['break_b_label'] ?? [];
    $breakBMins    = $_POST['break_b_minutes'] ?? [];
    $breaks        = [];
    $seen = [];
    foreach ($breakAfters as $i => $after) {
        $after = (int)$after;
        if (!in_array($after, $afterOpts, true) || isset($seen[$after])) { continue; }
        $seen[$after] = true;
        $aLabel = trim((string)($breakALabels[$i] ?? ''));
        $bLabel = trim((string)($breakBLabels[$i] ?? ''));
        if ($aLabel === '' && $bLabel === '') { continue; }
        $breaks[] = [
            'after'    => $after,
            'a_label'  => $aLabel,
            'a_minutes'=> max(1, min(999, (int)($breakAMins[$i] ?? 1))),
            'b_label'  => $bLabel,
            'b_minutes'=> max(1, min(999, (int)($breakBMins[$i] ?? 1))),
        ];
    }
    set_setting('period_breaks', json_encode($breaks));

    // Logo upload
    if (!empty($_FILES['school_logo']['name']) && $_FILES['school_logo']['error'] === UPLOAD_ERR_OK) {
        [$ok, $res] = upload_file($_FILES['school_logo'], PHOTO_UPLOAD_DIR, ALLOWED_PHOTO_EXTENSIONS, MAX_UPLOAD_SIZE);
        if ($ok) {
            set_setting('school_logo', $res);
        } else {
            $logoError = $res;
        }
    }

    // Favicon upload (PNG / ICO / GIF)
    if (!empty($_FILES['school_favicon']['name']) && $_FILES['school_favicon']['error'] === UPLOAD_ERR_OK) {
        [$ok, $res] = upload_file($_FILES['school_favicon'], PHOTO_UPLOAD_DIR, ['png', 'ico', 'gif'], MAX_UPLOAD_SIZE);
        if ($ok) {
            set_setting('school_favicon', $res);
        } else {
            $faviconError = $res;
        }
    }

    // Principal signature upload
    if (!empty($_FILES['principal_signature']['name']) && $_FILES['principal_signature']['error'] === UPLOAD_ERR_OK) {
        [$ok, $res] = upload_file($_FILES['principal_signature'], PHOTO_UPLOAD_DIR, ALLOWED_PHOTO_EXTENSIONS, MAX_UPLOAD_SIZE);
        if ($ok) {
            set_setting('principal_signature', $res);
        } else {
            $principalSigError = $res;
        }
    }

    log_activity('update', 'settings', 'School settings updated');
    $saved = true;
}

require __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <?php if ($saved): ?>
            <div class="alert alert-success py-2 small"><i class="fas fa-check-circle me-2"></i>Settings saved successfully.</div>
        <?php endif; ?>
        <?php if ($logoError): ?>
            <div class="alert alert-danger py-2 small"><?= e($logoError) ?></div>
        <?php endif; ?>
        <?php if ($faviconError): ?>
            <div class="alert alert-danger py-2 small"><?= e($faviconError) ?></div>
        <?php endif; ?>
        <?php if ($principalSigError): ?>
            <div class="alert alert-danger py-2 small"><?= e($principalSigError) ?></div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold"><i class="fas fa-school me-2 text-primary"></i>School Information</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">School Name</label>
                            <input type="text" name="school_name" class="form-control" value="<?= e(get_setting('school_name')) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Phone</label>
                            <input type="text" name="school_phone" class="form-control" value="<?= e(get_setting('school_phone')) ?>">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Address</label>
                            <input type="text" name="school_address" class="form-control" value="<?= e(get_setting('school_address')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" name="school_email" class="form-control" value="<?= e(get_setting('school_email')) ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold"><i class="fas fa-image me-2 text-primary"></i>Logo &amp; Favicon</div>
                <div class="card-body">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">School Logo</label>
                            <?php $logo = get_setting('school_logo'); ?>
                            <?php if ($logo): ?>
                                <img src="<?= e(url('/uploads/photos/' . rawurlencode($logo))) ?>" class="d-block mb-2" style="max-height:80px;" alt="">
                            <?php endif; ?>
                            <input type="file" name="school_logo" class="form-control" accept="image/*">
                            <div class="form-text">Shown in the sidebar, landing page, login screen and printed lesson plans. Upload a new one to replace; leave empty to keep.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Favicon (browser tab icon)</label>
                            <?php $favicon = get_setting('school_favicon'); ?>
                            <?php if ($favicon): ?>
                                <img src="<?= e(url('/uploads/photos/' . rawurlencode($favicon))) ?>" class="d-block mb-2 border rounded p-1" style="max-height:48px;" alt="">
                            <?php endif; ?>
                            <input type="file" name="school_favicon" class="form-control" accept="image/png,image/x-icon,image/gif">
                            <div class="form-text">Small icon in the browser tab. PNG, ICO or GIF. Upload a new one to replace; leave empty to keep.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold"><i class="fas fa-pen-nib me-2 text-primary"></i>Principal Signature</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Principal Name</label>
                            <input type="text" name="principal_name" class="form-control" value="<?= e(get_setting('principal_name')) ?>">
                            <div class="form-text">Shown under the principal's signature on printed lesson plans.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Principal Signature (image)</label>
                            <?php $psig = get_setting('principal_signature'); ?>
                            <?php if ($psig): ?>
                                <img src="<?= e(url('/uploads/photos/' . rawurlencode($psig))) ?>" class="d-block mb-2" style="max-height:64px; background:#f2f4f8; border:1px solid #e3e8ef; border-radius:.4rem;" alt="">
                            <?php endif; ?>
                            <input type="file" name="principal_signature" class="form-control" accept="image/*">
                            <div class="form-text">Upload the principal's handwritten signature. Prints on every lesson plan. Leave empty to keep the current one.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold"><i class="fas fa-gear me-2 text-primary"></i>System Settings</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Session Timeout (seconds)</label>
                            <input type="number" name="session_timeout" class="form-control" min="300" value="<?= e(get_setting('session_timeout', '3600')) ?>">
                            <div class="form-text">Minimum 300 seconds. A cron/system task can enforce this; currently used for reference.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Max Upload Size (MB)</label>
                            <input type="number" name="max_upload_size" class="form-control" min="1" value="<?= e(get_setting('max_upload_size', '10')) ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold"><i class="fas fa-clock me-2 text-primary"></i>Bell Schedules (per class level)</div>
                <div class="card-body">
                    <?php
                    $ppd     = max(1, (int)get_setting('periods_per_day', '10'));
                    $split   = max(1, (int)get_setting('period_schedule_split_order_no', '9'));
                    $sA      = period_schedule_times('a');
                    $sB      = period_schedule_times('b');
                    $maxPpd  = 12;
                    $classes = db()->query("SELECT id, name, order_no FROM classes ORDER BY order_no")->fetchAll();
                    ?>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Periods per day</label>
                            <input type="number" name="periods_per_day" id="periods_per_day" class="form-control" min="1" max="<?= $maxPpd ?>" value="<?= (int)$ppd ?>">
                            <div class="form-text">Period 0 … (count − 1).</div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Class split (which classes use which schedule)</label>
                            <select name="period_schedule_split_order_no" class="form-select">
                                <?php foreach ($classes as $ci): ?>
                                    <option value="<?= (int)$ci['order_no'] ?>" <?= $split === (int)$ci['order_no'] ? 'selected' : '' ?>>
                                        Up to &amp; incl. <?= e($ci['name']) ?> → <?= e($sA['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Classes at this level and below use the first schedule; classes above it use the second schedule.</div>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">First schedule name (lower classes)</label>
                            <input type="text" name="schedule_a_name" class="form-control" value="<?= e($sA['name']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Second schedule name (higher classes)</label>
                            <input type="text" name="schedule_b_name" class="form-control" value="<?= e($sB['name']) ?>">
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle" style="min-width:640px;">
                            <thead class="table-light">
                                <tr>
                                    <th class="small">Period</th>
                                    <th class="small"><?= e($sA['name']) ?> start</th>
                                    <th class="small"><?= e($sA['name']) ?> end</th>
                                    <th class="small"><?= e($sB['name']) ?> start</th>
                                    <th class="small"><?= e($sB['name']) ?> end</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php for ($p = 0; $p < $maxPpd; $p++): ?>
                                    <tr class="period-row" data-p="<?= $p ?>" <?= $p < $ppd ? '' : 'style="display:none"' ?>>
                                        <td class="fw-semibold">P<?= $p ?></td>
                                        <td><input type="time" name="period_a_start_time[<?= $p ?>]" class="form-control form-control-sm" style="width:120px;" value="<?= e($sA['start'][$p] ?? '') ?>"></td>
                                        <td><input type="time" name="period_a_end_time[<?= $p ?>]" class="form-control form-control-sm" style="width:120px;" value="<?= e($sA['end'][$p] ?? '') ?>"></td>
                                        <td><input type="time" name="period_b_start_time[<?= $p ?>]" class="form-control form-control-sm" style="width:120px;" value="<?= e($sB['start'][$p] ?? '') ?>"></td>
                                        <td><input type="time" name="period_b_end_time[<?= $p ?>]" class="form-control form-control-sm" style="width:120px;" value="<?= e($sB['end'][$p] ?? '') ?>"></td>
                                    </tr>
                                <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="form-text mt-2">Set the start &amp; end clocks for each period in both schedules. In the timetable, every cell shows the time for the schedule of the class in that cell.</div>

                    <hr>
                    <h6 class="fw-bold small">Breaks between periods <span class="text-muted fw-normal">(set a separate break for each class group at the same boundary)</span></h6>
                    <div id="breakList" class="mb-2">
                        <?php foreach (period_breaks() as $br): ?>
                            <div class="break-row border rounded p-2 mb-2">
                                <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                                    <select name="break_after[]" class="form-select form-select-sm" style="width:auto;">
                                        <?php for ($j = 0; $j <= max(0, $ppd - 2); $j++): ?>
                                            <option value="<?= $j ?>" <?= (int)$br['after'] === $j ? 'selected' : '' ?>>after Period <?= $j ?></option>
                                        <?php endfor; ?>
                                    </select>
                                    <div class="small text-muted fw-semibold" style="min-width:150px;"><?= e($sA['name']) ?> (lower)</div>
                                    <input type="text" name="break_a_label[]" class="form-control form-control-sm" style="width:200px;" placeholder="e.g. Tiffin break" value="<?= e($br['a_label']) ?>">
                                    <input type="number" name="break_a_minutes[]" class="form-control form-control-sm" style="width:80px;" min="1" value="<?= (int)$br['a_minutes'] ?>">
                                    <span class="small text-muted">min</span>
                                    <button type="button" class="btn btn-sm btn-outline-danger break-remove"><i class="fas fa-xmark"></i></button>
                                </div>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <span style="width:auto;"></span>
                                    <div class="small text-muted fw-semibold" style="min-width:150px;"><?= e($sB['name']) ?> (higher)</div>
                                    <input type="text" name="break_b_label[]" class="form-control form-control-sm" style="width:200px;" placeholder="e.g. Ten minutes break" value="<?= e($br['b_label']) ?>">
                                    <input type="number" name="break_b_minutes[]" class="form-control form-control-sm" style="width:80px;" min="1" value="<?= (int)$br['b_minutes'] ?>">
                                    <span class="small text-muted">min</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" id="breakAdd" data-aname="<?= e($sA['name']) ?>" data-bname="<?= e($sB['name']) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-plus me-1"></i>Add break</button>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold"><i class="fas fa-house me-2 text-primary"></i>Home Page Customization</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Stats Section Title (over the data cards)</label>
                        <input type="text" name="home_stats_title" class="form-control" value="<?= e(get_setting('home_stats_title', 'Trusted across the school')) ?>">
                    </div>

                    <hr>
                    <h6 class="fw-bold">Hero Slides</h6>
                    <?php for ($s = 1; $s <= 3; $s++): ?>
                        <div class="border rounded-3 p-3 mb-3">
                            <label class="form-label small fw-semibold">Slide <?= $s ?> — Eyebrow / Badge</label>
                            <input type="text" name="home_hero<?= $s ?>_badge" class="form-control mb-2" value="<?= e(get_setting("home_hero{$s}_badge", $s === 1 ? 'Digital Lesson Planning' : ($s === 2 ? 'Smart Worksheet Repository' : 'Secure & Role-Based'))) ?>">
                            <label class="form-label small fw-semibold">Headline</label>
                            <input type="text" name="home_hero<?= $s ?>_title" class="form-control mb-2" value="<?= e(get_setting("home_hero{$s}_title", $s === 1 ? 'Plan lessons digitally. Share workbooks & worksheets with ease.' : ($s === 2 ? 'A digital repository for every class & subject.' : 'One platform. Three roles.'))) ?>">
                            <label class="form-label small fw-semibold">Sub-text</label>
                            <textarea name="home_hero<?= $s ?>_sub" class="form-control" rows="2"><?= e(get_setting("home_hero{$s}_sub", '')) ?></textarea>
                        </div>
                    <?php endfor; ?>

                    <hr>
                    <h6 class="fw-bold">About Section</h6>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Title</label>
                        <input type="text" name="home_about_title" class="form-control" value="<?= e(get_setting('home_about_title', 'A complete hub for our school')) ?>">
                        <label class="form-label small fw-semibold mt-2">Text</label>
                        <textarea name="home_about_sub" class="form-control" rows="2"><?= e(get_setting('home_about_sub', '')) ?></textarea>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Workbook Section Title</label>
                            <input type="text" name="home_wb_title" class="form-control" value="<?= e(get_setting('home_wb_title', 'Every lesson, logged and approved.')) ?>">
                            <label class="form-label small fw-semibold mt-2">Workbook Section Text</label>
                            <textarea name="home_wb_sub" class="form-control" rows="2"><?= e(get_setting('home_wb_sub', '')) ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Worksheet Section Title</label>
                            <input type="text" name="home_ws_title" class="form-control" value="<?= e(get_setting('home_ws_title', 'Right worksheet, right class, right day.')) ?>">
                            <label class="form-label small fw-semibold mt-2">Worksheet Section Text</label>
                            <textarea name="home_ws_sub" class="form-control" rows="2"><?= e(get_setting('home_ws_sub', '')) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Save Settings</button>
        </form>
    </div>
</div>
<script>
(function () {
    var num = document.getElementById('periods_per_day');
    if (!num) { return; }
    function apply() {
        var n = parseInt(num.value, 10) || 0;
        document.querySelectorAll('.period-row').forEach(function (r) {
            r.style.display = parseInt(r.getAttribute('data-p'), 10) < n ? '' : 'none';
        });
    }
    num.addEventListener('input', apply);
    apply();

    // ---- Breaks between periods: add / remove rows ----
    var breakList = document.getElementById('breakList');
    var breakAdd  = document.getElementById('breakAdd');

    function breakRowHtml() {
        var n = parseInt(num.value, 10) || 10;
        var opts = '';
        for (var j = 0; j < n - 1; j++) {
            opts += '<option value="' + j + '">after Period ' + j + '</option>';
        }
        var aName = (breakAdd ? breakAdd.getAttribute('data-aname') || 'Lower classes' : 'Lower classes');
        var bName = (breakAdd ? breakAdd.getAttribute('data-bname') || 'Higher classes' : 'Higher classes');
        var div = document.createElement('div');
        div.className = 'break-row border rounded p-2 mb-2';
        div.innerHTML =
            '<div class="d-flex flex-wrap gap-2 align-items-center mb-1">' +
                '<select name="break_after[]" class="form-select form-select-sm" style="width:auto;">' + opts + '</select>' +
                '<div class="small text-muted fw-semibold" style="min-width:150px;">' + aName + ' (lower)</div>' +
                '<input type="text" name="break_a_label[]" class="form-control form-control-sm" style="width:200px;" placeholder="e.g. Tiffin break">' +
                '<input type="number" name="break_a_minutes[]" class="form-control form-control-sm" style="width:80px;" min="1" value="40">' +
                '<span class="small text-muted">min</span>' +
                '<button type="button" class="btn btn-sm btn-outline-danger break-remove"><i class="fas fa-xmark"></i></button>' +
            '</div>' +
            '<div class="d-flex flex-wrap gap-2 align-items-center">' +
                '<span style="width:auto;"></span>' +
                '<div class="small text-muted fw-semibold" style="min-width:150px;">' + bName + ' (higher)</div>' +
                '<input type="text" name="break_b_label[]" class="form-control form-control-sm" style="width:200px;" placeholder="e.g. Ten minutes break">' +
                '<input type="number" name="break_b_minutes[]" class="form-control form-control-sm" style="width:80px;" min="1" value="10">' +
                '<span class="small text-muted">min</span>' +
            '</div>';
        return div;
    }

    if (breakAdd) {
        breakAdd.addEventListener('click', function () {
            if (breakList) { breakList.appendChild(breakRowHtml()); }
        });
    }
    if (breakList) {
        breakList.addEventListener('click', function (e) {
            var removeBtn = e.target.closest ? e.target.closest('.break-remove') : null;
            if (removeBtn && removeBtn.closest('.break-row')) {
                removeBtn.closest('.break-row').remove();
            }
        });
    }
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
