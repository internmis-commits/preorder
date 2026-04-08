<?php
/**
 * Accounting Functions — Summaries, billing, payments, supplier orders
 * PHP 5.6.3 Compatible
 *
 * Functions: get_summary_per_employee, get_summary_per_item,
 *            get_summary_per_category, get_supplier_grouped_items, get_billing_data,
 *            get_top_spenders, get_payment_list, get_payment_stats, record_payment,
 *            generate_supplier_order, get_supplier_orders_for_cycle,
 *            get_supplier_order_items, count_pending_supplier_orders,
 *            get_cycle_total_amount, count_priced_orders,
 *            submit_supplier_order, receive_supplier_order, get_employees_with_balance
 *
 * Note: get_latest_cycle() is in fn/cycle_functions.php
 */

/**
 * Get summary per employee for a cycle (accounting view).
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array
 */
function get_summary_per_employee($conn, $cycle_id) {
    $sql = "SELECT po.id AS preorder_id, po.order_code, po.status, po.total_amount, po.item_count,
                   e.full_name, e.employee_id AS emp_number,
                   b.balance AS outstanding_balance, b.has_unpaid
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
            LEFT JOIN po_balances b ON b.employee_id = po.employee_id
            WHERE po.cycle_id = ?
            ORDER BY e.full_name";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get summary per item for a cycle (with pricing and supplier info).
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array
 */
function get_summary_per_item($conn, $cycle_id) {
    $sql = "SELECT i.id, i.item_name, i.item_code,
                   c.category_name, u.unit_abbr,
                   s.supplier_name,
                   SUM(pi.quantity) AS total_qty,
                   COUNT(DISTINCT po.id) AS ordered_by_count,
                   COALESCE(p.price, 0) AS unit_price,
                   SUM(pi.quantity) * COALESCE(p.price, 0) AS est_total
            FROM po_preorder_items pi
            JOIN po_preorders po ON po.id = pi.preorder_id
            JOIN po_items i ON i.id = pi.item_id
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            LEFT JOIN " . POS_DB . ".supplier s ON s.id = i.supplier_id
                LEFT JOIN po_prices p ON p.item_id = i.id
                AND p.cycle_id = ?
                AND p.id = (SELECT MAX(px.id) FROM po_prices px
                        WHERE px.item_id = i.id AND px.cycle_id = ?)
            WHERE po.cycle_id = ?
            GROUP BY i.id, i.item_name, i.item_code, c.category_name,
                     u.unit_abbr, s.supplier_name, p.id, p.price
            ORDER BY c.sort_order, i.item_name";
            $stmt = db_prepare_execute($conn, $sql, 'iii', array((int)$cycle_id, (int)$cycle_id, (int)$cycle_id));
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get summary per category for a cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array
 */
function get_summary_per_category($conn, $cycle_id) {
    $sql = "SELECT c.id, c.category_name,
                   COUNT(DISTINCT i.id) AS item_count,
                   SUM(pi.quantity) AS total_qty,
                   SUM(pi.quantity * COALESCE(p.price, 0)) AS total_amount
            FROM po_preorder_items pi
            JOIN po_preorders po ON po.id = pi.preorder_id
            JOIN po_items i ON i.id = pi.item_id
            LEFT JOIN po_categories c ON c.id = i.category_id
                LEFT JOIN po_prices p ON p.item_id = i.id
                AND p.cycle_id = ?
                AND p.id = (SELECT MAX(px.id) FROM po_prices px
                        WHERE px.item_id = i.id AND px.cycle_id = ?)
            WHERE po.cycle_id = ?
            GROUP BY c.id, c.category_name
            ORDER BY total_amount DESC";
            $stmt = db_prepare_execute($conn, $sql, 'iii', array((int)$cycle_id, (int)$cycle_id, (int)$cycle_id));
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get items grouped by supplier for supplier order generation.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array  Keyed by supplier_name, each contains array of items
 */
function get_supplier_grouped_items($conn, $cycle_id) {
    $items = get_summary_per_item($conn, $cycle_id);
    $grouped = array();
    foreach ($items as $item) {
        $supplier = !empty($item['supplier_name']) ? $item['supplier_name'] : 'No Supplier';
        if (!isset($grouped[$supplier])) {
            $grouped[$supplier] = array();
        }
        $grouped[$supplier][] = $item;
    }
    return $grouped;
}

/**
 * Get billing data for a cycle (employee totals with payment info).
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array
 */
function get_billing_data($conn, $cycle_id) {
    $sql = "SELECT po.id AS preorder_id, po.order_code, po.status, po.total_amount, po.item_count,
                   po.employee_id,
                   e.full_name, e.employee_id AS emp_number,
                   emp_user.section_id,
                   sec.section_name,
                   COALESCE(pay_sum.total_paid, 0) AS total_paid,
                   po.total_amount - COALESCE(pay_sum.total_paid, 0) AS balance_due
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
            " . canteen_employee_section_join_sql() . "
            LEFT JOIN (
                SELECT preorder_id, SUM(amount) AS total_paid
                FROM po_payments
                GROUP BY preorder_id
            ) pay_sum ON pay_sum.preorder_id = po.id
            WHERE po.cycle_id = ?
            ORDER BY e.full_name";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get top spenders for a cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @param int    $limit     Number of top spenders
 * @return array
 */
function get_top_spenders($conn, $cycle_id, $limit = 5) {
    $sql = "SELECT po.id, po.order_code, po.status, po.total_amount, po.item_count,
                   e.full_name, e.employee_id AS emp_number
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
            WHERE po.cycle_id = ? AND po.total_amount > 0
            ORDER BY po.total_amount DESC
            LIMIT ?";
    $stmt = db_prepare_execute($conn, $sql, 'ii', array((int)$cycle_id, (int)$limit));
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get payment records, optionally filtered by cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID (0 for all)
 * @param int    $limit     Max rows (0 for all)
 * @return array
 */
function get_payment_list($conn, $cycle_id = 0, $limit = 0) {
    $sql = "SELECT pay.*, e.full_name AS employee_name,
                   cy.cycle_code, u.full_name AS recorded_by_name
            FROM po_payments pay
            JOIN " . POS_DB . ".employees e ON e.id = pay.employee_id
            JOIN po_preorders po ON po.id = pay.preorder_id
            JOIN po_cycles cy ON cy.id = po.cycle_id
            LEFT JOIN po_users u ON u.id = pay.recorded_by";

    $types = '';
    $params = array();

    if ($cycle_id > 0) {
        $sql .= " WHERE po.cycle_id = ?";
        $types = 'i';
        $params[] = (int)$cycle_id;
    }

    $sql .= " ORDER BY pay.payment_date DESC, pay.date_created DESC";

    if ($limit > 0) {
        $sql .= " LIMIT " . (int)$limit;
    }

    $stmt = db_prepare_execute($conn, $sql, $types, $params);
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get paginated payment records with optional search and method filter.
 *
 * @param mysqli $conn
 * @param int    $cycle_id
 * @param array  $filters   Keys: search, method
 * @param int    $page
 * @param int    $per_page
 * @param string $sort
 * @param string $dir
 * @return array
 */
function get_payment_list_paginated($conn, $cycle_id, $filters, $page, $per_page, $sort, $dir) {
    $sort_map = array(
        'date' => 'pay.payment_date',
        'employee' => 'e.full_name',
        'amount' => 'pay.amount',
        'method' => 'pay.payment_method',
        'payment_code' => 'pay.payment_code'
    );

    $sort_col = isset($sort_map[$sort]) ? $sort_map[$sort] : 'pay.payment_date';
    $sort_dir = (strtolower($dir) === 'asc') ? 'ASC' : 'DESC';
    $offset = ((int)$page - 1) * (int)$per_page;
    if ($offset < 0) {
        $offset = 0;
    }

    $where = array();
    $types = '';
    $params = array();

    if ((int)$cycle_id > 0) {
        $where[] = 'po.cycle_id = ?';
        $types .= 'i';
        $params[] = (int)$cycle_id;
    }

    $search = isset($filters['search']) ? trim($filters['search']) : '';
    if ($search !== '') {
        $where[] = '(e.full_name LIKE ? OR pay.payment_code LIKE ? OR pay.reference_no LIKE ?)';
        $like = '%' . $search . '%';
        $types .= 'sss';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $method = isset($filters['method']) ? trim($filters['method']) : '';
    if ($method !== '') {
        $where[] = 'pay.payment_method = ?';
        $types .= 's';
        $params[] = $method;
    }

    $where_sql = '';
    if (!empty($where)) {
        $where_sql = ' WHERE ' . implode(' AND ', $where);
    }

    $count_sql = "SELECT COUNT(*) AS cnt
                  FROM po_payments pay
                  JOIN " . POS_DB . ".employees e ON e.id = pay.employee_id
                  JOIN po_preorders po ON po.id = pay.preorder_id" . $where_sql;
    $count_stmt = db_prepare_execute($conn, $count_sql, $types, $params);
    $total_rows = 0;
    if ($count_stmt !== false) {
        $count_row = db_fetch_one($count_stmt);
        mysqli_stmt_close($count_stmt);
        $total_rows = $count_row ? (int)$count_row['cnt'] : 0;
    }

    $sql = "SELECT pay.*, e.full_name AS employee_name,
                   cy.cycle_code, u.full_name AS recorded_by_name
            FROM po_payments pay
            JOIN " . POS_DB . ".employees e ON e.id = pay.employee_id
            JOIN po_preorders po ON po.id = pay.preorder_id
            JOIN po_cycles cy ON cy.id = po.cycle_id
            LEFT JOIN po_users u ON u.id = pay.recorded_by" . $where_sql .
            " ORDER BY " . $sort_col . " " . $sort_dir . ", pay.date_created DESC
              LIMIT ?, ?";

    $row_types = $types . 'ii';
    $row_params = $params;
    $row_params[] = (int)$offset;
    $row_params[] = (int)$per_page;

    $stmt = db_prepare_execute($conn, $sql, $row_types, $row_params);
    $rows = array();
    if ($stmt !== false) {
        $rows = db_fetch_all($stmt);
        mysqli_stmt_close($stmt);
    }

    $total_pages = ((int)$per_page > 0) ? (int)ceil($total_rows / (int)$per_page) : 1;
    if ($total_pages < 1) {
        $total_pages = 1;
    }

    return array(
        'rows' => $rows,
        'total_rows' => $total_rows,
        'total_pages' => $total_pages,
        'page' => (int)$page
    );
}

/**
 * Get payment stats for a cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array  Keys: total_collected, pending_collection, payment_count, total_billed, collection_rate
 */
function get_payment_stats($conn, $cycle_id) {
    $result = array(
        'total_collected' => 0,
        'pending_collection' => 0,
        'payment_count' => 0,
        'total_billed' => 0,
        'collection_rate' => 0
    );

    // Total billed for cycle
    $sql = "SELECT COALESCE(SUM(total_amount), 0) AS total_billed FROM po_preorders WHERE cycle_id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt !== false) {
        $row = db_fetch_one($stmt);
        mysqli_stmt_close($stmt);
        $result['total_billed'] = $row ? (float)$row['total_billed'] : 0;
    }

    // Total collected for cycle
    $sql2 = "SELECT COALESCE(SUM(pay.amount), 0) AS total_collected, COUNT(*) AS payment_count
             FROM po_payments pay
             JOIN po_preorders po ON po.id = pay.preorder_id
             WHERE po.cycle_id = ?";
    $stmt2 = db_prepare_execute($conn, $sql2, 'i', array((int)$cycle_id));
    if ($stmt2 !== false) {
        $row2 = db_fetch_one($stmt2);
        mysqli_stmt_close($stmt2);
        if ($row2) {
            $result['total_collected'] = (float)$row2['total_collected'];
            $result['payment_count'] = (int)$row2['payment_count'];
        }
    }

    $result['pending_collection'] = $result['total_billed'] - $result['total_collected'];
    if ($result['total_billed'] > 0) {
        $result['collection_rate'] = round(($result['total_collected'] / $result['total_billed']) * 100, 1);
    }

    return $result;
}

/**
 * Record a new payment.
 *
 * @param mysqli $conn  Database connection
 * @param array  $data  Keys: preorder_id, employee_id, amount, payment_method, payment_date, reference_no, notes, recorded_by
 * @return array  Result with success, message, optionally payment_code
 */
function record_payment($conn, $data) {
    $payment_guard = can_process_payment($conn, (int)$data['preorder_id'], (float)$data['amount']);
    if (!$payment_guard['success']) {
        return array('success' => false, 'message' => $payment_guard['message']);
    }

    $payment_code = generate_payment_code($conn);
    $reference_no = isset($data['reference_no']) ? $data['reference_no'] : '';
    $notes = isset($data['notes']) ? $data['notes'] : '';

    db_begin_transaction($conn);

    $sql = "INSERT INTO po_payments (payment_code, preorder_id, employee_id, amount, payment_method, payment_date, reference_no, notes, recorded_by, date_created)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
    $stmt = db_prepare_execute($conn, $sql, 'siidssssi', array(
        $payment_code,
        (int)$data['preorder_id'],
        (int)$data['employee_id'],
        (float)$data['amount'],
        $data['payment_method'],
        $data['payment_date'],
        $reference_no,
        $notes,
        (int)$data['recorded_by']
    ));

    if ($stmt === false) {
        db_rollback($conn);
        return array('success' => false, 'message' => 'Failed to record payment.');
    }
    mysqli_stmt_close($stmt);

    // Update debt ledger status if debt exists for this preorder
    $debt_result = update_debt_on_payment($conn, (int)$data['preorder_id'], (float)$data['amount']);
    if (!$debt_result['success']) {
        // Log issue but don't fail payment — debt may not exist yet (legacy orders)
        error_log("Warning: Debt update failed for preorder " . (int)$data['preorder_id'] . ": " . $debt_result['message']);
    }

    // Sync po_fulfillment.payment_status so canteen view stays consistent
    if (fulfillment_has_payment_fields($conn)) {
        $remaining_for_sync = get_preorder_outstanding_balance($conn, (int)$data['preorder_id']);
        $sync_status = ($remaining_for_sync <= 0.005) ? 'paid' : 'debt';
        $sync_stmt = db_prepare_execute(
            $conn,
            "UPDATE po_fulfillment
             SET payment_status = ?, payment_date = CASE WHEN ? = 'paid' THEN NOW() ELSE payment_date END
             WHERE preorder_id = ? AND status = 'released'",
            'ssi',
            array($sync_status, $sync_status, (int)$data['preorder_id'])
        );
        if ($sync_stmt !== false) {
            mysqli_stmt_close($sync_stmt);
        }
    }

    // Update balance (aggregate)
    $bal_ok = recalculate_employee_balance($conn, (int)$data['employee_id']);
    if (!$bal_ok) {
        db_rollback($conn);
        return array('success' => false, 'message' => 'Payment recorded but balance update failed. Please contact admin.');
    }

    // Auto-close preorder if fully paid
    $remaining = get_preorder_outstanding_balance($conn, (int)$data['preorder_id']);
    if ($remaining <= 0.005) {
        $preorder_detail = get_preorder_detail($conn, (int)$data['preorder_id']);
        if ($preorder_detail && $preorder_detail['status'] === STATUS_FULFILLED) {
            update_preorder_status($conn, (int)$data['preorder_id'], STATUS_CLOSED);
        }
    }

    db_commit($conn);

    return array('success' => true, 'payment_code' => $payment_code, 'message' => 'Payment ' . $payment_code . ' recorded successfully.');
}

/**
 * Generate a supplier order for a cycle.
 * Groups items by supplier, creates po_supplier_orders + po_supplier_order_items.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @param int    $user_id   User generating the order
 * @return array  Result with success, message
 */
function generate_supplier_order($conn, $cycle_id, $user_id) {
    $items = get_summary_per_item($conn, $cycle_id);
    if (empty($items)) {
        return array('success' => false, 'message' => 'No items found for this cycle.');
    }

    // Group by supplier_id (from po_items)
    $by_supplier = array();
    foreach ($items as $item) {
        // Get supplier_id from po_items
        $item_row = get_item_by_id($conn, $item['id']);
        $sup_id = ($item_row && !empty($item_row['supplier_id'])) ? (int)$item_row['supplier_id'] : 0;
        if (!isset($by_supplier[$sup_id])) {
            $by_supplier[$sup_id] = array();
        }
        $by_supplier[$sup_id][] = $item;
    }

    db_begin_transaction($conn);

    $created_count = 0;
    foreach ($by_supplier as $supplier_id => $sup_items) {
        if ($supplier_id <= 0) continue; // skip items without supplier

        $order_code = generate_supplier_order_code($conn);
        $total = 0;
        foreach ($sup_items as $si) {
            $total += (float)$si['est_total'];
        }

        $sql = "INSERT INTO po_supplier_orders (order_code, cycle_id, supplier_id, status, total_amount, generated_by, date_created, notes)
                VALUES (?, ?, ?, 'draft', ?, ?, NOW(), '')";
        $stmt = db_prepare_execute($conn, $sql, 'siidi', array(
            $order_code, $cycle_id, $supplier_id, $total, $user_id
        ));
        if ($stmt === false) {
            db_rollback($conn);
            return array('success' => false, 'message' => 'Failed to create supplier order.');
        }
        $so_id = db_insert_id($conn);
        mysqli_stmt_close($stmt);

        // Insert line items
        foreach ($sup_items as $si) {
            $sql2 = "INSERT INTO po_supplier_order_items (supplier_order_id, item_id, total_quantity, unit_price, line_total, ordered_by_count, date_created)
                     VALUES (?, ?, ?, ?, ?, ?, NOW())";
            $stmt2 = db_prepare_execute($conn, $sql2, 'iidddi', array(
                $so_id, (int)$si['id'], (float)$si['total_qty'],
                (float)$si['unit_price'], (float)$si['est_total'],
                (int)$si['ordered_by_count']
            ));
            if ($stmt2 === false) {
                db_rollback($conn);
                return array('success' => false, 'message' => 'Failed to insert supplier order items.');
            }
            mysqli_stmt_close($stmt2);
        }
        $created_count++;
    }

    db_commit($conn);
    return array('success' => true, 'message' => $created_count . ' supplier order(s) generated successfully.', 'count' => $created_count);
}

/**
 * Get supplier orders for a cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID (0 for all)
 * @return array
 */
function get_supplier_orders_for_cycle($conn, $cycle_id = 0) {
    $sql = "SELECT so.*, s.supplier_name, cy.cycle_code,
                   u.full_name AS generated_by_name
            FROM po_supplier_orders so
            JOIN " . POS_DB . ".supplier s ON s.id = so.supplier_id
            JOIN po_cycles cy ON cy.id = so.cycle_id
            LEFT JOIN po_users u ON u.id = so.generated_by";

    $types = '';
    $params = array();
    if ($cycle_id > 0) {
        $sql .= " WHERE so.cycle_id = ?";
        $types = 'i';
        $params[] = (int)$cycle_id;
    }
    $sql .= " ORDER BY s.supplier_name";

    $stmt = db_prepare_execute($conn, $sql, $types, $params);
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get items for a specific supplier order.
 *
 * @param mysqli $conn              Database connection
 * @param int    $supplier_order_id po_supplier_orders.id
 * @return array
 */
function get_supplier_order_items($conn, $supplier_order_id) {
    $sql = "SELECT soi.*, i.item_name, i.item_code, c.category_name, u.unit_abbr
            FROM po_supplier_order_items soi
            JOIN po_items i ON i.id = soi.item_id
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            WHERE soi.supplier_order_id = ?
            ORDER BY i.item_name";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$supplier_order_id));
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Count pending supplier orders (draft status) for a cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return int
 */
function count_pending_supplier_orders($conn, $cycle_id) {
    $sql = "SELECT COUNT(*) AS cnt FROM po_supplier_orders WHERE cycle_id = ? AND status = 'draft'";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt === false) return 0;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['cnt'] : 0;
}

/**
 * Get the total amount for all priced orders in a cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return float
 */
function get_cycle_total_amount($conn, $cycle_id) {
    $sql = "SELECT COALESCE(SUM(total_amount), 0) AS total FROM po_preorders WHERE cycle_id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt === false) return 0;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (float)$row['total'] : 0;
}

/**
 * Count priced orders for a cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return int
 */
function count_priced_orders($conn, $cycle_id) {
    $sql = "SELECT COUNT(*) AS cnt FROM po_preorders WHERE cycle_id = ? AND status != 'pending_pricing'";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt === false) return 0;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['cnt'] : 0;
}

/**
 * Submit a supplier order (change status from draft to submitted).
 *
 * @param mysqli $conn      Database connection
 * @param int    $order_id  po_supplier_orders.id
 * @return array  Result with success, message
 */
function submit_supplier_order($conn, $order_id) {
    $sql = "UPDATE po_supplier_orders SET status = 'submitted', date_submitted = NOW() WHERE id = ? AND status = 'draft'";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$order_id));
    if ($stmt === false) {
        return array('success' => false, 'message' => 'Database error submitting supplier order.');
    }
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);
    if ($affected > 0) {
        return array('success' => true, 'message' => 'Supplier order submitted.');
    }
    return array('success' => false, 'message' => 'Order was not in draft status or not found.');
}

/**
 * Mark a supplier order as received.
 *
 * @param mysqli $conn      Database connection
 * @param int    $order_id  po_supplier_orders.id
 * @return array  Result with success, message
 */
function receive_supplier_order($conn, $order_id) {
    // Verify current status is 'submitted' before marking received
    $chk_sql = "SELECT status FROM po_supplier_orders WHERE id = ?";
    $chk_stmt = db_prepare_execute($conn, $chk_sql, 'i', array((int)$order_id));
    if ($chk_stmt === false) {
        return array('success' => false, 'message' => 'Database error checking supplier order.');
    }
    $chk_row = db_fetch_one($chk_stmt);
    mysqli_stmt_close($chk_stmt);
    if (!$chk_row) {
        return array('success' => false, 'message' => 'Supplier order not found.');
    }
    if ($chk_row['status'] !== 'submitted') {
        return array('success' => false, 'message' => 'Only submitted orders can be marked as received (current: ' . $chk_row['status'] . ').');
    }

    $sql = "UPDATE po_supplier_orders SET status = 'received', date_received = NOW() WHERE id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$order_id));
    if ($stmt === false) {
        return array('success' => false, 'message' => 'Database error receiving supplier order.');
    }
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);
    if ($affected > 0) {
        return array('success' => true, 'message' => 'Supplier order marked as received.');
    }
    return array('success' => false, 'message' => 'Failed to update supplier order.');
}

/**
 * Get employees with unpaid balances for payment dropdown.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array  Employees with outstanding balance for this cycle
 */
function get_employees_with_balance($conn, $cycle_id) {
    // NOTE: No cycle-status filter — unpaid balances must be visible
    // and collectible regardless of whether the cycle is completed.
    $sql = "SELECT po.id AS preorder_id, po.order_code, po.total_amount,
                   po.employee_id,
                   e.full_name, e.employee_id AS emp_number,
                   COALESCE(pay_sum.total_paid, 0) AS total_paid,
                   po.total_amount - COALESCE(pay_sum.total_paid, 0) AS balance_due
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
            JOIN po_fulfillment f ON f.preorder_id = po.id AND f.status = 'released'
            LEFT JOIN (
                SELECT preorder_id, SUM(amount) AS total_paid
                FROM po_payments
                GROUP BY preorder_id
            ) pay_sum ON pay_sum.preorder_id = po.id
            WHERE po.cycle_id = ?
              AND (po.total_amount - COALESCE(pay_sum.total_paid, 0)) > 0.005
            ORDER BY e.full_name";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}
