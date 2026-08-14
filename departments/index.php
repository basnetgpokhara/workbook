<?php
/**
 * Department Management.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['super_admin', 'admin']);
require_permission('manage_departments');

$page_title = 'Departments';
$active = 'departments';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $name   = trim($_POST['name'] ?? '');

    if ($action === 'create' && $name !== '') {
        try {
            db()->prepare("INSERT INTO departments (name) VALUES (?)")->execute([$name]);
            log_activity('create', 'departments', "Created department '{$name}'");
            flash_set('success', 'Department created successfully.');
        } catch (Throwable $e) {
            flash_set('error', 'Could not create department. The name may already exist.');
        }
        redirect('/departments/index.php');
    }
    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        if ($name !== '') {
            try {
                db()->prepare("UPDATE departments SET name = ? WHERE id = ?")->execute([$name, $id]);
                log_activity('update', 'departments', "Updated department '{$name}'");
                flash_set('success', 'Department updated successfully.');
            } catch (Throwable $e) {
                flash_set('error', 'Could not update department.');
            }
        }
        redirect('/departments/index.php');
    }
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare("UPDATE teachers SET department_id = NULL WHERE department_id = ?")->execute([$id]);
        db()->prepare("DELETE FROM departments WHERE id = ?")->execute([$id]);
        log_activity('delete', 'departments', 'Deleted a department');
        flash_set('success', 'Department deleted successfully.');
        redirect('/departments/index.php');
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $st = db()->prepare("SELECT * FROM departments WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    $editing = $st->fetch() ?: null;
}
$list = db()->query(
    "SELECT d.*, (SELECT COUNT(*) FROM teachers t WHERE t.department_id = d.id) AS teacher_count
     FROM departments d ORDER BY d.name"
)->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-semibold">
                <i class="fas <?= $editing ? 'fa-pen' : 'fa-plus' ?> me-2 text-primary"></i>
                <?= $editing ? 'Edit Department' : 'Add New Department' ?>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                    <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Department Name</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. Science"
                               value="<?= e($editing['name'] ?? '') ?>" required>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i><?= $editing ? 'Update Department' : 'Save Department' ?></button>
                    <?php if ($editing): ?><a href="<?= url('/departments/index.php') ?>" class="btn btn-light">Cancel</a><?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white fw-semibold">All Departments (<?= count($list) ?>)</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>#</th><th>Name</th><th>Teachers</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <?php if (!$list): ?>
                                <tr><td colspan="4" class="text-center text-muted py-4">No departments yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($list as $row): ?>
                                    <tr>
                                        <td><?= (int)$row['id'] ?></td>
                                        <td class="fw-semibold"><?= e($row['name']) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= (int)$row['teacher_count'] ?></span></td>
                                        <td class="text-end fc-nowrap">
                                            <a href="<?= url('/departments/index.php?edit=' . $row['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-pen"></i></a>
                                            <form method="post" class="d-inline" data-confirm="Delete department <?= e($row['name']) ?>?">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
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
