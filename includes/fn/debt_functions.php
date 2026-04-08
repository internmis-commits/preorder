<?php
/**
 * Debt Functions — Employee debt ledger management
 * PHP 5.6.3 Compatible
 *
 * Functions: create_debt_record, get_debt_by_preorder, get_employee_unpaid_debts,
 *            update_debt_status, get_debt_summary
 *
 * SAFETY:
 * - Never deletes debt records (soft state changes via status)
 * - One debt per preorder (maintains 1:1 relationship)
 * - Automatic sync with po_balances aggregate
 */

/**
 * Create or update a debt record for a preorder.
 * Ensures one debt record per preorder (upsert pattern).
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @param int    $employee_id  employees.id
 * @param float  $amount       Final debt amount (based on actual quantities)
 * @param int    $cycle_id     po_cycles.id
 * @param int    $created_by   po_users.id (who finalized delivery)
 * @return bool  True if debt record created/updated
 */
function create_debt_record($conn, $preorder_id, $employee_id, $amount, $cycle_id, $created_by = 0) {
    if ($preorder_id <= 0 || $employee_id <= 0 || $amount < 0) {
        error_log("create_debt_record: Invalid parameters. preorder_id=$preorder_id, employee_id=$employee_id, amount=$amount");
        return false;
    }

    // Check if debt already exists for this preorder
    $existing = get_debt_by_preorder($conn, $preorder_id);
    
    if ($existing) {
        // Update existing debt record (amount may have changed due to delivery adjustment)
        $sql = "UPDATE po_employee_debt_ledger 
                SET debt_amount = ?, status = 'unpaid', notes = CONCAT(notes, ' [updated from ', ?, ']'),
                    date_updated = NOW()
                WHERE preorder_id = ?";
        $stmt = db_prepare_execute($conn, $sql, 'dsi', 
            array($amount, (float)$existing['debt_amount'], $preorder_id)
        );
    } else {
        // Create new debt record
        $sql = "INSERT INTO po_employee_debt_ledger 
                (preorder_id, employee_id, cycle_id, debt_amount, status, notes, created_by, date_created)
                VALUES (?, ?, ?, ?, 'unpaid', 'Created on delivery finalization', ?, NOW())";
        $stmt = db_prepare_execute($conn, $sql, 'iiddi', 
            array($preorder_id, $employee_id, $cycle_id, $amount, $created_by)
        );
    }

    if ($stmt === false) {
        error_log("create_debt_record: SQL error for preorder_id=$preorder_id: " . mysqli_error($conn));
        return false;
    }
    mysqli_stmt_close($stmt);

    // Keep compatibility employee debts table in sync
    $sql_compat = "INSERT INTO po_employee_debts
                      (employee_id, order_id, amount, status, created_at, updated_at)
                   VALUES (?, ?, ?, 'UNPAID', NOW(), NOW())
                   ON DUPLICATE KEY UPDATE
                      amount = VALUES(amount),
                      status = 'UNPAID',
                      updated_at = NOW()";
    $stmt_compat = db_prepare_execute($conn, $sql_compat, 'iid',
        array($employee_id, $preorder_id, $amount)
    );
    if ($stmt_compat !== false) {
        mysqli_stmt_close($stmt_compat);
    }

    return true;
}

/**
 * Get debt record for a specific preorder.
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @return array|null  Debt record or null
 */
function get_debt_by_preorder($conn, $preorder_id) {
    $sql = "SELECT * FROM po_employee_debt_ledger WHERE preorder_id = ? LIMIT 1";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$preorder_id));
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get all open debts for an employee.
 * Used during order creation to check if employee can order.
 *
 * @param mysqli $conn         Database connection
 * @param int    $employee_id  employees.id
 * @return array  Array of unpaid debt records
 */
function get_employee_unpaid_debts($conn, $employee_id) {
    $sql = "SELECT * FROM po_employee_debt_ledger 
            WHERE employee_id = ? AND status IN ('unpaid', 'partial')
            ORDER BY date_created DESC";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$employee_id));
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get total unpaid debt for an employee.
 *
 * @param mysqli $conn         Database connection
 * @param int    $employee_id  employees.id
 * @return float  Total unpaid amount
 */
function get_employee_total_unpaid_debt($conn, $employee_id) {
    $sql = "SELECT COALESCE(SUM(debt_amount), 0) AS total_unpaid 
            FROM po_employee_debt_ledger 
            WHERE employee_id = ? AND status IN ('unpaid', 'partial')";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$employee_id));
    if ($stmt === false) {
        return 0;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (float)$row['total_unpaid'] : 0;
}

/**
 * Update debt status when payment is recorded.
 * Called from process_payment.php after payment is inserted.
 *
 * @param mysqli $conn        Database connection
 * @param int    $preorder_id po_preorders.id
 * @param float  $paid_amount Amount just paid
 * @return array  {success: bool, message: string, debt_status: string}
 */
function update_debt_on_payment($conn, $preorder_id, $paid_amount) {
    if ($preorder_id <= 0 || $paid_amount <= 0) {
        return array('success' => false, 'message' => 'Invalid parameters.');
    }

    $debt = get_debt_by_preorder($conn, $preorder_id);
    if (!$debt) {
        return array('success' => false, 'message' => 'No debt record found for this preorder.');
    }

    // Use cumulative payments to determine remaining balance (not just current payment)
    $outstanding = get_preorder_outstanding_balance($conn, $preorder_id);
    $new_status = ($outstanding <= 0.01) ? 'paid' : 'partial';

    $sql = "UPDATE po_employee_debt_ledger 
            SET status = ?, date_updated = NOW(),
                notes = CONCAT(notes, ' [payment: ', ?, ']')
            WHERE preorder_id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'sdi', 
        array($new_status, $paid_amount, $preorder_id)
    );

    if ($stmt === false) {
        return array('success' => false, 'message' => 'Failed to update debt status.');
    }
    mysqli_stmt_close($stmt);

    // Keep compatibility employee debts table in sync
    $compat_status = 'UNPAID';
    if ($new_status === 'partial') {
        $compat_status = 'PARTIAL';
    }
    if ($new_status === 'paid') {
        $compat_status = 'PAID';
    }
    $sql_compat = "UPDATE po_employee_debts
                   SET status = ?,
                       paid_at = CASE WHEN ? = 'PAID' THEN NOW() ELSE paid_at END,
                       updated_at = NOW()
                   WHERE order_id = ?";
    $stmt_compat = db_prepare_execute($conn, $sql_compat, 'ssi',
        array($compat_status, $compat_status, $preorder_id)
    );
    if ($stmt_compat !== false) {
        mysqli_stmt_close($stmt_compat);
    }

    return array(
        'success' => true,
        'message' => 'Debt status updated to ' . $new_status,
        'debt_status' => $new_status,
        'remaining' => max(0, (float)$outstanding)
    );
}

/**
 * Get debt summary by employee for a cycle.
 * Used in reports and dashboard.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  po_cycles.id (optional, omit for all)
 * @return array  Array of employee debt summaries
 */
function get_debt_summary($conn, $cycle_id = 0) {
    $sql = "SELECT dl.employee_id, e.full_name, e.employee_id AS emp_number,
                   COUNT(dl.id) AS order_count,
                   SUM(CASE WHEN dl.status = 'unpaid' THEN dl.debt_amount ELSE 0 END) AS unpaid_amount,
                   SUM(CASE WHEN dl.status = 'partial' THEN dl.debt_amount ELSE 0 END) AS partial_amount,
                   SUM(CASE WHEN dl.status = 'paid' THEN dl.debt_amount ELSE 0 END) AS paid_amount,
                   MAX(dl.date_created) AS last_debt_date
            FROM po_employee_debt_ledger dl
            JOIN " . POS_DB . ".employees e ON e.id = dl.employee_id
            WHERE 1=1";

    $types = '';
    $params = array();

    if ((int)$cycle_id > 0) {
        $sql .= " AND dl.cycle_id = ?";
        $types .= 'i';
        $params[] = (int)$cycle_id;
    }

    $sql .= " GROUP BY dl.employee_id, e.full_name, e.employee_id
              ORDER BY unpaid_amount DESC, e.full_name";

    $stmt = db_prepare_execute($conn, $sql, $types, $params);
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Validate if employee can place new order based on debt status.
 * In contrast to balance check, this checks per-order debts.
 *
 * @param mysqli $conn         Database connection
 * @param int    $employee_id  employees.id
 * @return array  {can_order: bool, reason: string, unpaid_total: float}
 */
function check_employee_can_order_by_debt($conn, $employee_id) {
    $unpaid_debts = get_employee_unpaid_debts($conn, $employee_id);
    $unpaid_total = get_employee_total_unpaid_debt($conn, $employee_id);

    if (!empty($unpaid_debts) && $unpaid_total > 0) {
        return array(
            'can_order' => false,
            'reason' => 'You have an unpaid or partially paid balance from a previous cycle. Please settle it before placing a new order.',
            'unpaid_total' => $unpaid_total,
            'unpaid_count' => count($unpaid_debts)
        );
    }

    return array(
        'can_order' => true,
        'reason' => 'No unpaid debts',
        'unpaid_total' => 0,
        'unpaid_count' => 0
    );
}
