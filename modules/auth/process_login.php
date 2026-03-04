<?php
/**
 * process_login.php — Login form handler
 * PHP 5.6.3 Compatible
 *
 * Processes POST from login.php:
 *   1. Validates input
 *   2. Queries po_users by username
 *   3. Verifies password with password_verify()
 *   4. Sets session + redirects to role dashboard
 *
 * Supports TWO login modes:
 *   - Staff login: username + password (PreOrderAdmin, Accounting, Canteen)
 *   - Employee login: employee_id as username + password
 */

// Load dependencies
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';

// ============================================================
// ONLY ALLOW POST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// ============================================================
// CSRF — basic referrer check (no token yet for simplicity)
// ============================================================
// Future: add CSRF token validation here

// ============================================================
// SANITIZE INPUT
// ============================================================
$username = isset($_POST['username']) ? trim($_POST['username']) : '';
$password = isset($_POST['password']) ? $_POST['password'] : '';

// ============================================================
// VALIDATE
// ============================================================
if (empty($username) || empty($password)) {
    set_flash('error', 'Please enter both username and password.');
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// Prevent overly long inputs
if (strlen($username) > 100 || strlen($password) > 255) {
    set_flash('error', 'Invalid credentials.');
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// ============================================================
// QUERY USER
// ============================================================
$sql = "SELECT id, username, password, user_type, employee_id, section_id, full_name, status
        FROM po_users
        WHERE username = ?
        LIMIT 1";

$stmt = db_prepare_execute($conn, $sql, 's', array($username));

if ($stmt === false) {
    set_flash('error', 'System error. Please try again later.');
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

$user = db_fetch_one($stmt);
mysqli_stmt_close($stmt);

// ============================================================
// VERIFY USER EXISTS
// ============================================================
if (!$user) {
    // Generic message to avoid username enumeration
    set_flash('error', 'Invalid username or password.');
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// ============================================================
// CHECK ACCOUNT STATUS
// ============================================================
if ((int)$user['status'] !== 1) {
    set_flash('error', 'Your account has been deactivated. Contact the administrator.');
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// ============================================================
// VERIFY PASSWORD
// ============================================================
if (!password_verify($password, $user['password'])) {
    set_flash('error', 'Invalid username or password.');
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// ============================================================
// LOGIN SUCCESS — SET SESSION
// ============================================================
set_login_session($user);

// Update last login timestamp
$update_sql = "UPDATE po_users SET last_login = NOW() WHERE id = ?";
$update_stmt = db_prepare_execute($conn, $update_sql, 'i', array((int)$user['id']));
if ($update_stmt) {
    mysqli_stmt_close($update_stmt);
}

// Log activity
log_activity(
    $conn,
    (int)$user['id'],
    $user['username'],
    'Login',
    'auth',
    'User logged in successfully',
    (int)$user['id'],
    'user'
);

// Set welcome message
set_flash('success', 'Welcome, ' . htmlspecialchars($user['full_name']) . '!');

// ============================================================
// REDIRECT TO ROLE DASHBOARD
// ============================================================
$dashboard = get_role_dashboard($user['user_type']);
header('Location: ' . $dashboard);
exit;
