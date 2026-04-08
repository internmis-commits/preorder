<?php
/**
 * Process Supplier Order — Generate / Submit supplier orders
 * Receives POST from supplier_order.php
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_accounting();

$redirect = 'supplier_order.php';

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

$action   = isset($_POST['action']) ? trim($_POST['action']) : '';
$cycle_id = isset($_POST['cycle_id']) ? (int)$_POST['cycle_id'] : 0;
$user_id  = get_current_user_id();

$redirect_with_cycle = $redirect . '?cycle_id=' . $cycle_id;

if ($cycle_id <= 0) {
    set_flash('error', 'Invalid cycle selected.');
    header('Location: ' . $redirect);
    exit;
}

// --- Action: Generate Supplier Orders ---
if ($action === 'generate') {
    // Prevent duplicate generation
    $existing_so = get_supplier_orders_for_cycle($conn, $cycle_id);
    if (!empty($existing_so)) {
        set_flash('error', 'Supplier orders already exist for this cycle. Delete them first to regenerate.');
        header('Location: ' . $redirect_with_cycle);
        exit;
    }

    $result = generate_supplier_order($conn, $cycle_id, $user_id);

    if ($result['success']) {
        $cycle = get_cycle_by_id($conn, $cycle_id);
        if ($cycle && $cycle['status'] === CYCLE_CLOSED) {
            update_cycle_status($conn, $cycle_id, CYCLE_SUPPLIER_ORDERED);
        }

        set_flash('success', $result['message']);
        $generate_after = array(
            'cycle_id' => (int)$cycle_id,
            'generated_orders' => (int)$result['count'],
            'cycle_status' => CYCLE_SUPPLIER_ORDERED
        );

        $generate_context = array(
            'action' => 'generate',
            'source' => 'accounting_process_supplier_order'
        );

        log_activity($conn, $user_id, get_current_user_name(), 'Create', 'supplier_order',
            'Generated supplier orders for cycle #' . $cycle_id . ' (' . $result['count'] . ' orders)',
            $cycle_id, 'po_supplier_orders', null, $generate_after, $generate_context);
    } else {
        set_flash('error', $result['message']);
    }

    header('Location: ' . $redirect_with_cycle);
    exit;
}

// --- Action: Submit All Supplier Orders ---
if ($action === 'submit_all') {
    $orders = get_supplier_orders_for_cycle($conn, $cycle_id);
    $draft_before = 0;
    foreach ($orders as $order) {
        if ($order['status'] === SO_DRAFT) {
            $draft_before++;
        }
    }

    $success_count = 0;
    $fail_count = 0;

    foreach ($orders as $order) {
        if ($order['status'] === SO_DRAFT) {
            $result = submit_supplier_order($conn, (int)$order['id']);
            if ($result['success']) {
                $success_count++;
            } else {
                $fail_count++;
            }
        }
    }

    if ($success_count > 0 && $fail_count === 0) {
        set_flash('success', 'All ' . $success_count . ' supplier orders submitted successfully.');
    } elseif ($success_count > 0) {
        set_flash('warning', $success_count . ' submitted, ' . $fail_count . ' failed.');
    } else {
        set_flash('error', 'No supplier orders were submitted.');
    }

    $submit_before = array(
        'cycle_id' => (int)$cycle_id,
        'draft_orders' => (int)$draft_before,
        'total_orders' => count($orders)
    );

    $submit_after = array(
        'submitted' => (int)$success_count,
        'failed' => (int)$fail_count
    );

    $submit_context = array(
        'action' => 'submit_all',
        'source' => 'accounting_process_supplier_order'
    );

    log_activity($conn, $user_id, get_current_user_name(), 'Update', 'supplier_order',
        'Submit All: ' . $success_count . ' submitted, ' . $fail_count . ' failed for cycle #' . $cycle_id,
        $cycle_id, 'po_supplier_orders', $submit_before, $submit_after, $submit_context);

    header('Location: ' . $redirect_with_cycle);
    exit;
}

// --- Action: Receive ---
if ($action === 'receive') {
    $so_id = isset($_POST['supplier_order_id']) ? (int)$_POST['supplier_order_id'] : 0;
    if ($so_id <= 0) {
        set_flash('error', 'Invalid supplier order.');
        header('Location: ' . $redirect_with_cycle);
        exit;
    }

    $before_status = null;
    $before_stmt = db_prepare_execute(
        $conn,
        "SELECT status, cycle_id, supplier_id FROM po_supplier_orders WHERE id = ? LIMIT 1",
        'i',
        array($so_id)
    );
    if ($before_stmt !== false) {
        $before_row = db_fetch_one($before_stmt);
        mysqli_stmt_close($before_stmt);
        if ($before_row) {
            $before_status = $before_row;
        }
    }

    $result = receive_supplier_order($conn, $so_id);

    if ($result['success']) {
        set_flash('success', $result['message']);

        $after_status = array(
            'status' => SO_RECEIVED,
            'id' => (int)$so_id
        );

        $receive_context = array(
            'action' => 'receive',
            'source' => 'accounting_process_supplier_order'
        );

        log_activity($conn, $user_id, get_current_user_name(), 'Update', 'supplier_order',
            'Received supplier order #' . $so_id,
            $so_id, 'po_supplier_orders', $before_status, $after_status, $receive_context);
    } else {
        set_flash('error', $result['message']);
    }

    header('Location: ' . $redirect_with_cycle);
    exit;
}

// Unknown action
set_flash('error', 'Unknown action.');
header('Location: ' . $redirect_with_cycle);
exit;
