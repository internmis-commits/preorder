<?php
/**
 * logout.php — Destroy session and redirect to login
 * PHP 5.6.3 Compatible
 */

require_once dirname(__FILE__) . '/../../config/session.php';

// Load DB + functions for activity logging (optional — skip if not logged in)
if (is_logged_in()) {
    require_once dirname(__FILE__) . '/../../config/database.php';
    require_once dirname(__FILE__) . '/../../includes/functions.php';

    // Log the logout
    log_activity(
        $conn,
        get_current_user_id(),
        get_current_username(),
        'Logout',
        'auth',
        'User logged out',
        get_current_user_id(),
        'user'
    );
}

// Destroy session
destroy_session();

// Redirect to login page
header('Location: ' . BASE_URL . '/login.php?msg=logged_out');
exit;
