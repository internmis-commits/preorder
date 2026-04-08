<?php
/**
 * Process Employee Account actions (Create, Edit, Toggle Status)
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: manage.php');
    exit;
}

// CSRF validation
$csrf_token = isset($_POST['_csrf_token']) ? $_POST['_csrf_token'] : '';
if (!validate_csrf_token($csrf_token)) {
    set_flash('error', 'Invalid request token. Please try again.');
    header('Location: manage.php');
    exit;
}

$action = isset($_POST['action']) ? $_POST['action'] : '';

switch ($action) {

    // ── CREATE NEW EMPLOYEE ACCOUNT ───────────────
    case 'create':
        $employee_id = isset($_POST['employee_id']) ? (int)$_POST['employee_id'] : 0;
        $username    = isset($_POST['username'])    ? trim($_POST['username']) : '';
        $password    = isset($_POST['password'])    ? $_POST['password'] : '';
        $section_id  = isset($_POST['section_id'])  ? (int)$_POST['section_id'] : 0;

        // Validate required fields
        if ($employee_id <= 0 || empty($username) || empty($password)) {
            set_flash('error', 'Employee, username, and password are all required.');
            header('Location: manage.php');
            exit;
        }

        if (strlen($password) < 8) {
            set_flash('error', 'Password must be at least 8 characters.');
            header('Location: manage.php');
            exit;
        }

        if (!preg_match('/^[A-Za-z0-9_.@\-]+$/', $username)) {
            set_flash('error', 'Username may only contain letters, numbers, underscores, hyphens, dots, and @.');
            header('Location: manage.php');
            exit;
        }

        // Check username uniqueness
        $check = db_prepare_execute($conn,
            "SELECT id FROM po_users WHERE username = ?", 's', array($username));
        if ($check !== false && db_fetch_one($check)) {
            mysqli_stmt_close($check);
            set_flash('error', 'Username "' . htmlspecialchars($username) . '" is already taken.');
            header('Location: manage.php');
            exit;
        }
        if ($check !== false) {
            mysqli_stmt_close($check);
        }

        // Check employee_id not already linked
        $check2 = db_prepare_execute($conn,
            "SELECT id FROM po_users WHERE employee_id = ? AND user_type = 'Employee'",
            'i', array($employee_id));
        if ($check2 !== false && db_fetch_one($check2)) {
            mysqli_stmt_close($check2);
            set_flash('error', 'This POS employee already has a pre-order account.');
            header('Location: manage.php');
            exit;
        }
        if ($check2 !== false) {
            mysqli_stmt_close($check2);
        }

        // Fetch employee details from POS DB
        $pos_emp = get_employee_by_id($conn, $employee_id);
        if (!$pos_emp) {
            set_flash('error', 'Selected employee not found in POS database.');
            header('Location: manage.php');
            exit;
        }

        $hashed   = password_hash($password, PASSWORD_DEFAULT);
        $full_name  = $pos_emp['full_name'];
        $emp_number = $pos_emp['employee_id'];
        $sec_val    = $section_id > 0 ? $section_id : null;

        if ($sec_val !== null) {
            $stmt = db_prepare_execute($conn,
                "INSERT INTO po_users (username, password, user_type, employee_id, emp_number, full_name, section_id, status, date_created)
                 VALUES (?, ?, 'Employee', ?, ?, ?, ?, 1, NOW())",
                'ssissi',
                array($username, $hashed, $employee_id, $emp_number, $full_name, $sec_val));
        } else {
            $stmt = db_prepare_execute($conn,
                "INSERT INTO po_users (username, password, user_type, employee_id, emp_number, full_name, section_id, status, date_created)
                 VALUES (?, ?, 'Employee', ?, ?, ?, NULL, 1, NOW())",
                'ssiis',
                array($username, $hashed, $employee_id, $emp_number, $full_name));
        }

        if ($stmt === false) {
            set_flash('error', 'Database error: could not create account.');
            header('Location: manage.php');
            exit;
        }
        $new_id = db_insert_id($conn);
        mysqli_stmt_close($stmt);

        log_activity($conn, get_current_user_id(), get_current_user_name(),
            'Employee Account Created', 'employees',
            'Created employee account' . "\n"
            . 'Employee: ' . $full_name . "\n"
            . 'Username: ' . $username,
            $new_id, 'po_users');

        set_flash('success', 'Account "' . htmlspecialchars($username) . '" created for ' . htmlspecialchars($full_name) . '.');
        break;

    // ── EDIT EMPLOYEE ACCOUNT ─────────────────────
    case 'edit':
        $user_id    = isset($_POST['user_id'])   ? (int)$_POST['user_id'] : 0;
        $username   = isset($_POST['username'])   ? trim($_POST['username']) : '';
        $password   = isset($_POST['password'])   ? $_POST['password'] : '';
        $section_id = isset($_POST['section_id']) ? (int)$_POST['section_id'] : 0;

        if ($user_id <= 0 || empty($username)) {
            set_flash('error', 'Invalid input for account update.');
            header('Location: manage.php');
            exit;
        }

        $existing_user = get_po_user_by_id($conn, $user_id);
        if (!$existing_user || $existing_user['user_type'] !== 'Employee') {
            set_flash('error', 'Employee account not found.');
            header('Location: manage.php');
            exit;
        }

        if (!preg_match('/^[A-Za-z0-9_.@\-]+$/', $username)) {
            set_flash('error', 'Username may only contain letters, numbers, underscores, hyphens, dots, and @.');
            header('Location: manage.php?edit_id=' . $user_id);
            exit;
        }

        // Check username uniqueness (excluding self)
        $check = db_prepare_execute($conn,
            "SELECT id FROM po_users WHERE username = ? AND id != ?", 'si', array($username, $user_id));
        if ($check !== false && db_fetch_one($check)) {
            mysqli_stmt_close($check);
            set_flash('error', 'Username "' . htmlspecialchars($username) . '" is already taken by another account.');
            header('Location: manage.php?edit_id=' . $user_id);
            exit;
        }
        if ($check !== false) {
            mysqli_stmt_close($check);
        }

        $sec_val = $section_id > 0 ? $section_id : null;

        if (!empty($password)) {
            // Update with new password
            if (strlen($password) < 8) {
                set_flash('error', 'Password must be at least 8 characters.');
                header('Location: manage.php?edit_id=' . $user_id);
                exit;
            }
            $hashed = password_hash($password, PASSWORD_DEFAULT);

            if ($sec_val !== null) {
                $stmt = db_prepare_execute($conn,
                    "UPDATE po_users SET username = ?, password = ?, section_id = ?, date_updated = NOW() WHERE id = ? AND user_type = 'Employee'",
                    'ssii', array($username, $hashed, $sec_val, $user_id));
            } else {
                $stmt = db_prepare_execute($conn,
                    "UPDATE po_users SET username = ?, password = ?, section_id = NULL, date_updated = NOW() WHERE id = ? AND user_type = 'Employee'",
                    'ssi', array($username, $hashed, $user_id));
            }
        } else {
            // Keep existing password
            if ($sec_val !== null) {
                $stmt = db_prepare_execute($conn,
                    "UPDATE po_users SET username = ?, section_id = ?, date_updated = NOW() WHERE id = ? AND user_type = 'Employee'",
                    'sii', array($username, $sec_val, $user_id));
            } else {
                $stmt = db_prepare_execute($conn,
                    "UPDATE po_users SET username = ?, section_id = NULL, date_updated = NOW() WHERE id = ? AND user_type = 'Employee'",
                    'si', array($username, $user_id));
            }
        }

        if ($stmt === false) {
            set_flash('error', 'Database error: could not update account.');
            header('Location: manage.php?edit_id=' . $user_id);
            exit;
        }
        mysqli_stmt_close($stmt);

        $change_lines = array();

        if ((string)$existing_user['username'] !== $username) {
            $change_lines[] = 'Username: ' . audit_format_value($existing_user['username']) . ' -> ' . audit_format_value($username);
        }

        $old_section_id = !empty($existing_user['section_id']) ? (int)$existing_user['section_id'] : 0;
        $old_section = !empty($existing_user['section_name']) ? $existing_user['section_name'] : (($old_section_id > 0) ? ('Section #' . $old_section_id) : 'None');
        $new_section = 'None';
        if ($sec_val !== null) {
            $new_section = 'Section #' . (int)$sec_val;
            $sections = get_active_sections($conn);
            foreach ($sections as $section_row) {
                if ((int)$section_row['id'] === (int)$sec_val) {
                    $new_section = $section_row['section_name'];
                    break;
                }
            }
        }
        if ($old_section_id !== (int)$section_id) {
            $change_lines[] = 'Section: ' . audit_format_value($old_section) . ' -> ' . audit_format_value($new_section);
        }

        if (!empty($password)) {
            $change_lines[] = 'Password: Updated';
        }

        if (!empty($change_lines)) {
            log_activity($conn, get_current_user_id(), get_current_user_name(),
                'Employee Account Updated', 'employees',
                'Updated employee account "' . $existing_user['full_name'] . '"' . "\n" . implode("\n", $change_lines),
                $user_id, 'po_users');
        }

        set_flash('success', 'Account "' . htmlspecialchars($username) . '" updated successfully.');
        break;

    // ── TOGGLE STATUS (Activate/Deactivate) ───────
    case 'toggle':
        $user_id    = isset($_POST['user_id'])    ? (int)$_POST['user_id'] : 0;
        $new_status = isset($_POST['new_status']) ? (int)$_POST['new_status'] : 0;
        $new_status = ($new_status === 1) ? 1 : 0;

        if ($user_id <= 0) {
            set_flash('error', 'Invalid account ID.');
            header('Location: manage.php');
            exit;
        }

        $existing_user = get_po_user_by_id($conn, $user_id);
        if (!$existing_user || $existing_user['user_type'] !== 'Employee') {
            set_flash('error', 'Employee account not found.');
            header('Location: manage.php');
            exit;
        }

        $stmt = db_prepare_execute($conn,
            "UPDATE po_users SET status = ?, date_updated = NOW() WHERE id = ? AND user_type = 'Employee'",
            'ii', array($new_status, $user_id));

        if ($stmt === false) {
            set_flash('error', 'Database error: could not update account status.');
            header('Location: manage.php');
            exit;
        }
        mysqli_stmt_close($stmt);

        $action_name = $new_status === 1 ? 'reactivated' : 'deactivated';
        $old_status_text = ((int)$existing_user['status'] === 1) ? 'Active' : 'Inactive';
        $new_status_text = ($new_status === 1) ? 'Active' : 'Inactive';
        if ($old_status_text !== $new_status_text) {
            log_activity($conn, get_current_user_id(), get_current_user_name(),
                'Employee Status Updated', 'employees',
                'Employee account status changed' . "\n"
                . 'Employee: ' . audit_format_value($existing_user['full_name']) . "\n"
                . 'Username: ' . audit_format_value($existing_user['username']) . "\n"
                . 'Status: ' . $old_status_text . ' -> ' . $new_status_text,
                $user_id, 'po_users');
        }

        set_flash('success', 'Account ' . $action_name . ' successfully.');
        break;

    default:
        set_flash('error', 'Unknown action.');
        break;
}

header('Location: manage.php');
exit;
