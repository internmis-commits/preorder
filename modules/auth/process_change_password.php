<?php
/**
 * Process Change Password — Handle password change form submission
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_login();

$redirect = 'change_password.php';

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

// CSRF validation
$csrf_token = isset($_POST['_csrf_token']) ? $_POST['_csrf_token'] : '';
if (!validate_csrf_token($csrf_token)) {
    set_flash('error', 'Invalid request token. Please try again.');
    header('Location: ' . $redirect);
    exit;
}

$current_password = isset($_POST['current_password']) ? $_POST['current_password'] : '';
$new_password     = isset($_POST['new_password']) ? $_POST['new_password'] : '';
$confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
$user_id          = get_current_user_id();

// Validate inputs
if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
    set_flash('error', 'All fields are required.');
    header('Location: ' . $redirect);
    exit;
}

if (strlen($new_password) < 8) {
    set_flash('error', 'New password must be at least 8 characters.');
    header('Location: ' . $redirect);
    exit;
}

if ($new_password !== $confirm_password) {
    set_flash('error', 'New password and confirmation do not match.');
    header('Location: ' . $redirect);
    exit;
}

// Fetch current user record
$sql = "SELECT id, password, username FROM po_users WHERE id = ? LIMIT 1";
$stmt = db_prepare_execute($conn, $sql, 'i', array($user_id));
if ($stmt === false) {
    set_flash('error', 'System error. Please try again.');
    header('Location: ' . $redirect);
    exit;
}
$user = db_fetch_one($stmt);
mysqli_stmt_close($stmt);

if (!$user) {
    set_flash('error', 'User not found.');
    header('Location: ' . $redirect);
    exit;
}

// Verify current password
if (!password_verify($current_password, $user['password'])) {
    set_flash('error', 'Current password is incorrect.');
    header('Location: ' . $redirect);
    exit;
}

// Prevent reuse of same password
if (password_verify($new_password, $user['password'])) {
    set_flash('error', 'New password must be different from the current password.');
    header('Location: ' . $redirect);
    exit;
}

// Hash new password and update
$new_hash = password_hash($new_password, PASSWORD_DEFAULT);

$upd_sql = "UPDATE po_users SET password = ?, date_updated = NOW() WHERE id = ?";
$upd_stmt = db_prepare_execute($conn, $upd_sql, 'si', array($new_hash, $user_id));

if ($upd_stmt === false) {
    set_flash('error', 'Failed to update password. Please try again.');
    header('Location: ' . $redirect);
    exit;
}
mysqli_stmt_close($upd_stmt);

// Log activity
log_activity(
    $conn,
    $user_id,
    get_current_user_name(),
    'Password Changed',
    'auth',
    'User changed their own password',
    $user_id,
    'po_users'
);

set_flash('success', 'Password changed successfully.');
header('Location: ' . $redirect);
exit;
