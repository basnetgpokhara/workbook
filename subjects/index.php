<?php
/**
 * Subject Management.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['super_admin', 'admin']);
require_permission('manage_subjects');

$page_title = 'Subjects';
$active = 'subjects';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $name   = trim($_POST['name'] ?? '');
    $code   = trim($_POST['code'] ?? '');

    if ($action === 'create' && $name !== '') {
        try {
            db()->prepare("INSERT INTO subjects (name, code) VALUES (?, ?)")->execute([$name, $code]);
            log_activity('create', 'subjects', "Created subject '{$name}'");
            flash_set('success', 'Subject created successfully.');
        } catch (Throwable $e) {
            flash_set('error', 'Could not create subject. The name may already exist.');
        }
        redirect('/subjects/index.php');
    }
    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        if ($name !== '') {
            try {
                db()->prepare("UPDATE subjects SET name = ?, code = ? WHERE id = ?")->execute([$name, $code, $id]);
                log_activity('update', 'subjects', "Updated subject '{$name}'");
                flash_set('success', 'Subject updated successfully.');
            } catch (Throwable $e) {
                flash_set('error', 'Could not update subject.');
            }
        }
        redirect('/subjects/index.php');
    }
    if ($action === 'delete') {
        db()->prepare("DELETE FROM subjects WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        log_activity('delete', 'subjects', 'Deleted a subject');
        flash_set('success', 'Subject deleted successfully.');
        redirect('/subjects/index.php');
    }
    if ($action === 'toggle') {
        db()->prepare("UPDATE subjects SET status = IF(status='active','inactive','active') WHERE id = ?")
           ->execute([(int)($_POST['id'] ?? 0)]);
        flash_set('success', 'Subject status updated.');
        redirect('/subjects/index.php');
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $st = db()->prepare("SELECT * FROM subjects WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    $editing = $st->fetch() ?: null;
}
$list = db()->query("SELECT * FROM subjects ORDER BY name")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-semibold">
                <i class="fas <?= $editing ? 'fa-pen' : 'fa-plus' ?> me-2 text-primary"></i>
                <?= $editing ? 'Edit Subject' : 'Add New Subject' ?>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                    <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Subject Name</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. Mathematics"
                               value="<?= e($editing['name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Subject Code</label>
                        <input type="text" name="code" class="form-control" placeholder="e.g. MATH" maxlength="20"
                               value="<?= e($editing['code'] ?? '') ?>">
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i><?= $editing ? 'Update Subject' : 'Save Subject' ?></button>
                    <?php if ($editing): ?><a href="<?= url('/subjects/index.php') ?>" class="btn btn-light">Cancel</a><?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white fw-semibold">All Subjects (<?= count($list) ?>)</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>#</th><th>Name</th><th>Code</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <?php if (!$list): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No subjects yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($list as $row): ?>
                                    <tr>
                                        <td><?= (int)$row['id'] ?></td>
                                        <td class="fw-semibold"><?= e($row['name']) ?></td>
                                        <td><?= e($row['code'] ?: '-') ?></td>
                                        <td><?= status_badge($row['status']) ?></td>
                                        <td class="text-end fc-nowrap">
                                            <a href="<?= url('/subjects/index.php?edit=' . $row['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-pen"></i></a>
                                            <form method="post" class="d-inline" data-confirm="Toggle status?">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fas fa-toggle-on"></i></button>
                                            </form>
                                            <form method="post" class="d-inline" data-confirm="Delete subject <?= e($row['name']) ?>?">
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
