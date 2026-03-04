<?php
/**
 * Balance Functions — Employee balance tracking and recalculation
 * PHP 5.6.3 Compatible
 *
 * Functions: get_employee_balance, get_unpaid_employees,
 *            recalculate_employee_balance, count_unpaid_employees
 */

/**
 * Get an employee's pre-order balance.
 *
 * @param mysqli $conn         Database connection
 * @param int    $employee_id  employees.id
 * @return array|null  Balance row or null if no balance record
 */
function get_employee_balance($conn, $employee_id) {
    $sql = "SELECT * FROM po_balances WHERE employee_id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array($employee_id));
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get all employees with unpaid balances.
 *
 * @param mysqli $conn  Database connection
 * @return array
 */
function get_unpaid_employees($conn) {
    $sql = "SELECT b.*, e.full_name, e.employee_id AS emp_number
            FROM po_balances b
            JOIN " . POS_DB . ".employees e ON e.id = b.employee_id
            WHERE b.has_unpaid = 1
            ORDER BY b.balance DESC";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Recalculate and update an employee's po_balances record.
 *
 * @param mysqli $conn         Database connection
 * @param int    $employee_id  employees.id
 * @return bool
 */
function recalculate_employee_balance($conn, $employee_id) {
    // Sum all order totals
    $sql_ordered = "SELECT COALESCE(SUM(total_amount), 0) AS total_ordered,
                           MAX(date_created) AS last_order_date
                    FROM po_preorders WHERE employee_id = ?";
    $stmt1 = db_prepare_execute($conn, $sql_ordered, 'i', array($employee_id));
    if ($stmt1 === false) return false;
    $r1 = db_fetch_one($stmt1);
    mysqli_stmt_close($stmt1);
    $total_ordered = $r1 ? (float)$r1['total_ordered'] : 0;
    $last_order_date = $r1 ? $r1['last_order_date'] : null;

    // Sum all payments
    $sql_paid = "SELECT COALESCE(SUM(amount), 0) AS total_paid,
                        MAX(payment_date) AS last_payment_date
                 FROM po_payments WHERE employee_id = ?";
    $stmt2 = db_prepare_execute($conn, $sql_paid, 'i', array($employee_id));
    if ($stmt2 === false) return false;
    $r2 = db_fetch_one($stmt2);
    mysqli_stmt_close($stmt2);
    $total_paid = $r2 ? (float)$r2['total_paid'] : 0;
    $last_payment_date = $r2 ? $r2['last_payment_date'] : null;

    $balance = $total_ordered - $total_paid;
    $has_unpaid = ($balance > 0.005) ? 1 : 0;

    // Upsert balance
    $existing = get_employee_balance($conn, $employee_id);
    if ($existing) {
        $sql3 = "UPDATE po_balances SET total_ordered = ?, total_paid = ?, balance = ?, has_unpaid = ?,
                        last_order_date = ?, last_payment_date = ?, date_updated = NOW()
                 WHERE employee_id = ?";
        $stmt3 = db_prepare_execute($conn, $sql3, 'dddissi', array(
            $total_ordered, $total_paid, $balance, $has_unpaid,
            $last_order_date, $last_payment_date, $employee_id
        ));
    } else {
        $sql3 = "INSERT INTO po_balances (employee_id, total_ordered, total_paid, balance, has_unpaid, last_order_date, last_payment_date, date_updated)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
        $stmt3 = db_prepare_execute($conn, $sql3, 'idddiss', array(
            $employee_id, $total_ordered, $total_paid, $balance, $has_unpaid,
            $last_order_date, $last_payment_date
        ));
    }

    if ($stmt3 === false) return false;
    mysqli_stmt_close($stmt3);
    return true;
}

/**
 * Count unpaid employees (with positive balance).
 *
 * @param mysqli $conn  Database connection
 * @return int
 */
function count_unpaid_employees($conn) {
    $sql = "SELECT COUNT(*) AS cnt FROM po_balances WHERE has_unpaid = 1";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) return 0;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['cnt'] : 0;
}
