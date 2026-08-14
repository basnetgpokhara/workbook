<?php
/**
 * Notifications page for the current user.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$me = current_user();
$uid = (int)$me['id'];
$page_title = 'Notifications';
$active = 'notifications';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_all_read') {
        db()->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$uid]);
        flash_set('success', 'All notifications marked as read.');
    }
    if ($action === 'mark_read') {
        db()->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")
           ->execute([(int)($_POST['id'] ?? 0), $uid]);
    }
    redirect('/notifications.php');
}

// Mark a single notification read when opened via link
if (isset($_GET['read'])) {
    db()->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")
       ->execute([(int)$_GET['read'], $uid]);
    redirect('/notifications.php');
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$st = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ?");
$st->execute([$uid]);
$total = (int)$st->fetchColumn();

[$page, $offset, $totalPages] = paginate($page, $total, $perPage);

$st = db()->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT $perPage OFFSET $offset");
$st->execute([$uid]);
$list = $st->fetchAll();

$typeIcon = [
    'workbook_approved' => ['fa-circle-check', 'success'],
    'workbook_rejected' => ['fa-circle-xmark', 'danger'],
    'worksheet_published' => ['fa-file-circle-check', 'success'],
    'worksheet_rejected' => ['fa-file-circle-xmark', 'danger'],
    'assignment' => ['fa-user-tag', 'primary'],
];

require __DIR__ . '/includes/header.php';
?>
<div class="card">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="fas fa-bell me-2 text-primary"></i>All Notifications</span>
        <form method="post" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn btn-sm btn-outline-primary"><i class="fas fa-check-double me-1"></i>Mark all as read</button>
        </form>
    </div>
    <div class="card-body p-0">
        <?php if (!$list): ?>
            <div class="p-5 text-center text-muted">No notifications yet.</div>
        <?php else: ?>
            <div class="list-group list-group-flush">
                <?php foreach ($list as $n): ?>
                    <?php [$icon, $color] = $typeIcon[$n['type']] ?? ['fa-circle-dot', 'primary']; ?>
                    <div class="list-group-item d-flex gap-3 align-items-start <?= $n['is_read'] ? 'bg-white' : 'bg-primary bg-opacity-10' ?>">
                        <span class="badge bg-<?= $color ?> bg-opacity-10 text-<?= $color ?> d-inline-flex align-items-center justify-content-center mt-1" style="width:36px;height:36px;">
                            <i class="fas <?= $icon ?>"></i>
                        </span>
                        <div class="flex-grow-1">
                            <div class="fw-semibold"><?= e($n['title']) ?></div>
                            <div class="small text-muted"><?= e($n['message']) ?></div>
                            <div class="small text-muted" style="font-size:.72rem;"><?= format_datetime($n['created_at']) ?></div>
                        </div>
                        <?php if (!$n['is_read']): ?>
                            <a href="<?= url('/notifications.php?read=' . $n['id']) ?>" class="small text-primary text-decoration-none">Mark read</a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white py-3"><?= pagination_links($page, $totalPages) ?></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
