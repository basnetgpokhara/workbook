<?php
/**
 * Teacher Management: list, create, edit, delete, toggle status, photo upload.
 * Creating a teacher also creates the associated login account (users + teachers).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['super_admin', 'admin']);
require_permission('manage_teachers');

$page_title = 'Teachers';
$active = 'teachers';

$roleTeacher = db()->query("SELECT id FROM roles WHERE slug = 'teacher' LIMIT 1")->fetchColumn();

function handle_photo(?array $photo): array
{
    if (!empty($photo) && $photo['error'] === UPLOAD_ERR_OK) {
        return upload_file($photo, PHOTO_UPLOAD_DIR, ALLOWED_PHOTO_EXTENSIONS, MAX_UPLOAD_SIZE);
    }
    return [true, ''];
}

function handle_signature(?array $file): array
{
    if (!empty($file) && $file['error'] === UPLOAD_ERR_OK) {
        return upload_file($file, PHOTO_UPLOAD_DIR, ALLOWED_PHOTO_EXTENSIONS, MAX_UPLOAD_SIZE);
    }
    return [true, ''];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $name   = trim($_POST['name'] ?? '');
    $email  = strtolower(trim($_POST['email'] ?? ''));
    $phone  = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $department_id = $_POST['department_id'] ? (int)$_POST['department_id'] : null;
    $qualification = trim($_POST['qualification'] ?? '');
    $designation   = trim($_POST['designation'] ?? '');
    $join_date     = $_POST['join_date'] ?? null;

    if ($action === 'create') {
        if ($name === '' || $email === '' || strlen($password) < 6) {
            flash_set('error', 'Name, email and a password of at least 6 characters are required.');
            redirect('/teachers/index.php');
        }
        $emailSt = db()->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
        $emailSt->execute([$email]);
        if ($emailSt->fetchColumn() > 0) {
            flash_set('error', 'A user with that email already exists.');
            redirect('/teachers/index.php');
        }
        [$ok, $photo] = handle_photo($_FILES['photo'] ?? null);
        if (!$ok) {
            flash_set('error', $photo);
            redirect('/teachers/index.php');
        }
        [$sigOk, $signature] = handle_signature($_FILES['signature'] ?? null);
        if (!$sigOk) {
            flash_set('error', $signature);
            redirect('/teachers/index.php');
        }
        try {
            db()->beginTransaction();
            $st = db()->prepare(
                "INSERT INTO users (name, email, phone, password, role_id, status, photo)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $status = $_POST['status'] === 'inactive' ? 'inactive' : 'active';
            $st->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), (int)$roleTeacher, $status, $photo ?: null]);
            $userId = (int)db()->lastInsertId();

            db()->prepare(
                "INSERT INTO teachers (user_id, department_id, qualification, designation, join_date, signature)
                 VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([$userId, $department_id, $qualification, $designation, $join_date ?: null, $signature ?: null]);

            db()->commit();
            log_activity('create', 'teachers', "Created teacher '{$name}' ({$email})");
            flash_set('success', 'Teacher created successfully. They can now login.');
        } catch (Throwable $e) {
            db()->rollBack();
            flash_set('error', 'Could not create teacher: ' . ($e->getMessage() ?? 'unknown error'));
        }
        redirect('/teachers/index.php');
    }

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $tSt = db()->prepare("SELECT * FROM teachers WHERE id = ?");
        $tSt->execute([$id]);
        $teacher = $tSt->fetch();
        if (!$teacher) {
            flash_set('error', 'Teacher not found.');
            redirect('/teachers/index.php');
        }
        $emailSt = db()->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?");
        $emailSt->execute([$email, $teacher['user_id']]);
        if ($emailSt->fetchColumn() > 0) {
            flash_set('error', 'A user with that email already exists.');
            redirect('/teachers/index.php');
        }
        [$ok, $photo] = handle_photo($_FILES['photo'] ?? null);
        if (!$ok) {
            flash_set('error', $photo);
            redirect('/teachers/index.php');
        }
        [$sigOk, $signature] = handle_signature($_FILES['signature'] ?? null);
        if (!$sigOk) {
            flash_set('error', $signature);
            redirect('/teachers/index.php');
        }
        try {
            db()->beginTransaction();
            $status = $_POST['status'] === 'inactive' ? 'inactive' : 'active';
            if ($password !== '') {
                $st = db()->prepare("UPDATE users SET name=?, email=?, phone=?, status=?, photo=COALESCE(?, photo), password=? WHERE id=?");
                $st->execute([$name, $email, $phone, $status, $photo ?: null, password_hash($password, PASSWORD_DEFAULT), $teacher['user_id']]);
            } else {
                $st = db()->prepare("UPDATE users SET name=?, email=?, phone=?, status=?, photo=COALESCE(?, photo) WHERE id=?");
                $st->execute([$name, $email, $phone, $status, $photo ?: null, $teacher['user_id']]);
            }
            db()->prepare(
                "UPDATE teachers SET department_id=?, qualification=?, designation=?, join_date=?, signature=COALESCE(?, signature) WHERE id=?"
            )->execute([$department_id, $qualification, $designation, $join_date ?: null, $signature ?: null, $id]);
            db()->commit();
            log_activity('update', 'teachers', "Updated teacher '{$name}'");
            flash_set('success', 'Teacher updated successfully.');
        } catch (Throwable $e) {
            db()->rollBack();
            flash_set('error', 'Could not update teacher.');
        }
        redirect('/teachers/index.php');
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $tSt = db()->prepare("SELECT user_id FROM teachers WHERE id = ?");
        $tSt->execute([$id]);
        $uid = $tSt->fetchColumn();
        if ($uid) {
            db()->prepare("UPDATE users SET status = IF(status='active','inactive','active') WHERE id = ?")->execute([$uid]);
            flash_set('success', 'Teacher status updated.');
        }
        redirect('/teachers/index.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $tSt = db()->prepare("SELECT user_id FROM teachers WHERE id = ?");
        $tSt->execute([$id]);
        $uid = $tSt->fetchColumn();
        if ($uid) {
            db()->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
            log_activity('delete', 'teachers', "Deleted teacher #{$id} (user #{$uid})");
            flash_set('success', 'Teacher deleted. Their workbooks, worksheets and assignments were removed.');
        }
        redirect('/teachers/index.php');
    }
}

// Edit mode
$editing = null;
if (isset($_GET['edit'])) {
    $st = db()->prepare(
        "SELECT t.*, u.name, u.email, u.phone, u.status, u.photo
         FROM teachers t JOIN users u ON u.id = t.user_id WHERE t.id = ?"
    );
    $st->execute([(int)$_GET['edit']]);
    $editing = $st->fetch() ?: null;
}

// Search
$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $st = db()->prepare(
        "SELECT t.*, u.name, u.email, u.phone, u.status, u.photo, d.name AS department_name
         FROM teachers t
         JOIN users u ON u.id = t.user_id
         LEFT JOIN departments d ON d.id = t.department_id
         WHERE u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?
         ORDER BY u.name"
    );
    $like = "%$q%";
    $st->execute([$like, $like, $like]);
    $list = $st->fetchAll();
} else {
    $list = db()->query(
        "SELECT t.*, u.name, u.email, u.phone, u.status, u.photo, d.name AS department_name,
                (SELECT COUNT(*) FROM teacher_assignments ta WHERE ta.teacher_id = t.id) AS assignment_count
         FROM teachers t
         JOIN users u ON u.id = t.user_id
         LEFT JOIN departments d ON d.id = t.department_id
         ORDER BY u.name"
    )->fetchAll();
}

$departments = db()->query("SELECT * FROM departments ORDER BY name")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-semibold">
                <i class="fas <?= $editing ? 'fa-pen' : 'fa-plus' ?> me-2 text-primary"></i>
                <?= $editing ? 'Edit Teacher' : 'Add New Teacher' ?>
            </div>
            <div class="card-body">
                <form method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                    <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>

                    <?php if ($editing && $editing['photo']): ?>
                        <div class="text-center mb-3">
                            <img src="<?= e(url('/uploads/photos/' . rawurlencode($editing['photo']))) ?>" class="rounded-circle" width="72" height="72" style="object-fit:cover;" alt="">
                        </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Full Name *</label>
                        <input type="text" name="name" class="form-control" value="<?= e($editing['name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Email *</label>
                        <input type="email" name="email" class="form-control" value="<?= e($editing['email'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" name="phone" class="form-control" value="<?= e($editing['phone'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Password <?= $editing ? '(leave blank to keep)' : '*' ?></label>
                        <input type="password" name="password" class="form-control" placeholder="<?= $editing ? '••••••••' : 'Min 6 characters' ?>" <?= $editing ? '' : 'required minlength="6"' ?>>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Department</label>
                        <select name="department_id" class="form-select">
                            <option value="">-- Select Department --</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= (int)$d['id'] ?>" <?= $editing && (int)$editing['department_id'] === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Qualification</label>
                        <input type="text" name="qualification" class="form-control" placeholder="e.g. B.Ed. Mathematics" value="<?= e($editing['qualification'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Designation</label>
                        <input type="text" name="designation" class="form-control" placeholder="e.g. Class Teacher" value="<?= e($editing['designation'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Join Date</label>
                        <div class="nepali-date">
                            <div class="input-group">
                                <input type="text" class="form-control ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                                <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                            </div>
                            <input type="hidden" name="join_date" class="ndp-ad" value="<?= e($editing['join_date'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select">
                            <option value="active" <?= !$editing || $editing['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= $editing && $editing['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Photo</label>
                        <input type="file" name="photo" class="form-control" accept="image/*">
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Signature (image)</label>
                        <?php if ($editing && $editing['signature']): ?>
                            <div class="mb-2">
                                <img src="<?= e(url('/uploads/photos/' . rawurlencode($editing['signature']))) ?>" style="max-height:64px; background:#f2f4f8; border:1px solid #e3e8ef; border-radius:.4rem;" alt="Signature">
                            </div>
                        <?php endif; ?>
                        <input type="file" name="signature" class="form-control" accept="image/*">
                        <div class="form-text">Upload the teacher's handwritten signature. It prints on their lesson plans. Leave empty to keep the current one.</div>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i><?= $editing ? 'Update Teacher' : 'Save Teacher' ?></button>
                    <?php if ($editing): ?><a href="<?= url('/teachers/index.php') ?>" class="btn btn-light">Cancel</a><?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span><i class="fas fa-chalkboard-user me-2 text-primary"></i>All Teachers (<?= count($list) ?>)</span>
                <form method="get" class="d-flex gap-2" style="max-width:280px;">
                    <input type="text" name="q" class="form-control form-control-sm" placeholder="Search name / email / phone" value="<?= e($q) ?>">
                    <button class="btn btn-sm btn-outline-primary"><i class="fas fa-magnifying-glass"></i></button>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Teacher</th><th>Department</th><th>Assignments</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <?php if (!$list): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No teachers found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($list as $row): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if ($row['photo']): ?>
                                                    <img src="<?= e(url('/uploads/photos/' . rawurlencode($row['photo']))) ?>" class="avatar-sm" style="object-fit:cover;" alt="">
                                                <?php else: ?>
                                                    <span class="avatar-sm d-inline-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary"><i class="fas fa-user" style="font-size:.75rem;"></i></span>
                                                <?php endif; ?>
                                                <div>
                                                    <div class="fw-semibold"><?= e($row['name']) ?></div>
                                                    <div class="text-muted small"><?= e($row['email']) ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?= e($row['department_name'] ?? '-') ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= (int)($row['assignment_count'] ?? 0) ?></span></td>
                                        <td><?= status_badge($row['status']) ?></td>
                                        <td class="text-end fc-nowrap">
                                            <a href="<?= url('/teachers/profile.php?id=' . $row['id']) ?>" class="btn btn-sm btn-outline-secondary" title="Profile"><i class="fas fa-eye"></i></a>
                                            <a href="<?= url('/teachers/index.php?edit=' . $row['id']) ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fas fa-pen"></i></a>
                                            <form method="post" class="d-inline" data-confirm="Toggle status?">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fas fa-toggle-on"></i></button>
                                            </form>
                                            <form method="post" class="d-inline" data-confirm="Delete teacher <?= e($row['name']) ?> and all their data?">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="fas fa-trash"></i></button>
                                            </form>
                                        </td>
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
