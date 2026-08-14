<?php
/**
 * Global helper functions
 */

require_once __DIR__ . '/nepali_date.php';

if (!function_exists('e')) {
    /** Escape output for safe HTML rendering (XSS protection). */
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/** Base application URL path (e.g. /workbook). */
function base_url(): string
{
    return defined('BASE_URL') ? BASE_URL : '';
}

/** Build an application-relative URL. */
function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

/** Redirect (relative to app root). */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

// ------------------------------------------------------------
// Flash messages
// ------------------------------------------------------------
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Render all pending flash messages and clear the queue. */
function flash_render(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $out = '';
    foreach ($_SESSION['flash'] as $f) {
        $out .= '<div class="alert alert-' . e($f['type']) . ' alert-dismissible fade show" role="alert">'
              . e($f['message'])
              . '<button type="button" class="btn-close" data-mdb-dismiss="alert" aria-label="Close"></button></div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

// ------------------------------------------------------------
// CSRF protection
// ------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$token)) {
        http_response_code(419);
        die('Invalid or expired security token. Please go back, refresh the page and try again.');
    }
}

// ------------------------------------------------------------
// Activity logging & notifications
// ------------------------------------------------------------
function log_activity(string $action, string $module, string $description): void
{
    $u = current_user();
    try {
        $st = db()->prepare(
            "INSERT INTO activity_logs (user_id, role, action, module, description, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $st->execute([
            $u['id'] ?? null,
            $u['role_slug'] ?? null,
            $action,
            $module,
            $description,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        // Never break the request because logging failed.
    }
}

function notify_user(int $userId, string $title, string $message, string $type = 'general'): void
{
    try {
        $st = db()->prepare("INSERT INTO notifications (user_id, type, title, message) VALUES (?, ?, ?, ?)");
        $st->execute([$userId, $type, $title, $message]);
    } catch (Throwable $e) {
    }
}

// ------------------------------------------------------------
// Settings
// ------------------------------------------------------------
function get_setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        try {
            $rows = db()->query("SELECT setting_key, setting_value FROM settings")->fetchAll();
            foreach ($rows as $r) {
                $cache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return $cache[$key] ?? $default;
}

function set_setting(string $key, string $value): void
{
    $st = db()->prepare(
        "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    );
    $st->execute([$key, $value]);
}

// ------------------------------------------------------------
// Per-class-level bell schedules (two groups: "a" and "b")
// Classes are matched to a group by their level (class.order_no).
// ------------------------------------------------------------

/** Return the bell-schedule group ('a' or 'b') for a class level (order_no). */
function period_schedule_group(int $classOrderNo): string
{
    $split = (int)get_setting('period_schedule_split_order_no', '9');
    return $classOrderNo <= $split ? 'a' : 'b';
}

/**
 * Return a schedule group's config: name + per-period start/end "HH:MM" arrays.
 * @return array{name:string,start:array,end:array}
 */
function period_schedule_times(string $group): array
{
    $group     = $group === 'b' ? 'b' : 'a';
    $prefix    = $group === 'b' ? 'schedule_b' : 'schedule_a';
    $defName   = $group === 'b' ? 'Secondary (Grade 7–12)' : 'Primary (Nursery – Grade 6)';
    return [
        'name'  => get_setting($prefix . '_name', $defName),
        'start' => json_decode((string)get_setting($prefix . '_start_times', '[]'), true) ?: [],
        'end'   => json_decode((string)get_setting($prefix . '_end_times', '[]'), true) ?: [],
    ];
}

// ------------------------------------------------------------
// Breaks between periods (one shared list for both class groups;
// the break clock time follows each schedule's period times).
// ------------------------------------------------------------

/**
 * Ordered list of breaks, one per boundary:
 * each ['after'=>int period,'a_label','a_minutes','b_label','b_minutes'].
 * 'a' = group A (lower classes), 'b' = group B (higher classes).
 * Old single-shared-break format ({label,after,minutes}) is mapped to both groups for back-compat.
 */
function period_breaks(): array
{
    static $cache = null;
    if ($cache === null) {
        $raw = json_decode((string)get_setting('period_breaks', '[]'), true) ?: [];
        $cache = [];
        foreach ($raw as $b) {
            if (!is_array($b)) { continue; }
            if (array_key_exists('a_label', $b)) {
                $entry = [
                    'after'    => (int)($b['after'] ?? 0),
                    'a_label'  => (string)($b['a_label'] ?? ''),
                    'a_minutes'=> max(1, (int)($b['a_minutes'] ?? 1)),
                    'b_label'  => (string)($b['b_label'] ?? ''),
                    'b_minutes'=> max(1, (int)($b['b_minutes'] ?? 1)),
                ];
            } else {
                $label = (string)($b['label'] ?? '');
                if ($label === '') { continue; }
                $entry = [
                    'after'    => (int)($b['after'] ?? 0),
                    'a_label'  => $label,
                    'a_minutes'=> max(1, (int)($b['minutes'] ?? 1)),
                    'b_label'  => $label,
                    'b_minutes'=> max(1, (int)($b['minutes'] ?? 1)),
                ];
            }
            if ($entry['after'] < 0 || ($entry['a_label'] === '' && $entry['b_label'] === '')) { continue; }
            $cache[] = $entry;
        }
    }
    return $cache;
}

/** "HH:MM" -> friendly 12-hour label ("10:40 AM"), '' when empty. */
function clock12(?string $hm): string
{
    if (!$hm) { return ''; }
    $q = explode(':', $hm);
    if (count($q) < 2) { return $hm; }
    return date('g:i A', mktime((int)$q[0], (int)$q[1]));
}

/** Add minutes to an "HH:MM" string (wraps around midnight). */
function add_minutes(string $hm, int $mins): string
{
    $t = (int)explode(':', $hm)[0] * 60 + (int)explode(':', $hm)[1] + $mins;
    $t = (($t % 1440) + 1440) % 1440;
    return sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
}

/**
 * One schedule's break time: "Name: start – end" for the given break length; '' when no usable time.
 * The break starts when the preceding period ends (or the next period starts).
 */
function schedule_break_time(int $after, int $minutes, array $sch): string
{
    $startRaw = $sch['end'][$after] ?? '';
    if ($startRaw === '' && isset($sch['start'][$after + 1])) {
        $startRaw = $sch['start'][$after + 1];
    }
    if ($startRaw === '') { return ''; }
    return $sch['name'] . ': ' . clock12($startRaw) . ' – ' . clock12(add_minutes($startRaw, $minutes));
}

/**
 * Full note for one break boundary across BOTH class groups, e.g.
 * "Tiffin break — Primary: 1:25 PM – 2:05 PM   •   Ten minutes break — Secondary: 12:40 PM – 12:50 PM".
 * A group with no break is omitted.
 */
function break_entry_note(array $br, array $sA, array $sB): string
{
    $items = [];
    if (!empty($br['a_label'])) {
        $t = schedule_break_time((int)$br['after'], (int)$br['a_minutes'], $sA);
        $items[] = $br['a_label'] . ($t !== '' ? ' — ' . $t : '');
    }
    if (!empty($br['b_label'])) {
        $t = schedule_break_time((int)$br['after'], (int)$br['b_minutes'], $sB);
        $items[] = $br['b_label'] . ($t !== '' ? ' — ' . $t : '');
    }
    return implode('   •   ', $items);
}

/** HTML <link rel="icon"> tag for the uploaded favicon, or '' if none is set. */
function favicon_link(): string
{
    $favicon = get_setting('school_favicon');
    if (!$favicon) {
        return '';
    }
    $ext = strtolower(pathinfo($favicon, PATHINFO_EXTENSION));
    $type = $ext === 'ico' ? 'image/x-icon' : ($ext === 'gif' ? 'image/gif' : 'image/png');
    return '<link rel="icon" type="' . e($type) . '" href="' . e(url('/uploads/photos/' . rawurlencode($favicon))) . '">';
}

// ------------------------------------------------------------
// Display helpers
// ------------------------------------------------------------
function status_badge(?string $status): string
{
    $map = [
        'active'    => 'success',
        'inactive'  => 'secondary',
        'suspended' => 'danger',
        'draft'     => 'secondary',
        'submitted' => 'info',
        'approved'  => 'success',
        'rejected'  => 'danger',
        'published' => 'success',
        'archived'  => 'dark',
    ];
    $color = $map[$status] ?? 'secondary';
    $label = ucwords(str_replace('_', ' ', (string)($status ?? '')));
    return '<span class="badge bg-' . $color . '">' . e($label) . '</span>';
}

function difficulty_badge(?string $difficulty): string
{
    $map = ['easy' => 'success', 'medium' => 'warning', 'hard' => 'danger'];
    $color = $map[$difficulty] ?? 'secondary';
    return '<span class="badge bg-' . $color . '">' . e(ucfirst((string)$difficulty)) . '</span>';
}

function category_label(?string $cat): string
{
    $map = [
        'practice'      => 'Practice',
        'homework'      => 'Homework',
        'revision'      => 'Revision',
        'class_test'    => 'Class Test',
        'unit_test'     => 'Unit Test',
        'project'       => 'Project',
        'assignment'    => 'Assignment',
        'activity_sheet'=> 'Activity Sheet',
    ];
    return $map[$cat] ?? ucwords(str_replace('_', ' ', (string)($cat ?? '-')));
}

function format_date(?string $date, string $format = 'j F, Y B.S.'): string
{
    if (!$date || $date === '0000-00-00') {
        return '-';
    }
    return format_nepali_date($date, $format);
}

function format_datetime(?string $datetime, string $format = 'j F, Y B.S., g:i A'): string
{
    if (!$datetime || $datetime === '0000-00-00 00:00:00') {
        return '-';
    }
    $ts = strtotime($datetime);
    $ad = date('Y-m-d', $ts);
    $bs = format_nepali_date($ad, 'j F, Y B.S.');
    return $bs . ', ' . date('g:i A', $ts);
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return '-';
    }
    $ts = strtotime($datetime);
    $diff = time() - $ts;
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800) return floor($diff / 86400) . ' days ago';
    return format_date($datetime);
}

function file_size_human($bytes): string
{
    $bytes = (float)$bytes;
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024, 1) . ' KB';
    return round($bytes) . ' B';
}

/** Sanitize a file name for safe storage. */
function safe_file_name(string $name): string
{
    $name = preg_replace('/[^\w.\-]/', '_', strtolower(pathinfo($name, PATHINFO_FILENAME)));
    $name = preg_replace('/_+/', '_', $name);
    return trim($name, '._') . '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
}

// ------------------------------------------------------------
// Pagination
// ------------------------------------------------------------
function paginate(int $page, int $total, int $perPage = 15): array
{
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));
    return [$page, ($page - 1) * $perPage, $totalPages];
}

function pagination_links(int $page, int $totalPages): string
{
    if ($totalPages <= 1) {
        return '';
    }
    $params = $_GET;
    unset($params['page']);
    $qs = http_build_query($params);
    $path = ltrim($_SERVER['PHP_SELF'], '/');
    $url = url($path) . ($qs ? '?' . $qs . '&' : '?') . 'page=';

    $links = '<nav aria-label="Pagination"><ul class="pagination pagination-sm justify-content-center mb-0">';
    if ($page > 1) {
        $links .= '<li class="page-item"><a class="page-link" href="' . e($url . ($page - 1)) . '"><i class="fas fa-chevron-left"></i></a></li>';
    } else {
        $links .= '<li class="page-item disabled"><span class="page-link"><i class="fas fa-chevron-left"></i></span></li>';
    }
    for ($i = 1; $i <= $totalPages; $i++) {
        $active = $i === $page ? ' active' : '';
        $links .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e($url . $i) . '">' . $i . '</a></li>';
    }
    if ($page < $totalPages) {
        $links .= '<li class="page-item"><a class="page-link" href="' . e($url . ($page + 1)) . '"><i class="fas fa-chevron-right"></i></a></li>';
    } else {
        $links .= '<li class="page-item disabled"><span class="page-link"><i class="fas fa-chevron-right"></i></span></li>';
    }
    $links .= '</ul></nav>';
    return $links;
}

/** Secure file upload to disk. Returns [success, filename or error]. */
function upload_file(array $file, string $targetDir, array $allowedExt, int $maxSize): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        return [false, 'Invalid file upload.'];
    }
    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return [false, 'File exceeds the maximum allowed size (10 MB).'];
        case UPLOAD_ERR_NO_FILE:
            return [false, ''];
        default:
            return [false, 'Upload failed (error ' . $file['error'] . ').'];
    }

    if ($file['size'] > $maxSize) {
        return [false, 'File exceeds the maximum allowed size (10 MB).'];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return [false, 'File type not allowed. Allowed: ' . implode(', ', $allowedExt)];
    }

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0775, true);
    }

    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = rtrim($targetDir, '/\\') . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return [false, 'Failed to move uploaded file.'];
    }

    return [true, $filename];
}
