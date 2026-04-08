<?php
/**
 * auth_check.php — Role-based access control gate
 * PHP 5.6.3 Compatible
 *
 * Include this after session.php in any protected page.
 * Provides role-checking functions to restrict access.
 *
 * Dependencies: config/session.php (must be loaded first)
 */

// ============================================================
// ROLE GATE FUNCTIONS
// ============================================================

/**
 * Check if the current user has one of the allowed roles.
 * Redirects to login with error if not authorized.
 *
 * @param array $allowed_roles  Array of allowed user_type values
 *                              e.g. array('PreOrderAdmin', 'Accounting')
 */
function check_role($allowed_roles) {
    // Must be logged in first
    if (!is_logged_in()) {
        header('Location: ' . BASE_URL . '/login.php?msg=login_required');
        exit;
    }

    $current_type = get_current_user_type();

    if (!in_array($current_type, $allowed_roles)) {
        // Log unauthorized access attempt
        error_log(
            'Pre-Order Auth: Unauthorized access attempt by user '
            . get_current_username() . ' (type: ' . $current_type . ')'
            . ' to page requiring: ' . implode(', ', $allowed_roles)
            . ' | IP: ' . (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown')
        );

        // Redirect to their own dashboard with error message
        set_flash('error', 'You do not have permission to access that page.');

        $dashboard = get_role_dashboard($current_type);
        header('Location: ' . $dashboard);
        exit;
    }
}

/**
 * Check if the current user is an employee.
 * Convenience function for employee module pages.
 */
function require_employee() {
    check_role(array(ROLE_EMPLOYEE));
}

/**
 * Check if the current user is an admin.
 * Convenience function for admin module pages.
 */
function require_admin() {
    check_role(array(ROLE_ADMIN));
}

/**
 * Check if the current user is accounting.
 * Convenience function for accounting module pages.
 */
function require_accounting() {
    check_role(array(ROLE_ACCOUNTING));
}

/**
 * Check if the current user is canteen.
 * Convenience function for canteen module pages.
 */
function require_canteen() {
    check_role(array(ROLE_CANTEEN));
}

/**
 * Check if the current user is admin OR accounting (shared access pages).
 */
function require_admin_or_accounting() {
    check_role(array(ROLE_ADMIN, ROLE_ACCOUNTING));
}

/**
 * Check if the current user is accounting OR canteen (shared payment access).
 */
function require_accounting_or_canteen() {
    check_role(array(ROLE_ACCOUNTING, ROLE_CANTEEN));
}

/**
 * Get the dashboard URL for a given role.
 *
 * @param string $user_type  Role/user_type value
 * @return string  URL path to the role's dashboard
 */
function get_role_dashboard($user_type) {
    $base = BASE_URL;
    switch ($user_type) {
        case ROLE_EMPLOYEE:
            return $base . '/modules/employee/dashboard.php';
        case ROLE_ADMIN:
            return $base . '/modules/admin/dashboard.php';
        case ROLE_ACCOUNTING:
            return $base . '/modules/accounting/dashboard.php';
        case ROLE_CANTEEN:
            return $base . '/modules/canteen/dashboard.php';
        default:
            return $base . '/login.php';
    }
}

/**
 * Check if the current user can access a specific feature.
 * Returns true/false without redirecting — useful for conditional UI.
 *
 * @param array $allowed_roles  Array of allowed user_type values
 * @return bool
 */
function can_access($allowed_roles) {
    if (!is_logged_in()) {
        return false;
    }
    return in_array(get_current_user_type(), $allowed_roles);
}

/**
 * Check if the current user is the owner of a resource.
 * Used for employee pages to ensure they can only see their own data.
 *
 * @param int $employee_id  The employee_id of the resource owner
 * @return bool
 */
function is_owner($employee_id) {
    $current_emp = get_current_employee_id();
    if ($current_emp === null) {
        return false;
    }
    return (int)$current_emp === (int)$employee_id;
}

/**
 * Require that the current user owns the resource, OR is an admin/accounting.
 * Used for order detail pages — employees see their own, staff sees all.
 *
 * @param int $employee_id  The employee_id of the resource owner
 */
function require_owner_or_staff($employee_id) {
    if (!is_logged_in()) {
        header('Location: ' . BASE_URL . '/login.php?msg=login_required');
        exit;
    }

    $type = get_current_user_type();

    // Staff users can view all
    if (in_array($type, array(ROLE_ADMIN, ROLE_ACCOUNTING, ROLE_CANTEEN))) {
        return;
    }

    // Employees can only view their own
    if ($type === ROLE_EMPLOYEE && is_owner($employee_id)) {
        return;
    }

    // Not authorized
    set_flash('error', 'You can only view your own orders.');
    header('Location: ' . get_role_dashboard($type));
    exit;
}
