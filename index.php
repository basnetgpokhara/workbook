<?php
/**
 * Site entry point.
 * - Logged-in users are sent straight to their dashboard.
 * - Visitors (guests) are shown the public landing page.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect('/dashboard.php');
}

require __DIR__ . '/landing.php';
