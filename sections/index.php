<?php
/**
 * Section Management.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['super_admin', 'admin']);
require_permission('manage_sections');

$page_title = 'Sections';
$active = 'sections';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $name   = trim($_POST['name'] ?? '');

    if ($action === 'create' && $name !== '') {
        try {
            db()->prepare("INSERT INTO sections (name) VALUES (?)")->execute([$name]);
            log_activity('create', 'sections', "Created section '{$name}'");
            flash_set('success', 'Section created successfully.');
        } catch (Throwable $e) {
            flash_set('error', 'Could not create section. The name may already exist.');
        }
        redirect('/sections/index.php');
    }
    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        if ($name !== '') {
            try {
                db()->prepare("UPDATE sections SET name = ? WHERE id = ?")->execute([$name, $id]);
                log_activity('update', 'sections', "Updated section '{$name}'");
                flash_set('success', 'Section updated successfully.');
            } catch (Throwable $e) {
                flash_set('error', 'Could not update section.');
            }
        }
        redirect('/sections/index.php');
    }
    if ($action === 'delete') {
        db()->prepare("DELETE FROM sections WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        log_activity('delete', 'sections', 'Deleted a section');
        flash_set('success', 'Section deleted successfully.');
        redirect('/sections/index.php');
    }
    if ($action === 'toggle') {
        db()->prepare("UPDATE sections SET status = IF(status='active','inactive','active') WHERE id = ?")
           ->execute([(int)($_POST['id'] ?? 0)]);
        flash_set('success', 'Section status updated.');
        redirect('/sections/index.php');
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $st = db()->prepare("SELECT * FROM sections WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    $editing = $st->fetch() ?: null;
}
$list = db()->query("SELECT * FROM sections ORDER BY name")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <span><span class="head-ico soft-primary"><i class="fas <?= $editing ? 'fa-pen' : 'fa-plus' ?>"></i></span><?= $editing ? 'Edit Section' : 'Add New Section' ?></span>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                    <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
                    <div class="mb-4">
                        <label class="form-label">Section Name</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. A" maxlength="10"
                               value="<?= e($editing['name'] ?? '') ?>" required>
                        <div class="form-text">Single letter or short label (A, B, C ...).</div>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-floppy-disk me-2"></i><?= $editing ? 'Update Section' : 'Save Section' ?></button>
                    <?php if ($editing): ?><a href="<?= url('/sections/index.php') ?>" class="btn btn-light">Cancel</a><?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">All Sections (<?= count($list) ?>)</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>#</th><th>Name</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <?php if (!$list): ?>
                                <tr><td colspan="4"><div class="empty-state"><i class="fas fa-table-columns"></i><p>No sections yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($list as $row): ?>
                                    <tr>
                                        <td><?= (int)$row['id'] ?></td>
                                        <td class="fw-semibold"><?= e($row['name']) ?></td>
                                        <td><?= status_badge($row['status']) ?></td>
                                        <td class="text-end fc-nowrap">
                                            <a href="<?= url('/sections/index.php?edit=' . $row['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-pen"></i></a>
                                            <form method="post" class="d-inline" data-confirm="Toggle status?">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fas fa-toggle-on"></i></button>
                                            </form>
                                            <form method="post" class="d-inline" data-confirm="Delete section <?= e($row['name']) ?>?">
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
