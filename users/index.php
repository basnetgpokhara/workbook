<?php
/**
 * User Management (super admin): create users, assign roles, reset passwords, toggle status.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['super_admin']);
require_permission('manage_users');

$page_title = 'Users & Roles';
$active = 'users';

$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name  = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $roleSlug = $_POST['role'] ?? '';
        $status = $_POST['status'] === 'inactive' ? 'inactive' : 'active';

        if ($name === '' || $email === '' || strlen($password) < 6 || !in_array($roleSlug, ['super_admin', 'admin', 'teacher'], true)) {
            flash_set('error', 'Name, email, role and a password of at least 6 characters are required.');
            redirect('/users/index.php');
        }
        $emailSt = db()->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
        $emailSt->execute([$email]);
        if ($emailSt->fetchColumn() > 0) {
            flash_set('error', 'A user with that email already exists.');
            redirect('/users/index.php');
        }
        $roleSt = db()->prepare("SELECT id FROM roles WHERE slug = ?");
        $roleSt->execute([$roleSlug]);
        $roleId = (int)$roleSt->fetchColumn();

        try {
            db()->beginTransaction();
            db()->prepare(
                "INSERT INTO users (name, email, phone, password, role_id, status) VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), $roleId, $status]);
            $userId = (int)db()->lastInsertId();

            if ($roleSlug === 'teacher') {
                db()->prepare("INSERT INTO teachers (user_id) VALUES (?)")->execute([$userId]);
            } elseif ($roleSlug === 'admin' || $roleSlug === 'super_admin') {
                db()->prepare("INSERT INTO admins (user_id) VALUES (?)")->execute([$userId]);
            }
            db()->commit();
            log_activity('create', 'users', "Created user '{$name}' ({$email}) with role {$roleSlug}");
            flash_set('success', 'User created successfully.');
        } catch (Throwable $e) {
            db()->rollBack();
            flash_set('error', 'Could not create user.');
        }
        redirect('/users/index.php');
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $roleSt = db()->prepare("SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?");
        $roleSt->execute([$id]);
        $targetRole = $roleSt->fetchColumn();
        if ($id !== (int)$me['id'] && $targetRole !== 'super_admin') {
            db()->prepare("UPDATE users SET status = IF(status='active','inactive','active') WHERE id = ?")->execute([$id]);
            flash_set('success', 'User status updated.');
        } else {
            flash_set('error', 'You cannot deactivate yourself or another super admin.');
        }
        redirect('/users/index.php');
    }

    if ($action === 'reset_password') {
        $id = (int)($_POST['id'] ?? 0);
        $password = $_POST['password'] ?? '';
        if (strlen($password) >= 6) {
            db()->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            log_activity('reset_password', 'users', 'Admin reset password for user #' . $id);
            flash_set('success', 'Password reset successfully.');
        } else {
            flash_set('error', 'Password must be at least 6 characters.');
        }
        redirect('/users/index.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $roleSt = db()->prepare("SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?");
        $roleSt->execute([$id]);
        $targetRole = $roleSt->fetchColumn();
        if ($id !== (int)$me['id'] && $targetRole !== 'super_admin') {
            db()->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            log_activity('delete', 'users', 'Deleted user #' . $id);
            flash_set('success', 'User deleted.');
        } else {
            flash_set('error', 'You cannot delete yourself or another super admin.');
        }
        redirect('/users/index.php');
    }
}

$roles = db()->query("SELECT * FROM roles ORDER BY id")->fetchAll();
$list = db()->query(
    "SELECT u.*, r.name AS role_name, r.slug AS role_slug,
            (SELECT COUNT(*) FROM teachers t WHERE t.user_id = u.id) AS is_teacher
     FROM users u JOIN roles r ON r.id = u.role_id
     ORDER BY u.id"
)->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-semibold"><i class="fas fa-plus me-2 text-primary"></i>Create User Account</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Full Name *</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Email *</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" name="phone" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Password *</label>
                        <input type="password" name="password" class="form-control" required minlength="6">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Role *</label>
                        <select name="role" class="form-select" required>
                            <option value="">-- Select Role --</option>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= e($r['slug']) ?>"><?= e($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-user-plus me-2"></i>Create User</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white fw-semibold"><i class="fas fa-users me-2 text-primary"></i>All Users (<?= count($list) ?>)</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>User</th><th>Role</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <?php foreach ($list as $u): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($u['name']) ?> <?= (int)$u['id'] === (int)$me['id'] ? '<span class="badge bg-primary ms-1">You</span>' : '' ?></div>
                                        <div class="text-muted small"><?= e($u['email']) ?></div>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?= e($u['role_name']) ?></span></td>
                                    <td><?= status_badge($u['status']) ?></td>
                                    <td class="text-end fc-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-warning" data-mdb-toggle="modal"
                                                data-mdb-target="#pwdModal" onclick="document.getElementById('pwdUserId').value=<?= (int)$u['id'] ?>">
                                            <i class="fas fa-key"></i>
                                        </button>
                                        <?php if ((int)$u['id'] !== (int)$me['id'] && $u['role_slug'] !== 'super_admin'): ?>
                                            <form method="post" class="d-inline" data-confirm="Toggle status?">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fas fa-toggle-on"></i></button>
                                            </form>
                                            <form method="post" class="d-inline" data-confirm="Delete user <?= e($u['name']) ?>?">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Reset password modal -->
<div class="modal fade" id="pwdModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="id" id="pwdUserId" value="">
                <div class="modal-header">
                    <h5 class="modal-title">Reset Password</h5>
                    <button type="button" class="btn-close" data-mdb-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label small fw-semibold">New Password *</label>
                    <input type="password" name="password" class="form-control" required minlength="6" placeholder="Min 6 characters">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-mdb-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
