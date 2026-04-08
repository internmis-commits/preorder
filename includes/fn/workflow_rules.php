<?php
/**
 * Workflow Rules — Centralized transition maps and shared validators
 * PHP 5.6.3 Compatible
 */

/**
 * Canonical cycle status transitions.
 *
 * @return array
 */
function get_cycle_transition_map() {
    return array(
        CYCLE_OPEN              => array(CYCLE_CLOSED),
        CYCLE_CLOSED            => array(CYCLE_OPEN, CYCLE_SUPPLIER_ORDERED),
        CYCLE_SUPPLIER_ORDERED  => array(CYCLE_CLOSED, CYCLE_RECEIVED),
        CYCLE_RECEIVED          => array(CYCLE_SUPPLIER_ORDERED, CYCLE_PRICED),
        CYCLE_PRICED            => array(CYCLE_RECEIVED, CYCLE_ACTUALS_ENCODED),
        CYCLE_ACTUALS_ENCODED   => array(CYCLE_PRICED, CYCLE_COMPLETED),
        CYCLE_COMPLETED         => array(),
        // Legacy statuses — allow forward transition to nearest new equivalent
        CYCLE_PRICING           => array(CYCLE_SUPPLIER_ORDERED, CYCLE_PRICED),
        CYCLE_SUBMITTED         => array(CYCLE_RECEIVED),
        CYCLE_DELIVERED         => array(CYCLE_COMPLETED, CYCLE_RECEIVED)
    );
}

/**
 * Canonical preorder status transitions.
 *
 * @return array
 */
function get_preorder_transition_map() {
    return array(
        STATUS_PENDING_PRICING => array(STATUS_SUBMITTED, STATUS_CANCELLED, STATUS_PRICED),
        STATUS_PRICED          => array(STATUS_SUBMITTED, STATUS_DELIVERED),
        STATUS_SUBMITTED       => array(STATUS_DELIVERED, STATUS_FULFILLED),
        STATUS_DELIVERED       => array(STATUS_FULFILLED),
        STATUS_FULFILLED       => array(STATUS_CLOSED),
        STATUS_CLOSED          => array(),
        STATUS_CANCELLED       => array()
    );
}

/**
 * Check cycle status transition validity.
 *
 * @param string $from_status
 * @param string $to_status
 * @return bool
 */
function can_transition_cycle_status($from_status, $to_status) {
    if ($from_status === $to_status) {
        return true;
    }

    $map = get_cycle_transition_map();
    if (!isset($map[$from_status])) {
        return false;
    }

    return in_array($to_status, $map[$from_status], true);
}

/**
 * Check preorder status transition validity.
 *
 * @param string $from_status
 * @param string $to_status
 * @return bool
 */
function can_transition_preorder_status($from_status, $to_status) {
    if ($from_status === $to_status) {
        return true;
    }

    $map = get_preorder_transition_map();
    if (!isset($map[$from_status])) {
        return false;
    }

    return in_array($to_status, $map[$from_status], true);
}

/**
 * Finalized cycle status check.
 *
 * @param string $status
 * @return bool
 */
function is_cycle_finalized_status($status) {
    return ($status === CYCLE_COMPLETED);
}

/**
 * Get cycle status by ID.
 *
 * @param mysqli $conn
 * @param int    $cycle_id
 * @return string|null
 */
function get_cycle_status_by_id($conn, $cycle_id) {
    $stmt = db_prepare_execute($conn, "SELECT status FROM po_cycles WHERE id = ?", 'i', array((int)$cycle_id));
    if ($stmt === false) {
        return null;
    }

    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);

    return $row ? $row['status'] : null;
}

/**
 * Validate that a cycle is writable (not finalized).
 *
 * @param mysqli $conn
 * @param int    $cycle_id
 * @param string $action_label
 * @return array
 */
function validate_cycle_writable($conn, $cycle_id, $action_label) {
    $status = get_cycle_status_by_id($conn, (int)$cycle_id);
    if ($status === null) {
        return array('success' => false, 'message' => 'Cycle not found.', 'cycle_status' => null);
    }

    if (is_cycle_finalized_status($status)) {
        return array(
            'success' => false,
            'message' => $action_label . ' is blocked because this cycle is finalized.',
            'cycle_status' => $status
        );
    }

    return array('success' => true, 'message' => '', 'cycle_status' => $status);
}

/**
 * Shared payment eligibility validator.
 *
 * @param mysqli $conn
 * @param int    $preorder_id
 * @param float  $payment_amount
 * @return array
 */
function can_process_payment($conn, $preorder_id, $payment_amount) {
    $preorder_id = (int)$preorder_id;
    $payment_amount = (float)$payment_amount;

    if ($preorder_id <= 0) {
        return array('success' => false, 'message' => 'Invalid pre-order selected.');
    }

    $preorder = get_preorder_detail($conn, $preorder_id);
    if (!$preorder) {
        return array('success' => false, 'message' => 'Pre-order not found.');
    }

    // NOTE: Payment collection is exempt from cycle-writable checks.
    // Employees must be able to pay for orders even after a cycle is completed.
    // Cycle guards still apply to ordering, pricing, and delivery operations.

    $ful_stmt = db_prepare_execute(
        $conn,
        "SELECT status FROM po_fulfillment WHERE preorder_id = ? ORDER BY id DESC LIMIT 1",
        'i',
        array($preorder_id)
    );

    if ($ful_stmt === false) {
        return array('success' => false, 'message' => 'Unable to validate fulfillment status.');
    }

    $fulfillment = db_fetch_one($ful_stmt);
    mysqli_stmt_close($ful_stmt);

    if (!$fulfillment || $fulfillment['status'] !== FULFILL_RELEASED) {
        return array('success' => false, 'message' => 'Order must be released before payment can be recorded.');
    }

    $outstanding = get_preorder_outstanding_balance($conn, $preorder_id);
    if ($outstanding <= 0.005) {
        return array('success' => false, 'message' => 'This order has no outstanding balance.');
    }

    if ($payment_amount > 0 && $payment_amount > ($outstanding + 0.005)) {
        return array(
            'success' => false,
            'message' => 'Payment exceeds outstanding balance of ' . format_peso($outstanding) . '.',
            'outstanding' => $outstanding,
            'preorder' => $preorder
        );
    }

    return array(
        'success' => true,
        'message' => '',
        'outstanding' => $outstanding,
        'preorder' => $preorder
    );
}
