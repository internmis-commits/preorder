<?php
/**
 * index.php — Entry point.
 * If logged in → redirect to role dashboard.
 * If not → redirect to login.
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/config/session.php';
require_once dirname(__FILE__) . '/includes/auth_check.php';

if (is_logged_in()) {
    $dashboard = get_role_dashboard(get_current_user_type());
    header('Location: ' . $dashboard);
    exit;
}

header('Location: ' . BASE_URL . '/login.php');
exit;
