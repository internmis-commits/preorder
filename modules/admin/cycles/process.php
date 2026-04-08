<?php
/**
 * Cycle Process Handler — Create, update status
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin_or_accounting();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

$redirect = '../cycles/list.php';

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

$action = isset($_POST['action']) ? trim($_POST['action']) : '';

function cycle_normalize_date_input($value) {
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }
    return substr($value, 0, 10);
}

function cycle_validate_date_rules($start_date, $end_date, $cutoff_date, $pricing_deadline, $delivery_date) {
    if ($start_date === '' || $end_date === '' || $cutoff_date === '') {
        return array('success' => false, 'message' => 'Start date, end date, and cutoff date are required.');
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $cutoff_date)
        || ($pricing_deadline !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $pricing_deadline))
        || ($delivery_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $delivery_date))) {
        return array('success' => false, 'message' => 'One or more dates are invalid.');
    }

    if ($start_date >= $end_date) {
        return array('success' => false, 'message' => 'Start date must be before end date.');
    }

    if ($cutoff_date < $start_date || $cutoff_date > $end_date) {
        return array('success' => false, 'message' => 'Cutoff date must be within the cycle period.');
    }

    if ($pricing_deadline !== '' && $pricing_deadline <= $cutoff_date) {
        return array('success' => false, 'message' => 'Pricing deadline must be after cutoff date.');
    }

    if ($delivery_date !== '' && $delivery_date <= $end_date) {
        return array('success' => false, 'message' => 'Delivery date must be after end date.');
    }

    return array('success' => true, 'message' => '');
}

// ============================================================
// ACTION: Create new cycle
// ============================================================
if ($action === 'create') {
    $start_date       = cycle_normalize_date_input(isset($_POST['start_date']) ? $_POST['start_date'] : '');
    $end_date         = cycle_normalize_date_input(isset($_POST['end_date']) ? $_POST['end_date'] : '');
    $cutoff_date      = cycle_normalize_date_input(isset($_POST['cutoff_date']) ? $_POST['cutoff_date'] : '');
    $pricing_deadline = cycle_normalize_date_input(isset($_POST['pricing_deadline']) ? $_POST['pricing_deadline'] : '');
    $delivery_date    = cycle_normalize_date_input(isset($_POST['delivery_date']) ? $_POST['delivery_date'] : '');
    $notes            = isset($_POST['notes']) ? trim($_POST['notes']) : '';

    $date_check = cycle_validate_date_rules($start_date, $end_date, $cutoff_date, $pricing_deadline, $delivery_date);
    if (!$date_check['success']) {
        set_flash('error', $date_check['message']);
        header('Location: ' . $redirect);
        exit;
    }

    if ($pricing_deadline === '') {
        $pricing_deadline = date('Y-m-d', strtotime($cutoff_date . ' +1 day'));
    }

    // Convert date inputs to datetime for cutoff and pricing_deadline
    // Append end-of-day time if only date is provided
    $cutoff_datetime = $cutoff_date . ' 23:59:59';
    $pricing_datetime = $pricing_deadline . ' 23:59:59';

    $data = array(
        'start_date'       => $start_date,
        'end_date'         => $end_date,
        'cutoff_date'      => $cutoff_datetime,
        'pricing_deadline' => $pricing_datetime,
        'delivery_date'    => $delivery_date,
        'notes'            => $notes,
        'created_by'       => get_current_user_id()
    );

    $result = create_cycle($conn, $data);

    if ($result['success']) {
        log_activity($conn, get_current_user_id(), get_current_user_name(),
            'Cycle Created', 'cycle',
            'Created cycle ' . $result['cycle_code'] . "\n"
            . 'Start Date: ' . $start_date . "\n"
            . 'End Date: ' . $end_date . "\n"
            . 'Cutoff: ' . $cutoff_date . "\n"
            . 'Pricing Deadline: ' . $pricing_deadline . "\n"
            . 'Delivery Date: ' . ($delivery_date !== '' ? $delivery_date : 'N/A'),
            $result['id'], 'cycle');
        set_flash('success', 'Cycle ' . $result['cycle_code'] . ' created successfully.');
    } else {
        set_flash('error', $result['message']);
    }

    header('Location: ' . $redirect);
    exit;
}

// ============================================================
// ACTION: Update cycle details
// ============================================================
if ($action === 'update') {
    $cycle_id         = isset($_POST['cycle_id']) ? (int)$_POST['cycle_id'] : 0;
    $cycle_code       = isset($_POST['cycle_code']) ? trim($_POST['cycle_code']) : '';
    $start_date       = cycle_normalize_date_input(isset($_POST['start_date']) ? $_POST['start_date'] : '');
    $end_date         = cycle_normalize_date_input(isset($_POST['end_date']) ? $_POST['end_date'] : '');
    $cutoff_date      = cycle_normalize_date_input(isset($_POST['cutoff_date']) ? $_POST['cutoff_date'] : '');
    $pricing_deadline = cycle_normalize_date_input(isset($_POST['pricing_deadline']) ? $_POST['pricing_deadline'] : '');
    $delivery_date    = cycle_normalize_date_input(isset($_POST['delivery_date']) ? $_POST['delivery_date'] : '');
    $notes            = isset($_POST['notes']) ? trim($_POST['notes']) : '';

    if ($cycle_id <= 0) {
        set_flash('error', 'Invalid cycle selected.');
        header('Location: ' . $redirect);
        exit;
    }

    if ($cycle_code === '') {
        set_flash('error', 'Cycle code is required.');
        header('Location: ' . $redirect);
        exit;
    }

    $date_check = cycle_validate_date_rules($start_date, $end_date, $cutoff_date, $pricing_deadline, $delivery_date);
    if (!$date_check['success']) {
        set_flash('error', $date_check['message']);
        header('Location: ' . $redirect);
        exit;
    }

    if ($pricing_deadline === '') {
        $pricing_deadline = date('Y-m-d', strtotime($cutoff_date . ' +1 day'));
    }

    $cycle = get_cycle_by_id($conn, $cycle_id);
    if (!$cycle) {
        set_flash('error', 'Cycle not found.');
        header('Location: ' . $redirect);
        exit;
    }

    $is_admin = (get_current_user_type() === ROLE_ADMIN);
    if (!$is_admin && $cycle['status'] !== CYCLE_OPEN) {
        set_flash('error', 'Only open cycles can be edited. Admin role is required for locked/completed cycles.');
        header('Location: ' . $redirect);
        exit;
    }

    $old_start = substr((string)$cycle['start_date'], 0, 10);
    $old_end = substr((string)$cycle['end_date'], 0, 10);
    $old_cutoff = substr((string)$cycle['cutoff_date'], 0, 10);
    $old_pricing = substr((string)$cycle['pricing_deadline'], 0, 10);
    $old_delivery = substr((string)$cycle['delivery_date'], 0, 10);
    $old_notes = isset($cycle['notes']) ? trim((string)$cycle['notes']) : '';
    $old_code = isset($cycle['cycle_code']) ? trim((string)$cycle['cycle_code']) : '';

    $count_stmt = db_prepare_execute(
        $conn,
        "SELECT COUNT(*) AS total FROM po_preorders WHERE cycle_id = ?",
        'i',
        array($cycle_id)
    );
    $order_count = 0;
    if ($count_stmt !== false) {
        $count_row = db_fetch_one($count_stmt);
        mysqli_stmt_close($count_stmt);
        $order_count = $count_row ? (int)$count_row['total'] : 0;
    }

    if ($order_count > 0) {
        if ($cycle_code !== $old_code || $start_date !== $old_start || $end_date !== $old_end || $cutoff_date !== $old_cutoff) {
            set_flash('error', 'This cycle already has orders. For safety, cycle code, start date, end date, and cutoff date cannot be changed.');
            header('Location: ' . $redirect);
            exit;
        }
    }

    $cutoff_datetime = $cutoff_date . ' 23:59:59';
    $pricing_datetime = $pricing_deadline . ' 23:59:59';

    $update = update_cycle($conn, $cycle_id, array(
        'cycle_code' => $cycle_code,
        'start_date' => $start_date,
        'end_date' => $end_date,
        'cutoff_date' => $cutoff_datetime,
        'pricing_deadline' => $pricing_datetime,
        'delivery_date' => $delivery_date,
        'notes' => $notes
    ));

    if ($update['success']) {
        $changes_old = array();
        $changes_new = array();
        $lines = array();

        if ($old_code !== $cycle_code) {
            $changes_old['cycle_code'] = $old_code;
            $changes_new['cycle_code'] = $cycle_code;
            $lines[] = 'Cycle Code: ' . $old_code . ' -> ' . $cycle_code;
        }
        if ($old_start !== $start_date) {
            $changes_old['start_date'] = $old_start;
            $changes_new['start_date'] = $start_date;
            $lines[] = 'Start Date: ' . $old_start . ' -> ' . $start_date;
        }
        if ($old_end !== $end_date) {
            $changes_old['end_date'] = $old_end;
            $changes_new['end_date'] = $end_date;
            $lines[] = 'End Date: ' . $old_end . ' -> ' . $end_date;
        }
        if ($old_cutoff !== $cutoff_date) {
            $changes_old['cutoff_date'] = $old_cutoff;
            $changes_new['cutoff_date'] = $cutoff_date;
            $lines[] = 'Cutoff Date: ' . $old_cutoff . ' -> ' . $cutoff_date;
        }
        if ($old_pricing !== $pricing_deadline) {
            $changes_old['pricing_deadline'] = $old_pricing;
            $changes_new['pricing_deadline'] = $pricing_deadline;
            $lines[] = 'Pricing Deadline: ' . $old_pricing . ' -> ' . $pricing_deadline;
        }
        if ($old_delivery !== $delivery_date) {
            $changes_old['delivery_date'] = $old_delivery;
            $changes_new['delivery_date'] = $delivery_date;
            $lines[] = 'Delivery Date: ' . ($old_delivery !== '' ? $old_delivery : 'N/A') . ' -> ' . ($delivery_date !== '' ? $delivery_date : 'N/A');
        }
        if ($old_notes !== $notes) {
            $changes_old['notes'] = $old_notes;
            $changes_new['notes'] = $notes;
            $lines[] = 'Notes updated';
        }

        if (empty($lines)) {
            set_flash('success', 'No changes were detected for cycle ' . $cycle['cycle_code'] . '.');
        } else {
            log_activity(
                $conn,
                get_current_user_id(),
                get_current_user_name(),
                'Cycle Updated',
                'cycle',
                'Cycle details updated' . "\n"
                . 'Cycle: ' . $cycle['cycle_code'] . "\n"
                . implode("\n", $lines),
                $cycle_id,
                'cycle',
                $changes_old,
                $changes_new,
                array('order_count' => $order_count)
            );
            set_flash('success', 'Cycle ' . $cycle_code . ' updated successfully.');
        }
    } else {
        set_flash('error', $update['message']);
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
    $allowed = array(CYCLE_OPEN, CYCLE_CLOSED, CYCLE_SUPPLIER_ORDERED, CYCLE_RECEIVED,
                     CYCLE_PRICED, CYCLE_ACTUALS_ENCODED, CYCLE_COMPLETED,
                     CYCLE_PRICING, CYCLE_SUBMITTED, CYCLE_DELIVERED);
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

    if (!can_transition_cycle_status($cycle['status'], $new_status)) {
        set_flash('error', 'Illegal cycle status transition from ' . $cycle['status'] . ' to ' . $new_status . '.');
        header('Location: ' . $redirect);
        exit;
    }

    if ($new_status === CYCLE_COMPLETED) {
        $open_preorders = count_cycle_non_closed_preorders($conn, $cycle_id);
        if ($open_preorders > 0) {
            set_flash(
                'error',
                'Cannot complete cycle ' . $cycle['cycle_code'] . ' while ' . $open_preorders
                . ' pre-order(s) are still not closed. Finish fulfillment/payment first.'
            );
            header('Location: ' . $redirect);
            exit;
        }
    }

    $success = update_cycle_status($conn, $cycle_id, $new_status);

    // Auto-submit: when cycle closes, mark all non-cancelled pending orders as 'submitted'
    $auto_submitted = 0;
    $auto_reopened = 0;
    if ($success && $new_status === CYCLE_CLOSED) {
        $sub_stmt = db_prepare_execute($conn,
            "UPDATE po_preorders SET status = 'submitted', date_updated = NOW()
             WHERE cycle_id = ? AND status NOT IN ('cancelled')",
            'i', array($cycle_id));
        if ($sub_stmt !== false) {
            $auto_submitted = mysqli_stmt_affected_rows($sub_stmt);
            mysqli_stmt_close($sub_stmt);
        }
    }

    // Re-open: when cycle returns from closed to open, restore submitted orders to pending_pricing
    if ($success && $cycle['status'] === CYCLE_CLOSED && $new_status === CYCLE_OPEN) {
        $reopen_stmt = db_prepare_execute($conn,
            "UPDATE po_preorders SET status = 'pending_pricing', date_updated = NOW()
             WHERE cycle_id = ? AND status = 'submitted'",
            'i', array($cycle_id));
        if ($reopen_stmt !== false) {
            $auto_reopened = mysqli_stmt_affected_rows($reopen_stmt);
            mysqli_stmt_close($reopen_stmt);
        }
    }

    if ($success) {
        $extra_note = '';
        if ($auto_submitted > 0) {
            $extra_note = ' — ' . $auto_submitted . ' pre-order(s) automatically submitted.';
        }
        if ($auto_reopened > 0) {
            $extra_note = ' — ' . $auto_reopened . ' pre-order(s) restored to editable status.';
        }
        log_activity($conn, get_current_user_id(), get_current_user_name(),
            'Cycle Status Updated', 'cycle',
            'Cycle status changed' . "\n"
            . 'Cycle: ' . $cycle['cycle_code'] . "\n"
            . 'Status: ' . $cycle['status'] . ' -> ' . $new_status
            . ($auto_submitted > 0 ? "\n" . $auto_submitted . ' preorder(s) auto-submitted' : '')
            . ($auto_reopened > 0 ? "\n" . $auto_reopened . ' preorder(s) restored to pending_pricing' : ''),
            $cycle_id, 'cycle',
            array('status' => $cycle['status']),
            array('status' => $new_status),
            array('cycle_code' => $cycle['cycle_code']));
        set_flash('success', 'Cycle ' . $cycle['cycle_code'] . ' status changed to "' . $new_status . '".' . $extra_note);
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
