<?php
/**
 * Class Management (list, create, edit, delete, toggle status).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['super_admin', 'admin']);
require_permission('manage_classes');

$page_title = 'Classes';
$active = 'classes';
$error = '';
$success = '';

// ---- Handle POST actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $name   = trim($_POST['name'] ?? '');
    $order  = (int)($_POST['order_no'] ?? 0);

    if ($action === 'create' && $name !== '') {
        try {
            $st = db()->prepare("INSERT INTO classes (name, order_no) VALUES (?, ?)");
            $st->execute([$name, $order]);
            log_activity('create', 'classes', "Created class '{$name}'");
            flash_set('success', 'Class created successfully.');
        } catch (Throwable $e) {
            flash_set('error', 'Could not create class. The name may already exist.');
        }
        redirect('/classes/index.php');
    }

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        if ($name !== '') {
            try {
                $st = db()->prepare("UPDATE classes SET name = ?, order_no = ? WHERE id = ?");
                $st->execute([$name, $order, $id]);
                log_activity('update', 'classes', "Updated class '{$name}'");
                flash_set('success', 'Class updated successfully.');
            } catch (Throwable $e) {
                flash_set('error', 'Could not update class.');
            }
        }
        redirect('/classes/index.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare("DELETE FROM classes WHERE id = ?")->execute([$id]);
        log_activity('delete', 'classes', "Deleted class ID {$id}");
        flash_set('success', 'Class deleted successfully.');
        redirect('/classes/index.php');
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $st = db()->prepare("UPDATE classes SET status = IF(status='active','inactive','active') WHERE id = ?");
        $st->execute([$id]);
        flash_set('success', 'Class status updated.');
        redirect('/classes/index.php');
    }
}

// ---- Edit mode ----
$editing = null;
if (isset($_GET['edit'])) {
    $st = db()->prepare("SELECT * FROM classes WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    $editing = $st->fetch() ?: null;
}

// ---- List ----
$list = db()->query("SELECT * FROM classes ORDER BY order_no, name")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-semibold">
                <i class="fas <?= $editing ? 'fa-pen' : 'fa-plus' ?> me-2 text-primary"></i>
                <?= $editing ? 'Edit Class' : 'Add New Class' ?>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                    <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Class Name</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. Grade 5"
                               value="<?= e($editing['name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Display Order</label>
                        <input type="number" name="order_no" class="form-control" min="0"
                               value="<?= e($editing['order_no'] ?? 0) ?>">
                        <div class="form-text">Classes are sorted by this number (Nursery = 1, Grade 12 = 15).</div>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i><?= $editing ? 'Update Class' : 'Save Class' ?></button>
                    <?php if ($editing): ?>
                        <a href="<?= url('/classes/index.php') ?>" class="btn btn-light">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span><i class="fas fa-school me-2 text-primary"></i>All Classes (<?= count($list) ?>)</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr><th>#</th><th>Name</th><th>Order</th><th>Status</th><th class="text-end">Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$list): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No classes yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($list as $row): ?>
                                    <tr>
                                        <td><?= (int)$row['id'] ?></td>
                                        <td class="fw-semibold"><?= e($row['name']) ?></td>
                                        <td><?= (int)$row['order_no'] ?></td>
                                        <td><?= status_badge($row['status']) ?></td>
                                        <td class="text-end fc-nowrap">
                                            <a href="<?= url('/classes/index.php?edit=' . $row['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-pen"></i></a>
                                            <form method="post" class="d-inline" data-confirm="Toggle the status of <?= e($row['name']) ?>?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="toggle">
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fas fa-toggle-on"></i></button>
                                            </form>
                                            <form method="post" class="d-inline" data-confirm="Delete class <?= e($row['name']) ?>? This will also remove its assignments.">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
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
