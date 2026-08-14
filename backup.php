<?php
/**
 * Database backup via mysqldump (super admin only).
 * Backups are stored as timestamped .sql files in /backups.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['super_admin']);
require_permission('manage_backup');

$page_title = 'Database Backup';
$active = 'backup';

$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $mysqldump = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
        if (!file_exists($mysqldump)) {
            $mysqldump = 'mysqldump';
        }
        $filename = 'backup_' . date('Ymd_His') . '.sql';
        $dest = $backupDir . '/' . $filename;

        $cmd = escapeshellarg($mysqldump)
            . ' -u' . escapeshellarg(DB_USER)
            . (DB_PASS !== '' ? ' -p' . escapeshellarg(DB_PASS) : '')
            . ' --databases ' . escapeshellarg(DB_NAME)
            . ' > ' . escapeshellarg($dest)
            . ' 2>&1';
        exec($cmd, $out, $code);

        if ($code === 0 && file_exists($dest) && filesize($dest) > 0) {
            log_activity('backup', 'backup', 'Created database backup ' . $filename);
            flash_set('success', 'Database backup created: ' . $filename);
        } else {
            flash_set('error', 'Backup failed. Check that mysqldump is available: ' . implode(' ', $out));
        }
    }

    if ($action === 'delete') {
        $name = basename($_POST['file'] ?? '');
        if (str_starts_with($name, 'backup_') && str_ends_with($name, '.sql')) {
            @unlink($backupDir . '/' . $name);
            flash_set('success', 'Backup ' . $name . ' deleted.');
        }
    }

    redirect('/backup.php');
}

// Download a backup file
if (isset($_GET['download'])) {
    $name = basename($_GET['download']);
    $path = $backupDir . '/' . $name;
    if (str_starts_with($name, 'backup_') && str_ends_with($name, '.sql') && is_file($path)) {
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
    flash_set('error', 'Backup file not found.');
    redirect('/backup.php');
}

// List backups
$backups = glob($backupDir . '/backup_*.sql') ?: [];
usort($backups, fn($a, $b) => filemtime($b) <=> filemtime($a));

// DB size
$dbSize = 0;
try {
    $row = db()->query("SELECT SUM(data_length + index_length) AS size FROM information_schema.tables WHERE table_schema = '" . DB_NAME . "'")->fetch();
    $dbSize = (float)($row['size'] ?? 0);
} catch (Throwable $e) {
}

require __DIR__ . '/includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body text-center">
                <div class="stat-icon mx-auto mb-3 soft-primary" style="width:64px;height:64px;font-size:1.6rem;">
                    <i class="fas fa-database"></i>
                </div>
                <h5 class="mb-1">Database: <?= e(DB_NAME) ?></h5>
                <div class="text-muted small mb-3">Size: <?= file_size_human($dbSize) ?> &nbsp;•&nbsp; Backups: <?= count($backups) ?></div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">
                    <button type="submit" class="btn btn-primary w-100" data-confirm="Create a fresh database backup now?">
                        <i class="fas fa-download me-2"></i>Create Backup Now
                    </button>
                </form>
                <div class="text-muted small mt-2">Backups are stored as .sql files on the server. It is recommended to back up daily.</div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><span><span class="head-ico soft-primary"><i class="fas fa-hard-drive"></i></span>Saved Backups</span></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>File</th><th>Size</th><th>Created</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            <?php if (!$backups): ?>
                                <tr><td colspan="4"><div class="empty-state"><i class="fas fa-database"></i><p>No backups yet — click “Create Backup Now”.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($backups as $path): ?>
                                    <tr>
                                        <td class="fw-semibold"><i class="fas fa-file-circle-check me-2 text-success"></i><?= e(basename($path)) ?></td>
                                        <td><?= file_size_human(filesize($path)) ?></td>
                                        <td><?= format_datetime(date('Y-m-d H:i:s', filemtime($path))) ?></td>
                                        <td class="text-end fc-nowrap">
                                            <a href="<?= url('/backup.php?download=' . rawurlencode(basename($path))) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-download"></i></a>
                                            <form method="post" class="d-inline" data-confirm="Delete backup <?= e(basename($path)) ?>?">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="file" value="<?= e(basename($path)) ?>">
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
<?php require __DIR__ . '/includes/footer.php'; ?>
