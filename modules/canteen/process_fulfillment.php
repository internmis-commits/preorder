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

$redirect = 'fulfillment.php';

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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

    $result = release_order($conn, $preorder_id, $user_id, $notes);

    if ($result['success']) {
        set_flash('success', $result['message']);
        log_activity($conn, $user_id, get_current_user_name(), 'Update', 'fulfillment',
            'Released pre-order #' . $preorder_id . ' to employee',
            $preorder_id, 'po_preorders');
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
