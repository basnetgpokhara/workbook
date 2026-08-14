<?php
/**
 * Authentication & Role-Based Access Control helpers
 */

/** Return the currently logged in user array (or null). */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        flash_set('error', 'Please login to continue.');
        redirect('/auth/login.php');
    }
}

/** Require one of the given role slugs (super_admin, admin, teacher). */
function require_role(array $roles): void
{
    require_login();
    if (!in_array(current_user()['role_slug'], $roles, true)) {
        http_response_code(403);
        flash_set('error', 'You do not have permission to access that page.');
        redirect('/dashboard.php');
    }
}

/** Require the current user to hold a specific permission. */
function require_permission(string $permission): void
{
    require_login();
    if (!has_permission($permission)) {
        http_response_code(403);
        flash_set('error', 'You do not have permission to perform that action.');
        redirect('/dashboard.php');
    }
}

function has_permission(string $permission): bool
{
    $u = current_user();
    if (!$u) {
        return false;
    }
    // Super admin implicitly has every permission.
    if ($u['role_slug'] === 'super_admin') {
        return true;
    }
    try {
        $st = db()->prepare(
            "SELECT COUNT(*) FROM permissions WHERE role_id = ? AND permission = ?"
        );
        $st->execute([$u['role_id'], $permission]);
        return (int)$st->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/** Shorthand: can('manage_teachers') */
function can(string $permission): bool
{
    return has_permission($permission);
}

/** Get the teacher record for the current user, or null. */
function current_teacher(): ?array
{
    $u = current_user();
    if (!$u || $u['role_slug'] !== 'teacher') {
        return null;
    }
    static $teacher = null;
    if ($teacher === null && !empty($u['teacher_id'])) {
        $st = db()->prepare("SELECT * FROM teachers WHERE id = ?");
        $st->execute([$u['teacher_id']]);
        $teacher = $st->fetch() ?: null;
    }
    return $teacher;
}

/** Destroy session securely on logout. */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
