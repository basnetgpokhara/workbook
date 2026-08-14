<?php
/**
 * Application Configuration
 * Teacher Workbook & Worksheet Management System
 */

// --- Database ---
define('DB_HOST', 'localhost');
define('DB_NAME', 'workbook_db');
define('DB_USER', 'root');
define('DB_PASS', '');

// --- Application ---
define('APP_NAME', 'Workbook & Worksheet Management');
define('APP_SHORT_NAME', 'SchoolWorkbook');
define('DEBUG', true);

// --- Base URL (computed from the document root so it works for any install path) ---
// e.g. app at htdocs/workbook => BASE_URL = '/workbook'
if (isset($_SERVER['DOCUMENT_ROOT'])) {
    $docRoot = rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'])), '/');
    $appRoot = str_replace('\\', '/', dirname(__DIR__));
    if ($docRoot && strpos($appRoot, $docRoot) === 0) {
        $basePath = substr($appRoot, strlen($docRoot));
    } else {
        $basePath = '';
    }
    define('BASE_URL', rtrim($basePath, '/'));
} else {
    define('BASE_URL', '');
}

// --- Uploads ---
define('UPLOAD_DIR', dirname(__DIR__) . '/uploads');
define('WORKSHEET_UPLOAD_DIR', UPLOAD_DIR . '/workbook_worksheets');
define('PHOTO_UPLOAD_DIR', UPLOAD_DIR . '/photos');

// Max single file upload size (10 MB)
define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024);

// Allowed worksheet upload extensions
define('ALLOWED_EXTENSIONS', ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif', 'zip', 'txt']);
define('ALLOWED_PHOTO_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif']);
