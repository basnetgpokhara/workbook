<?php
/**
 * Activity Logs viewer (admin / super admin).
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['super_admin', 'admin']);
require_permission('view_logs');

$page_title = 'Activity Logs';
$active = 'logs';

$f_module = $_GET['module'] ?? '';
$f_action = $_GET['action'] ?? '';
$f_user   = (int)($_GET['user_id'] ?? 0);
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 25;

$where = [];
$params = [];
if ($f_module !== '') { $where[] = "al.module = ?"; $params[] = $f_module; }
if ($f_action !== '') { $where[] = "al.action = ?"; $params[] = $f_action; }
if ($f_user) { $where[] = "al.user_id = ?"; $params[] = $f_user; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = db()->prepare("SELECT COUNT(*) FROM activity_logs al $whereSql");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
[$page, $offset, $totalPages] = paginate($page, $total, $perPage);

$st = db()->prepare(
    "SELECT al.*, u.name AS user_name
     FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id
     $whereSql ORDER BY al.id DESC LIMIT $perPage OFFSET $offset"
);
$st->execute($params);
$list = $st->fetchAll();

$modules = db()->query("SELECT DISTINCT module FROM activity_logs WHERE module IS NOT NULL ORDER BY module")->fetchAll();
$users = db()->query("SELECT id, name FROM users ORDER BY name")->fetchAll();

require __DIR__ . '/includes/header.php';
?>
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-6 col-md-3">
                <label class="form-label">Module</label>
                <select name="module" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($modules as $m): ?>
                        <option value="<?= e($m['module']) ?>" <?= $f_module === $m['module'] ? 'selected' : '' ?>><?= e($m['module']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label">Action</label>
                <input type="text" name="action" class="form-control form-control-sm" placeholder="e.g. login, approve" value="<?= e($f_action) ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label">User</label>
                <select name="user_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int)$u['id'] ?>" <?= $f_user === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <button class="btn btn-sm btn-primary"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="<?= url('/logs.php') ?>" class="btn btn-sm btn-light">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><span><span class="head-ico soft-primary"><i class="fas fa-clock-rotate-left"></i></span>Activity Logs (<?= $total ?>)</span></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th>#</th><th>User</th><th>Action</th><th>Module</th><th>Description</th><th>IP</th><th>Date</th></tr>
                </thead>
                <tbody>
                    <?php if (!$list): ?>
                        <tr><td colspan="7"><div class="empty-state"><i class="fas fa-clock-rotate-left"></i><p>No activity recorded for these filters.</p></div></td></tr>
                    <?php else: ?>
                        <?php foreach ($list as $row): ?>
                            <tr>
                                <td><?= (int)$row['id'] ?></td>
                                <td><?= e($row['user_name'] ?? '<system>') ?> <span class="text-muted small">(<?= e($row['role'] ?? '-') ?>)</span></td>
                                <td><span class="badge soft-muted"><?= e($row['action']) ?></span></td>
                                <td><?= e($row['module']) ?></td>
                                <td><?= e(mb_strimwidth($row['description'] ?? '', 0, 60, '…')) ?></td>
                                <td class="small text-muted"><?= e($row['ip_address']) ?></td>
                                <td class="fc-nowrap small"><?= format_datetime($row['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="card-footer py-3"><?= pagination_links($page, $totalPages) ?></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
