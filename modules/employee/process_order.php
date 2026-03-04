<?php
/**
 * Process Pre-Order — Create or Update employee pre-order
 * Receives POST from preorder_form.php
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_employee();

require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';

$redirect = 'preorder_form.php';

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

$action      = isset($_POST['action']) ? trim($_POST['action']) : '';
$cycle_id    = isset($_POST['cycle_id']) ? (int)$_POST['cycle_id'] : 0;
$employee_id = get_current_employee_id();
$user_id     = get_current_user_id();

// --- Validate cycle ---
if ($cycle_id <= 0) {
    set_flash('error', 'Invalid cycle.');
    header('Location: ' . $redirect);
    exit;
}

$cycle = get_cycle_by_id($conn, $cycle_id);
if (!$cycle || $cycle['status'] !== 'open') {
    set_flash('error', 'This cycle is not open for ordering.');
    header('Location: ' . $redirect);
    exit;
}

if (!$employee_id) {
    set_flash('error', 'No employee account linked. Contact admin.');
    header('Location: ' . $redirect);
    exit;
}

// --- Gather items from POST ---
$item_ids   = isset($_POST['item_id']) ? $_POST['item_id'] : array();
$quantities = isset($_POST['quantity']) ? $_POST['quantity'] : array();

$items = array();
if (is_array($item_ids)) {
    for ($i = 0; $i < count($item_ids); $i++) {
        $iid = (int)$item_ids[$i];
        $qty = isset($quantities[$i]) ? (float)$quantities[$i] : 0;
        if ($iid > 0 && $qty > 0) {
            $items[] = array('item_id' => $iid, 'quantity' => $qty);
        }
    }
}

if (empty($items)) {
    set_flash('error', 'Please add at least one item to your order.');
    header('Location: ' . $redirect);
    exit;
}

// ============================================================
// ACTION: Create new order
// ============================================================
if ($action === 'create') {
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';

    $data = array(
        'employee_id' => $employee_id,
        'user_id'     => $user_id,
        'cycle_id'    => $cycle_id,
        'notes'       => $notes,
        'items'       => $items
    );

    $result = create_preorder($conn, $data);

    if ($result['success']) {
        log_activity($conn, $user_id, get_current_user_name(),
            'Create', 'preorder',
            'Created pre-order ' . $result['order_code'] . ' with ' . count($items) . ' item(s)',
            $result['id'], 'preorder');
        set_flash('success', $result['message']);
        header('Location: dashboard.php');
        exit;
    } else {
        set_flash('error', $result['message']);
        header('Location: ' . $redirect);
        exit;
    }
}

// ============================================================
// ACTION: Update existing order
// ============================================================
if ($action === 'update') {
    $preorder_id = isset($_POST['preorder_id']) ? (int)$_POST['preorder_id'] : 0;

    if ($preorder_id <= 0) {
        set_flash('error', 'Invalid order.');
        header('Location: ' . $redirect);
        exit;
    }

    // Verify ownership
    $order = get_preorder_detail($conn, $preorder_id);
    if (!$order || (int)$order['employee_id'] !== $employee_id) {
        set_flash('error', 'Order not found or access denied.');
        header('Location: ' . $redirect);
        exit;
    }

    // Verify the order belongs to the same cycle
    if ((int)$order['cycle_id'] !== $cycle_id) {
        set_flash('error', 'Cycle mismatch. Cannot update this order.');
        header('Location: ' . $redirect);
        exit;
    }

    // Only allow edit if status is pending_pricing
    if ($order['status'] !== 'pending_pricing') {
        set_flash('error', 'This order can no longer be edited (status: ' . $order['status'] . ').');
        header('Location: ' . $redirect);
        exit;
    }

    $result = update_preorder_items($conn, $preorder_id, $items);

    if ($result['success']) {
        log_activity($conn, $user_id, get_current_user_name(),
            'Update', 'preorder',
            'Updated pre-order ' . $order['order_code'] . ': ' . $result['message'],
            $preorder_id, 'preorder');
        set_flash('success', 'Pre-order updated! ' . $result['message']);
        header('Location: dashboard.php');
        exit;
    } else {
        set_flash('error', $result['message']);
        header('Location: ' . $redirect);
        exit;
    }
}

// Unknown action
set_flash('error', 'Invalid action.');
header('Location: ' . $redirect);
exit;
