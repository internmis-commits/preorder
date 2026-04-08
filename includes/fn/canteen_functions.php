<?php
/**
 * Canteen / Fulfillment Functions — Order release and fulfillment tracking
 * PHP 5.6.3 Compatible
 *
 * Functions: get_fulfillment_queue, get_fulfillment_progress,
 *            release_order, mark_fulfillment_paid, mark_fulfillment_debt,
 *            get_canteen_stats
 */

/**
 * Check whether po_fulfillment has payment/debt extension columns.
 * Keeps runtime backward compatible before migration is applied.
 *
 * @param mysqli $conn Database connection
 * @return bool
 */
function fulfillment_has_payment_fields($conn) {
    static $has_fields = null;
    if ($has_fields !== null) {
        return $has_fields;
    }

    $sql = "SELECT COUNT(*) AS cnt FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'po_fulfillment' AND column_name = 'payment_status'";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        $has_fields = false;
        return false;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    $has_fields = ($row && (int)$row['cnt'] > 0);
    return $has_fields;
}

/**
 * Build a join that resolves one employee account row per employee.
 * This avoids duplicating fulfillment rows when legacy or duplicate
 * po_users records exist for the same employee.
 *
 * Preference order:
 * 1) active account with section
 * 2) active account
 * 3) any account with section
 * 4) latest account row
 *
 * @return string
 */
function canteen_employee_section_join_sql() {
    return "LEFT JOIN (
                SELECT picked.employee_id, pu.section_id
                FROM po_users pu
                INNER JOIN (
                    SELECT employee_id,
                           COALESCE(
                               MAX(CASE WHEN status = 1 AND section_id IS NOT NULL THEN id END),
                               MAX(CASE WHEN status = 1 THEN id END),
                               MAX(CASE WHEN section_id IS NOT NULL THEN id END),
                               MAX(id)
                           ) AS user_id
                    FROM po_users
                    WHERE user_type = 'Employee'
                      AND employee_id IS NOT NULL
                    GROUP BY employee_id
                ) picked ON picked.user_id = pu.id
            ) emp_user ON emp_user.employee_id = po.employee_id
            LEFT JOIN po_sections sec ON sec.id = emp_user.section_id";
}

/**
 * Get remaining collectible balance for a preorder.
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @return float
 */
function get_preorder_outstanding_balance($conn, $preorder_id) {
    $preorder = get_preorder_detail($conn, $preorder_id);
    if (!$preorder) {
        return 0;
    }

    $stmt = db_prepare_execute(
        $conn,
        "SELECT COALESCE(SUM(amount), 0) AS total_paid FROM po_payments WHERE preorder_id = ?",
        'i',
        array((int)$preorder_id)
    );
    $paid = 0;
    if ($stmt !== false) {
        $row = db_fetch_one($stmt);
        mysqli_stmt_close($stmt);
        $paid = $row ? (float)$row['total_paid'] : 0;
    }

    $outstanding = (float)$preorder['total_amount'] - $paid;
    return ($outstanding > 0.005) ? $outstanding : 0;
}

/**
 * Pick the most relevant cycle for canteen fulfillment.
 * Prefers the latest cycle with submitted/delivered/fulfilled orders,
 * then falls back to the latest cycle overall.
 *
 * @param mysqli $conn Database connection
 * @return array|null
 */
function get_latest_fulfillment_cycle($conn) {
    $sql = "SELECT c.*,
                   COALESCE(po_counts.actionable_orders, 0) AS actionable_orders
            FROM po_cycles c
            LEFT JOIN (
                SELECT cycle_id,
                       SUM(CASE WHEN status IN ('submitted', 'delivered', 'fulfilled') THEN 1 ELSE 0 END) AS actionable_orders
                FROM po_preorders
                GROUP BY cycle_id
            ) po_counts ON po_counts.cycle_id = c.id
            ORDER BY CASE WHEN COALESCE(po_counts.actionable_orders, 0) > 0 THEN 0 ELSE 1 END,
                     FIELD(c.status, 'open', 'closed', 'supplier_ordered', 'received', 'priced', 'actuals_encoded', 'pricing', 'submitted', 'delivered', 'completed'),
                     c.start_date DESC
            LIMIT 1";

    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return get_latest_cycle($conn);
    }

    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? $row : get_latest_cycle($conn);
}

/**
 * Summarize preorder/fulfillment state for a cycle so the canteen UI can explain
 * why the queue is empty without exposing raw SQL/debug output.
 *
 * @param mysqli $conn
 * @param int    $cycle_id
 * @return array
 */
function get_cycle_fulfillment_diagnostics($conn, $cycle_id) {
    $summary = array(
        'total_orders' => 0,
        'pending_pricing_orders' => 0,
        'priced_orders' => 0,
        'submitted_orders' => 0,
        'delivered_orders' => 0,
        'fulfilled_orders' => 0,
        'closed_orders' => 0,
        'non_closed_orders' => 0,
        'actionable_orders' => 0,
        'fulfillment_rows' => 0,
        'released_rows' => 0
    );

    $stmt = db_prepare_execute(
        $conn,
        "SELECT COUNT(*) AS total_orders,
                SUM(CASE WHEN status = 'pending_pricing' THEN 1 ELSE 0 END) AS pending_pricing_orders,
                SUM(CASE WHEN status = 'priced' THEN 1 ELSE 0 END) AS priced_orders,
                SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) AS submitted_orders,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS delivered_orders,
                SUM(CASE WHEN status = 'fulfilled' THEN 1 ELSE 0 END) AS fulfilled_orders,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_orders,
                SUM(CASE WHEN status <> 'closed' THEN 1 ELSE 0 END) AS non_closed_orders,
                SUM(CASE WHEN status IN ('submitted', 'delivered', 'fulfilled') THEN 1 ELSE 0 END) AS actionable_orders
         FROM po_preorders
         WHERE cycle_id = ?",
        'i',
        array((int)$cycle_id)
    );
    if ($stmt !== false) {
        $row = db_fetch_one($stmt);
        mysqli_stmt_close($stmt);
        if ($row) {
            foreach ($summary as $key => $value) {
                if (isset($row[$key])) {
                    $summary[$key] = (int)$row[$key];
                }
            }
        }
    }

    $stmt = db_prepare_execute(
        $conn,
        "SELECT COUNT(*) AS fulfillment_rows,
                SUM(CASE WHEN f.status = 'released' THEN 1 ELSE 0 END) AS released_rows
         FROM po_fulfillment f
         INNER JOIN po_preorders po ON po.id = f.preorder_id
         WHERE po.cycle_id = ?",
        'i',
        array((int)$cycle_id)
    );
    if ($stmt !== false) {
        $row = db_fetch_one($stmt);
        mysqli_stmt_close($stmt);
        if ($row) {
            $summary['fulfillment_rows'] = (int)$row['fulfillment_rows'];
            $summary['released_rows'] = (int)$row['released_rows'];
        }
    }

    return $summary;
}

/**
 * Get fulfillment queue for a cycle (orders with their items).
 *
 * @param mysqli $conn         Database connection
 * @param int    $cycle_id     Cycle ID
 * @param string $status_filter  'pending', 'released', or '' for all
 * @return array  Array of orders, each with 'items' sub-array
 */
function get_fulfillment_queue($conn, $cycle_id, $status_filter = '') {
    $has_payment_fields = fulfillment_has_payment_fields($conn);

    // Get all orders for cycle that are at 'delivered' or 'fulfilled' status
    $select_payment = $has_payment_fields
        ? "COALESCE(f.payment_status, 'pending') AS payment_status, f.payment_date, COALESCE(f.debt_amount, 0) AS debt_amount,"
        : "'pending' AS payment_status, NULL AS payment_date, 0 AS debt_amount,";

    $sql = "SELECT po.id AS preorder_id, po.order_code, po.status AS order_status,
                   po.item_count, po.employee_id,
                   e.full_name, e.employee_id AS emp_number,
                 emp_user.section_id,
                   sec.section_name,
                   f.id AS fulfillment_id, f.status AS fulfill_status,
                   f.released_by, f.release_date, f.notes AS fulfill_notes,
                   " . $select_payment . "
                   rel_user.full_name AS released_by_name
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
             " . canteen_employee_section_join_sql() . "
            LEFT JOIN po_fulfillment f ON f.preorder_id = po.id
            LEFT JOIN po_users rel_user ON rel_user.id = f.released_by
            WHERE po.cycle_id = ?
              AND po.status IN ('delivered', 'fulfilled', 'submitted')";

    $types = 'i';
    $params = array((int)$cycle_id);

    if ($status_filter === 'pending') {
        $sql .= " AND (f.id IS NULL OR f.status <> 'released')";
    } elseif ($status_filter === 'claimed') {
        if ($has_payment_fields) {
            $sql .= " AND f.status = 'released' AND COALESCE(f.payment_status, 'pending') = 'pending'";
        } else {
            $sql .= " AND f.status = 'released'";
        }
    } elseif ($status_filter === 'paid') {
        if ($has_payment_fields) {
            $sql .= " AND f.status = 'released' AND f.payment_status = 'paid'";
        } else {
            $sql .= " AND 1 = 0";
        }
    } elseif ($status_filter === 'debt') {
        if ($has_payment_fields) {
            $sql .= " AND f.status = 'released' AND f.payment_status = 'debt'";
        } else {
            $sql .= " AND 1 = 0";
        }
    } elseif ($status_filter === 'released') {
        $sql .= " AND f.status = 'released'";
    }

    $sql .= " ORDER BY COALESCE(f.status, 'pending') ASC, e.full_name";

    $stmt = db_prepare_execute($conn, $sql, $types, $params);
    if ($stmt === false) return array();
    $orders = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);

    // Fetch items for each order
    foreach ($orders as &$order) {
        $order['items'] = get_preorder_items($conn, $order['preorder_id']);

        $order_total = 0;
        foreach ($order['items'] as &$item) {
            $actual_qty = isset($item['actual_quantity']) && $item['actual_quantity'] !== null
                ? (float)$item['actual_quantity']
                : 0;
            $ordered_qty = (float)$item['quantity'];
            $effective_qty = ($actual_qty > 0) ? $actual_qty : $ordered_qty;

            $unit_price = isset($item['unit_price']) && $item['unit_price'] !== null ? (float)$item['unit_price'] : 0;
            $actual_line_total = isset($item['actual_line_total']) && $item['actual_line_total'] !== null
                ? (float)$item['actual_line_total']
                : 0;
            $line_total = isset($item['line_total']) && $item['line_total'] !== null ? (float)$item['line_total'] : 0;

            $display_line_total = $actual_line_total > 0 ? $actual_line_total : ($line_total > 0 ? $line_total : ($effective_qty * $unit_price));
            $item['display_quantity'] = $effective_qty;
            $item['display_line_total'] = $display_line_total;
            $order_total += $display_line_total;
        }
        unset($item);

        $order['order_total_display'] = $order_total > 0 ? $order_total : (float)$order['total_amount'];
        $is_claimed = (isset($order['fulfill_status']) && $order['fulfill_status'] === 'released');
        $order['claim_status'] = $is_claimed ? 'claimed' : 'pending';

        $pay_status = isset($order['payment_status']) ? strtolower($order['payment_status']) : 'pending';
        if (!in_array($pay_status, array('pending', 'paid', 'debt'))) {
            $pay_status = 'pending';
        }
        if (!$is_claimed) {
            $pay_status = 'pending';
        }
        $order['payment_status'] = $pay_status;
    }
    unset($order);

    return $orders;
}

/**
 * Get fulfillment progress by section for a cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array  Array of sections with released/total counts
 */
function get_fulfillment_progress($conn, $cycle_id) {
    $sql = "SELECT sec.section_name,
                   COUNT(po.id) AS total_orders,
                   SUM(CASE WHEN f.status = 'released' THEN 1 ELSE 0 END) AS released_orders
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
                        " . canteen_employee_section_join_sql() . "
            LEFT JOIN po_fulfillment f ON f.preorder_id = po.id
            WHERE po.cycle_id = ?
              AND po.status IN ('delivered', 'fulfilled', 'submitted')
            GROUP BY sec.section_name
            ORDER BY sec.section_name";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Release an order (mark as fulfilled via po_fulfillment).
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @param int    $released_by  po_users.id
 * @param string $notes        Optional notes
 * @return array  Result with success/message
 */
function release_order($conn, $preorder_id, $released_by, $notes = '') {
    $has_payment_fields = fulfillment_has_payment_fields($conn);

    $preorder = get_preorder_detail($conn, (int)$preorder_id);
    if (!$preorder) {
        return array('success' => false, 'message' => 'Pre-order not found.');
    }

    // NOTE: Release is exempt from cycle-writable checks.
    // Orders delivered before cycle completion must still be releasable to employees.
    // Without this, unreleased orders in completed cycles are permanently stuck.

    // Check if already released
    $check_sql = "SELECT id, status FROM po_fulfillment WHERE preorder_id = ?";
    $check = db_prepare_execute($conn, $check_sql, 'i', array((int)$preorder_id));
    if ($check !== false) {
        $existing = db_fetch_one($check);
        mysqli_stmt_close($check);
        if ($existing && $existing['status'] === 'released') {
            return array('success' => false, 'message' => 'This order has already been released.');
        }
    }

    db_begin_transaction($conn);

    // Upsert fulfillment record
    if (isset($existing) && $existing) {
        if ($has_payment_fields) {
            $sql = "UPDATE po_fulfillment
                    SET status = 'released', released_by = ?, release_date = NOW(),
                        payment_status = 'pending', payment_date = NULL, debt_amount = 0,
                        notes = ?
                    WHERE id = ?";
            $stmt = db_prepare_execute($conn, $sql, 'isi', array($released_by, $notes, (int)$existing['id']));
        } else {
            $sql = "UPDATE po_fulfillment SET status = 'released', released_by = ?, release_date = NOW(), notes = ? WHERE id = ?";
            $stmt = db_prepare_execute($conn, $sql, 'isi', array($released_by, $notes, (int)$existing['id']));
        }
    } else {
        if ($has_payment_fields) {
            $sql = "INSERT INTO po_fulfillment
                        (preorder_id, status, released_by, release_date, payment_status, payment_date, debt_amount, notes, date_created)
                    VALUES
                        (?, 'released', ?, NOW(), 'pending', NULL, 0, ?, NOW())";
            $stmt = db_prepare_execute($conn, $sql, 'iis', array((int)$preorder_id, $released_by, $notes));
        } else {
            $sql = "INSERT INTO po_fulfillment (preorder_id, status, released_by, release_date, notes, date_created)
                    VALUES (?, 'released', ?, NOW(), ?, NOW())";
            $stmt = db_prepare_execute($conn, $sql, 'iis', array((int)$preorder_id, $released_by, $notes));
        }
    }

    if ($stmt === false) {
        db_rollback($conn);
        return array('success' => false, 'message' => 'Failed to record fulfillment.');
    }
    mysqli_stmt_close($stmt);

    // Update preorder status to fulfilled
    update_preorder_status($conn, $preorder_id, 'fulfilled');

    db_commit($conn);
    return array('success' => true, 'message' => 'Order released successfully.');
}

/**
 * Mark a claimed order as paid.
 * Records payment and updates fulfillment payment status.
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @param int    $user_id      po_users.id
 * @param string $notes        Optional notes
 * @return array
 */
function mark_fulfillment_paid($conn, $preorder_id, $user_id, $notes = '') {
    if (!fulfillment_has_payment_fields($conn)) {
        return array('success' => false, 'message' => 'Fulfillment payment fields are missing. Please run migration 004 first.');
    }

    $payment_guard = can_process_payment($conn, (int)$preorder_id, 0);
    if (!$payment_guard['success']) {
        return array('success' => false, 'message' => $payment_guard['message']);
    }

    $preorder = $payment_guard['preorder'];

    $outstanding = get_preorder_outstanding_balance($conn, $preorder_id);
    if ($outstanding > 0) {
        $payment = record_payment($conn, array(
            'preorder_id' => (int)$preorder_id,
            'employee_id' => (int)$preorder['employee_id'],
            'amount' => (float)$outstanding,
            'payment_method' => 'Cash',
            'payment_date' => date('Y-m-d'),
            'reference_no' => '',
            'notes' => 'Auto-recorded from canteen fulfillment mark-paid. ' . $notes,
            'recorded_by' => (int)$user_id
        ));

        if (!$payment['success']) {
            return array('success' => false, 'message' => $payment['message']);
        }
    }

    $upd_stmt = db_prepare_execute(
        $conn,
        "UPDATE po_fulfillment
         SET payment_status = 'paid', payment_date = NOW(), debt_amount = 0,
             notes = CONCAT(notes, CASE WHEN notes = '' THEN '' ELSE ' | ' END, ?)
         WHERE preorder_id = ?",
        'si',
        array('Marked PAID by canteen', (int)$preorder_id)
    );

    if ($upd_stmt === false) {
        return array('success' => false, 'message' => 'Failed to update fulfillment payment status.');
    }
    mysqli_stmt_close($upd_stmt);

    return array('success' => true, 'message' => 'Order marked as paid successfully.');
}

/**
 * Mark a claimed order as debt.
 * Creates/updates debt ledger and updates fulfillment payment status.
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @param int    $user_id      po_users.id
 * @param string $notes        Optional notes
 * @return array
 */
function mark_fulfillment_debt($conn, $preorder_id, $user_id, $notes = '') {
    if (!fulfillment_has_payment_fields($conn)) {
        return array('success' => false, 'message' => 'Fulfillment payment fields are missing. Please run migration 004 first.');
    }

    $payment_guard = can_process_payment($conn, (int)$preorder_id, 0);
    if (!$payment_guard['success']) {
        return array('success' => false, 'message' => $payment_guard['message']);
    }

    $preorder = $payment_guard['preorder'];

    $outstanding = get_preorder_outstanding_balance($conn, $preorder_id);
    if ($outstanding <= 0) {
        return array('success' => false, 'message' => 'No outstanding amount found. Use Mark Paid instead.');
    }

    db_begin_transaction($conn);

    $debt_ok = create_debt_record(
        $conn,
        (int)$preorder_id,
        (int)$preorder['employee_id'],
        (float)$outstanding,
        (int)$preorder['cycle_id'],
        (int)$user_id
    );

    if (!$debt_ok) {
        db_rollback($conn);
        return array('success' => false, 'message' => 'Failed to create debt record.');
    }

    $upd_stmt = db_prepare_execute(
        $conn,
        "UPDATE po_fulfillment
         SET payment_status = 'debt', payment_date = NULL, debt_amount = ?,
             notes = CONCAT(notes, CASE WHEN notes = '' THEN '' ELSE ' | ' END, ?)
         WHERE preorder_id = ?",
        'dsi',
        array((float)$outstanding, 'Marked DEBT by canteen', (int)$preorder_id)
    );

    if ($upd_stmt === false) {
        db_rollback($conn);
        return array('success' => false, 'message' => 'Failed to update fulfillment debt status.');
    }
    mysqli_stmt_close($upd_stmt);

    db_commit($conn);
    return array('success' => true, 'message' => 'Order marked as debt successfully.');
}

/**
 * Get canteen dashboard stats for a cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array  Keys: total_orders, pending_release, released_count, total_items
 */
function get_canteen_stats($conn, $cycle_id) {
    $result = array(
        'total_orders' => 0,
        'pending_release' => 0,
        'released_count' => 0,
        'total_items' => 0,
        'claimed_count' => 0,
        'paid_count' => 0,
        'debt_count' => 0
    );

    $has_payment_fields = fulfillment_has_payment_fields($conn);

    if ($has_payment_fields) {
        $sql = "SELECT COUNT(po.id) AS total_orders,
                       SUM(CASE WHEN f.status = 'released' THEN 1 ELSE 0 END) AS released_count,
                       SUM(CASE WHEN f.status = 'released' AND COALESCE(f.payment_status, 'pending') = 'pending' THEN 1 ELSE 0 END) AS claimed_count,
                       SUM(CASE WHEN f.status = 'released' AND f.payment_status = 'paid' THEN 1 ELSE 0 END) AS paid_count,
                       SUM(CASE WHEN f.status = 'released' AND f.payment_status = 'debt' THEN 1 ELSE 0 END) AS debt_count,
                       SUM(po.item_count) AS total_items
                FROM po_preorders po
                LEFT JOIN po_fulfillment f ON f.preorder_id = po.id
                WHERE po.cycle_id = ?
                  AND po.status IN ('delivered', 'fulfilled', 'submitted')";
    } else {
        $sql = "SELECT COUNT(po.id) AS total_orders,
                       SUM(CASE WHEN f.status = 'released' THEN 1 ELSE 0 END) AS released_count,
                       SUM(po.item_count) AS total_items
                FROM po_preorders po
                LEFT JOIN po_fulfillment f ON f.preorder_id = po.id
                WHERE po.cycle_id = ?
                  AND po.status IN ('delivered', 'fulfilled', 'submitted')";
    }

    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt !== false) {
        $row = db_fetch_one($stmt);
        mysqli_stmt_close($stmt);
        if ($row) {
            $result['total_orders'] = (int)$row['total_orders'];
            $result['released_count'] = (int)$row['released_count'];
            $result['total_items'] = (int)$row['total_items'];
            $result['pending_release'] = $result['total_orders'] - $result['released_count'];
            if ($has_payment_fields) {
                $result['claimed_count'] = (int)$row['claimed_count'];
                $result['paid_count'] = (int)$row['paid_count'];
                $result['debt_count'] = (int)$row['debt_count'];
            }
        }
    }

    return $result;
}
