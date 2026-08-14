<?php
/**
 * Academic Year Management (create, edit, set active, archive, delete).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['super_admin', 'admin']);
require_permission('manage_academic_years');

$page_title = 'Academic Years';
$active = 'academic_years';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $name   = trim($_POST['name'] ?? '');
    $start  = $_POST['start_date'] ?? null;
    $end    = $_POST['end_date'] ?? null;

    if ($action === 'create' && $name !== '') {
        try {
            db()->prepare("INSERT INTO academic_years (name, start_date, end_date) VALUES (?, ?, ?)")
               ->execute([$name, $start ?: null, $end ?: null]);
            log_activity('create', 'academic_years', "Created academic year '{$name}'");
            flash_set('success', 'Academic year created successfully.');
        } catch (Throwable $e) {
            flash_set('error', 'Could not create academic year. The name may already exist.');
        }
        redirect('/academic_years/index.php');
    }
    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        if ($name !== '') {
            try {
                db()->prepare("UPDATE academic_years SET name = ?, start_date = ?, end_date = ? WHERE id = ?")
                   ->execute([$name, $start ?: null, $end ?: null, $id]);
                log_activity('update', 'academic_years', "Updated academic year '{$name}'");
                flash_set('success', 'Academic year updated successfully.');
            } catch (Throwable $e) {
                flash_set('error', 'Could not update academic year.');
            }
        }
        redirect('/academic_years/index.php');
    }
    if ($action === 'set_active') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare("UPDATE academic_years SET is_active = 0")->execute();
        db()->prepare("UPDATE academic_years SET is_active = 1 WHERE id = ?")->execute([$id]);
        log_activity('set_active', 'academic_years', "Set academic year #{$id} as the active year");
        flash_set('success', 'Active academic year updated.');
        redirect('/academic_years/index.php');
    }
    if ($action === 'archive') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare("UPDATE academic_years SET status = 'archived', is_active = 0 WHERE id = ?")->execute([$id]);
        log_activity('archive', 'academic_years', "Archived academic year #{$id}");
        flash_set('success', 'Academic year archived.');
        redirect('/academic_years/index.php');
    }
    if ($action === 'restore') {
        db()->prepare("UPDATE academic_years SET status = 'active' WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        flash_set('success', 'Academic year restored.');
        redirect('/academic_years/index.php');
    }
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare("DELETE FROM academic_years WHERE id = ?")->execute([$id]);
        log_activity('delete', 'academic_years', "Deleted academic year #{$id}");
        flash_set('success', 'Academic year deleted successfully.');
        redirect('/academic_years/index.php');
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $st = db()->prepare("SELECT * FROM academic_years WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    $editing = $st->fetch() ?: null;
}
$list = db()->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-semibold">
                <i class="fas <?= $editing ? 'fa-pen' : 'fa-plus' ?> me-2 text-primary"></i>
                <?= $editing ? 'Edit Academic Year' : 'Add Academic Year' ?>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                    <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Year Name</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. 2027-2028"
                               value="<?= e($editing['name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Start Date</label>
                        <div class="nepali-date">
                            <div class="input-group">
                                <input type="text" class="form-control ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                                <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                            </div>
                            <input type="hidden" name="start_date" class="ndp-ad" value="<?= e($editing['start_date'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">End Date</label>
                        <div class="nepali-date">
                            <div class="input-group">
                                <input type="text" class="form-control ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                                <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fas fa-xmark"></i></button>
                            </div>
                            <input type="hidden" name="end_date" class="ndp-ad" value="<?= e($editing['end_date'] ?? '') ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i><?= $editing ? 'Update Year' : 'Save Year' ?></button>
                    <?php if ($editing): ?><a href="<?= url('/academic_years/index.php') ?>" class="btn btn-light">Cancel</a><?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span><i class="fas fa-calendar-days me-2 text-primary"></i>All Academic Years</span>
                <?php $activeYearName = db()->query("SELECT name FROM academic_years WHERE is_active = 1 LIMIT 1")->fetchColumn(); ?>
                <span class="badge bg-primary">Active: <?= e($activeYearName ?: 'None') ?></span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Name</th><th>Period</th><th>Current</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <?php if (!$list): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No academic years yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($list as $row): ?>
                                    <tr <?= $row['is_active'] ? 'class="table-primary"' : '' ?>>
                                        <td class="fw-semibold"><?= e($row['name']) ?></td>
                                        <td class="fc-nowrap"><?= format_date($row['start_date']) ?> &rarr; <?= format_date($row['end_date']) ?></td>
                                        <td>
                                            <?php if ($row['is_active']): ?>
                                                <span class="badge bg-primary"><i class="fas fa-check me-1"></i>Active</span>
                                            <?php else: ?>
                                                <form method="post" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="set_active">
                                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-primary">Make Active</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= status_badge($row['status']) ?></td>
                                        <td class="text-end fc-nowrap">
                                            <a href="<?= url('/academic_years/index.php?edit=' . $row['id']) ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-pen"></i></a>
                                            <?php if ($row['status'] === 'active'): ?>
                                                <form method="post" class="d-inline" data-confirm="Archive <?= e($row['name']) ?>?">
                                                    <?= csrf_field() ?><input type="hidden" name="action" value="archive"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Archive"><i class="fas fa-box-archive"></i></button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" class="d-inline" data-confirm="Restore <?= e($row['name']) ?>?">
                                                    <?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-success" title="Restore"><i class="fas fa-rotate-left"></i></button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="post" class="d-inline" data-confirm="Delete <?= e($row['name']) ?>? This removes its assignments.">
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
