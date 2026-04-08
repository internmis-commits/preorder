<?php
/**
 * Process Fulfillment — Release pre-orders to employees
 * Receives POST from fulfillment.php
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_canteen();

$return_cycle_id = isset($_POST['return_cycle_id']) ? (int)$_POST['return_cycle_id'] : 0;
$return_section = isset($_POST['return_section']) ? trim($_POST['return_section']) : '';
$return_status = isset($_POST['return_status']) ? trim($_POST['return_status']) : '';

$redirect_parts = array();
if ($return_cycle_id > 0) {
    $redirect_parts[] = 'cycle_id=' . $return_cycle_id;
}
if ($return_section !== '') {
    $redirect_parts[] = 'section=' . urlencode($return_section);
}
if ($return_status !== '') {
    $redirect_parts[] = 'status=' . urlencode($return_status);
}
$redirect = 'fulfillment.php' . (!empty($redirect_parts) ? ('?' . implode('&', $redirect_parts)) : '');

// Only accept POST requests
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

$action      = isset($_POST['action']) ? trim($_POST['action']) : '';
$preorder_id = isset($_POST['preorder_id']) ? (int)$_POST['preorder_id'] : 0;
$notes       = isset($_POST['notes']) ? trim($_POST['notes']) : '';
$user_id     = get_current_user_id();

// --- Action: Release Order ---
if ($action === 'release') {
    if ($preorder_id <= 0) {
        set_flash('error', 'Invalid pre-order selected.');
        header('Location: ' . $redirect);
        exit;
    }

    // Verify order exists and is in a releasable status
    $po_check = get_preorder_detail($conn, $preorder_id);
    if (!$po_check) {
        set_flash('error', 'Pre-order not found.');
        header('Location: ' . $redirect);
        exit;
    }
    if (!in_array($po_check['status'], array('delivered', 'submitted', 'fulfilled'))) {
        set_flash('error', 'This order is not eligible for release (status: ' . $po_check['status'] . ').');
        header('Location: ' . $redirect);
        exit;
    }

    $before_claim_status = 'pending';
    $before_payment_status = 'pending';
    $before_stmt = db_prepare_execute(
        $conn,
        "SELECT status, payment_status FROM po_fulfillment WHERE preorder_id = ? ORDER BY id DESC LIMIT 1",
        'i',
        array($preorder_id)
    );
    if ($before_stmt !== false) {
        $before_row = db_fetch_one($before_stmt);
        mysqli_stmt_close($before_stmt);
        if ($before_row) {
            $before_claim_status = !empty($before_row['status']) ? $before_row['status'] : 'pending';
            $before_payment_status = !empty($before_row['payment_status']) ? $before_row['payment_status'] : 'pending';
        }
    }

    $result = release_order($conn, $preorder_id, $user_id, $notes);

    if ($result['success']) {
        set_flash('success', $result['message']);
        log_activity($conn, $user_id, get_current_user_name(), 'Order Claimed', 'fulfillment',
            'Order claim status changed' . "\n"
            . 'Order: ' . audit_format_value($po_check['order_code']) . "\n"
            . 'Employee: ' . audit_format_value($po_check['employee_name']) . "\n"
            . 'Claim Status: ' . $before_claim_status . ' -> claimed' . "\n"
            . 'Payment Status: ' . $before_payment_status,
            $preorder_id, 'po_preorders',
            array('claim_status' => $before_claim_status),
            array('claim_status' => 'claimed'),
            array('action' => 'release'));
    } else {
        set_flash('error', $result['message']);
    }

    header('Location: ' . $redirect);
    exit;
}

// --- Action: Mark Paid ---
if ($action === 'mark_paid') {
    if ($preorder_id <= 0) {
        set_flash('error', 'Invalid pre-order selected.');
        header('Location: ' . $redirect);
        exit;
    }

    $po_check = get_preorder_detail($conn, $preorder_id);
    $before_payment_status = 'pending';
    $before_stmt = db_prepare_execute(
        $conn,
        "SELECT payment_status FROM po_fulfillment WHERE preorder_id = ? ORDER BY id DESC LIMIT 1",
        'i',
        array($preorder_id)
    );
    if ($before_stmt !== false) {
        $before_row = db_fetch_one($before_stmt);
        mysqli_stmt_close($before_stmt);
        if ($before_row && !empty($before_row['payment_status'])) {
            $before_payment_status = $before_row['payment_status'];
        }
    }

    $result = mark_fulfillment_paid($conn, $preorder_id, $user_id, $notes);

    if ($result['success']) {
        set_flash('success', $result['message']);
        log_activity($conn, $user_id, get_current_user_name(), 'Payment Status Updated', 'fulfillment',
            'Payment status changed' . "\n"
            . 'Order: ' . audit_format_value($po_check ? $po_check['order_code'] : ('#' . $preorder_id)) . "\n"
            . 'Employee: ' . audit_format_value($po_check ? $po_check['employee_name'] : 'N/A') . "\n"
            . 'Status: ' . $before_payment_status . ' -> paid' . "\n"
            . 'Amount: ' . ($po_check ? audit_format_number((float)$po_check['total_amount'], 2) : 'N/A'),
            $preorder_id, 'po_preorders',
            array('payment_status' => $before_payment_status),
            array('payment_status' => 'paid'),
            array('action' => 'mark_paid'));
    } else {
        set_flash('error', $result['message']);
    }

    header('Location: ' . $redirect);
    exit;
}

// --- Action: Mark Debt ---
if ($action === 'mark_debt') {
    if ($preorder_id <= 0) {
        set_flash('error', 'Invalid pre-order selected.');
        header('Location: ' . $redirect);
        exit;
    }

    $po_check = get_preorder_detail($conn, $preorder_id);
    $before_payment_status = 'pending';
    $before_stmt = db_prepare_execute(
        $conn,
        "SELECT payment_status FROM po_fulfillment WHERE preorder_id = ? ORDER BY id DESC LIMIT 1",
        'i',
        array($preorder_id)
    );
    if ($before_stmt !== false) {
        $before_row = db_fetch_one($before_stmt);
        mysqli_stmt_close($before_stmt);
        if ($before_row && !empty($before_row['payment_status'])) {
            $before_payment_status = $before_row['payment_status'];
        }
    }

    $result = mark_fulfillment_debt($conn, $preorder_id, $user_id, $notes);

    if ($result['success']) {
        set_flash('success', $result['message']);
        log_activity($conn, $user_id, get_current_user_name(), 'Payment Status Updated', 'fulfillment',
            'Payment status changed' . "\n"
            . 'Order: ' . audit_format_value($po_check ? $po_check['order_code'] : ('#' . $preorder_id)) . "\n"
            . 'Employee: ' . audit_format_value($po_check ? $po_check['employee_name'] : 'N/A') . "\n"
            . 'Status: ' . $before_payment_status . ' -> debt' . "\n"
            . 'Amount: ' . ($po_check ? audit_format_number((float)$po_check['total_amount'], 2) : 'N/A'),
            $preorder_id, 'po_preorders',
            array('payment_status' => $before_payment_status),
            array('payment_status' => 'debt'),
            array('action' => 'mark_debt'));
    } else {
        set_flash('error', $result['message']);
    }

    header('Location: ' . $redirect);
    exit;
}

// Unknown action
set_flash('error', 'Unknown action.');
header('Location: ' . $redirect);
exit;
