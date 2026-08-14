<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) {
    log_activity('logout', 'auth', current_user()['name'] . ' logged out of the system');
}
logout_user();
flash_set('success', 'You have been logged out successfully.');
redirect('/auth/login.php');
