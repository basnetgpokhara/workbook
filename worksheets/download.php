<?php
/**
 * Secure worksheet file download (public).
 * Access: anyone (including visitors) may download files of published worksheets;
 * the owning teacher and admins may download files of any status.
 * Answer keys are restricted to the owner and admins.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$me = current_user() ?? [];
$isAdmin = in_array($me['role_slug'] ?? null, ['super_admin', 'admin'], true);
$isTeacher = ($me['role_slug'] ?? null) === 'teacher';

$worksheetId = (int)($_GET['id'] ?? 0);
$fileId      = (int)($_GET['file'] ?? 0);
$isAnswerKey = isset($_GET['key']);

$st = db()->prepare(
    "SELECT ws.*, t.user_id AS teacher_user_id FROM worksheets ws
     JOIN teachers t ON t.id = ws.teacher_id WHERE ws.id = ?"
);
$st->execute([$worksheetId]);
$ws = $st->fetch();

if (!$ws) {
    http_response_code(404);
    die('Worksheet not found.');
}

$isOwner = $isTeacher && (int)$ws['teacher_user_id'] === (int)($me['id'] ?? 0);

// Permission checks
if ($isAnswerKey) {
    if (!$isOwner && !$isAdmin) {
        http_response_code(403);
        die('You are not allowed to download the answer key.');
    }
    $path = $ws['answer_key'];
    $displayName = 'answer_key_' . $ws['worksheet_title'] . pathinfo($ws['answer_key'] ?? '', PATHINFO_EXTENSION);
    $displayName = preg_replace('/[^\w.\-]/', '_', $displayName);
} else {
    if ($ws['status'] !== 'published' && !$isOwner && !$isAdmin) {
        http_response_code(403);
        die('This worksheet is not published.');
    }
    $st = db()->prepare("SELECT * FROM worksheet_files WHERE id = ? AND worksheet_id = ?");
    $st->execute([$fileId, $worksheetId]);
    $file = $st->fetch();
    if (!$file) {
        http_response_code(404);
        die('File not found.');
    }
    $path = $file['file_path'];
    $displayName = $file['file_name'];
}

if (!$path) {
    http_response_code(404);
    die('File not available.');
}

// Only serve files stored in the worksheet upload directory (no traversal).
$fullPath = realpath(WORKSHEET_UPLOAD_DIR . '/' . basename($path));
if (!$fullPath || strpos($fullPath, realpath(WORKSHEET_UPLOAD_DIR)) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    die('File not found on disk.');
}

// Count the download once per file download (not for answer key).
if (!$isAnswerKey) {
    db()->prepare("UPDATE worksheets SET downloads_count = downloads_count + 1 WHERE id = ?")->execute([$worksheetId]);
}

$ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
$mimeTypes = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'zip'  => 'application/zip',
    'txt'  => 'text/plain',
];
$mime = $mimeTypes[$ext] ?? 'application/octet-stream';

// Force download rather than inline, so images don't display in the browser.
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $displayName . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
exit;
