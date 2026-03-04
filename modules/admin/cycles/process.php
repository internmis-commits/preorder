<?php
/**
 * Cycle Process Handler — Create, update status
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

$redirect = '../cycles/list.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

$action = isset($_POST['action']) ? trim($_POST['action']) : '';

// ============================================================
// ACTION: Create new cycle
// ============================================================
if ($action === 'create') {
    $start_date       = isset($_POST['start_date']) ? trim($_POST['start_date']) : '';
    $end_date         = isset($_POST['end_date']) ? trim($_POST['end_date']) : '';
    $cutoff_date      = isset($_POST['cutoff_date']) ? trim($_POST['cutoff_date']) : '';
    $pricing_deadline = isset($_POST['pricing_deadline']) ? trim($_POST['pricing_deadline']) : '';
    $delivery_date    = isset($_POST['delivery_date']) ? trim($_POST['delivery_date']) : '';
    $notes            = isset($_POST['notes']) ? trim($_POST['notes']) : '';

    // Validation — required fields
    if (empty($start_date) || empty($end_date) || empty($cutoff_date)) {
        set_flash('error', 'Start date, end date, and cutoff date are required.');
        header('Location: ' . $redirect);
        exit;
    }

    // Validation — date order
    if ($end_date < $start_date) {
        set_flash('error', 'End date cannot be before start date.');
        header('Location: ' . $redirect);
        exit;
    }
    if ($cutoff_date < $start_date || $cutoff_date > $end_date) {
        set_flash('error', 'Cutoff date must be between start and end date.');
        header('Location: ' . $redirect);
        exit;
    }
    if (!empty($pricing_deadline) && $pricing_deadline < $start_date) {
        set_flash('error', 'Pricing deadline cannot be before start date.');
        header('Location: ' . $redirect);
        exit;
    }
    if (!empty($delivery_date) && $delivery_date < $start_date) {
        set_flash('error', 'Delivery date cannot be before start date.');
        header('Location: ' . $redirect);
        exit;
    }

    // Convert date inputs to datetime for cutoff and pricing_deadline
    // Append end-of-day time if only date is provided
    if (strlen($cutoff_date) === 10) {
        $cutoff_date .= ' 23:59:59';
    }
    if (strlen($pricing_deadline) === 10 && !empty($pricing_deadline)) {
        $pricing_deadline .= ' 23:59:59';
    }

    $data = array(
        'start_date'       => $start_date,
        'end_date'         => $end_date,
        'cutoff_date'      => $cutoff_date,
        'pricing_deadline' => !empty($pricing_deadline) ? $pricing_deadline : $cutoff_date,
        'delivery_date'    => $delivery_date,
        'notes'            => $notes,
        'created_by'       => get_current_user_id()
    );

    $result = create_cycle($conn, $data);

    if ($result['success']) {
        log_activity($conn, get_current_user_id(), get_current_user_name(),
            'Create', 'cycle', 'Created cycle ' . $result['cycle_code'],
            $result['id'], 'cycle');
        set_flash('success', 'Cycle ' . $result['cycle_code'] . ' created successfully.');
    } else {
        set_flash('error', $result['message']);
    }

    header('Location: ' . $redirect);
    exit;
}

// ============================================================
// ACTION: Update cycle status
// ============================================================
if ($action === 'update_status') {
    $cycle_id   = isset($_POST['cycle_id']) ? (int)$_POST['cycle_id'] : 0;
    $new_status = isset($_POST['new_status']) ? trim($_POST['new_status']) : '';

    if ($cycle_id <= 0 || empty($new_status)) {
        set_flash('error', 'Invalid cycle or status.');
        header('Location: ' . $redirect);
        exit;
    }

    // Validate status is allowed
    $allowed = array(CYCLE_OPEN, CYCLE_CLOSED, CYCLE_PRICING, CYCLE_PRICED,
                     CYCLE_SUBMITTED, CYCLE_DELIVERED, CYCLE_COMPLETED);
    if (!in_array($new_status, $allowed)) {
        set_flash('error', 'Invalid status value.');
        header('Location: ' . $redirect);
        exit;
    }

    $cycle = get_cycle_by_id($conn, $cycle_id);
    if (!$cycle) {
        set_flash('error', 'Cycle not found.');
        header('Location: ' . $redirect);
        exit;
    }

    $success = update_cycle_status($conn, $cycle_id, $new_status);

    if ($success) {
        log_activity($conn, get_current_user_id(), get_current_user_name(),
            'Update', 'cycle',
            'Changed cycle ' . $cycle['cycle_code'] . ' status from ' . $cycle['status'] . ' to ' . $new_status,
            $cycle_id, 'cycle');
        set_flash('success', 'Cycle ' . $cycle['cycle_code'] . ' status changed to "' . $new_status . '".');
    } else {
        set_flash('error', 'Failed to update cycle status.');
    }

    header('Location: ' . $redirect);
    exit;
}

// Unknown action
set_flash('error', 'Unknown action.');
header('Location: ' . $redirect);
exit;
