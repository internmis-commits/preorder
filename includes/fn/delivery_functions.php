<?php
/**
 * Delivery Functions — Supplier delivery receipt and actual quantity adjustment
 * PHP 5.6.3 Compatible
 *
 * Functions: record_delivery_receipt, finalize_delivery, get_delivery_queue,
 *            recalculate_preorder_with_actuals, get_preorder_delivery_status
 *
 * SAFETY:
 * - Never modifies ordered_quantity
 * - Always stores original and actual separately
 * - Recalculation uses SRP (supplier_price + markup)
 * - Transaction-wrapped for consistency
 */

/**
 * Check if po_preorder_items has the actual_quantity column (migration 002).
 */
function delivery_has_actual_columns($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $sql = "SELECT COUNT(*) AS cnt FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'po_preorder_items' AND column_name = 'actual_quantity'";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) { $has = false; return false; }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    $has = ($row && (int)$row['cnt'] > 0);
    return $has;
}

/**
 * Check if po_deliveries compatibility table exists (migration 003).
 */
function delivery_compat_table_exists($conn) {
    static $has = null;
    if ($has !== null) return $has;
    $sql = "SELECT COUNT(*) AS cnt FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_name = 'po_deliveries'";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) { $has = false; return false; }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    $has = ($row && (int)$row['cnt'] > 0);
    return $has;
}

/**
 * Record a supplier delivery for a preorder.
 * Updates actual_quantity and actual_line_total for line items.
 * Does NOT finalize — allows review before commitment.
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @param array  $actuals      Map of item_id => {quantity: X, unit_price: Y}
 * @param string $delivery_notes  Overall delivery notes
 * @return array  {success: bool, message: string, preorder_id: int}
 */
function record_delivery_receipt($conn, $preorder_id, $actuals = array(), $delivery_notes = '') {
    if ($preorder_id <= 0) {
        return array('success' => false, 'message' => 'Invalid preorder ID.');
    }

    // Pre-flight: check if delivery columns exist (migration 002 required)
    if (!delivery_has_actual_columns($conn)) {
        return array('success' => false, 'message' => 'Delivery features require migration 002. Please run database migrations first.');
    }

    // Fetch preorder
    $po = get_preorder_detail($conn, $preorder_id);
    if (!$po) {
        return array('success' => false, 'message' => 'Preorder not found.');
    }

    $cycle_guard = validate_cycle_writable($conn, (int)$po['cycle_id'], 'Delivery recording');
    if (!$cycle_guard['success']) {
        return array('success' => false, 'message' => $cycle_guard['message']);
    }

    // Check status — allow 'submitted' or 'delivered'
    if (!in_array($po['status'], array('submitted', 'delivered'))) {
        return array('success' => false, 'message' => 'Preorder must be in submitted or delivered status.');
    }

    db_begin_transaction($conn);

    try {
        $total_actual_cost = 0;
        $delivery_notes = trim((string)$delivery_notes);
        
        // Update each line item with actual quantity
        $items = get_preorder_items($conn, $preorder_id);
        foreach ($items as $item) {
            $preorder_item_id = (int)$item['id'];
            $catalog_item_id = (int)$item['item_id'];
            $actual_qty = isset($actuals[$preorder_item_id]) ? (float)$actuals[$preorder_item_id]['quantity'] : (float)$item['quantity'];
            $override_unit_price = isset($actuals[$preorder_item_id]['unit_price'])
                ? (float)$actuals[$preorder_item_id]['unit_price']
                : 0;

            if ($actual_qty < 0) {
                throw new Exception('Actual quantity cannot be negative for item ' . $preorder_item_id);
            }
            
            // Fetch latest SRP for this item in this cycle
            $srp_row = q_one($conn, 
                "SELECT srp, supplier_price FROM po_prices 
                 WHERE item_id = ? AND cycle_id = ? ORDER BY id DESC LIMIT 1",
                'ii', array($catalog_item_id, (int)$po['cycle_id'])
            );
            $unit_price = ($override_unit_price > 0) ? $override_unit_price : ($srp_row ? (float)$srp_row['srp'] : (float)$item['unit_price']);
            if ($unit_price <= 0 && $srp_row && isset($srp_row['supplier_price'])) {
                $unit_price = (float)$srp_row['supplier_price'];
            }
            if ($unit_price <= 0) {
                throw new Exception('Cannot record delivery because item ' . $catalog_item_id . ' has no valid SRP/price.');
            }
            $actual_line_total = $actual_qty * $unit_price;
            $total_actual_cost += $actual_line_total;

            $ordered_line_total = (float)$item['quantity'] * $unit_price;

            // Update preorder_item with actual values
            $sql = "UPDATE po_preorder_items 
                    SET actual_quantity = ?, unit_price = ?, line_total = ?, actual_line_total = ?, date_updated = NOW()
                    WHERE id = ?";
            $stmt = db_prepare_execute($conn, $sql, 'ddddi', 
                array($actual_qty, $unit_price, $ordered_line_total, $actual_line_total, $preorder_item_id)
            );
            if ($stmt === false) {
                throw new Exception('Failed to record actual quantity for item ' . $preorder_item_id);
            }
            mysqli_stmt_close($stmt);

            // Keep compatibility delivery table in sync (additive, non-destructive)
            if (delivery_compat_table_exists($conn)) {
                $sql_delivery = "INSERT INTO po_deliveries
                                (preorder_id, order_item_id, ordered_quantity, actual_quantity,
                                 delivery_status, delivery_date, date_created, date_updated)
                             VALUES (?, ?, ?, ?, 'recorded', NOW(), NOW(), NOW())
                             ON DUPLICATE KEY UPDATE
                                ordered_quantity = VALUES(ordered_quantity),
                                actual_quantity = VALUES(actual_quantity),
                                delivery_status = 'recorded',
                                delivery_date = NOW(),
                                date_updated = NOW()";
            $stmt_delivery = db_prepare_execute($conn, $sql_delivery, 'iidd',
                array($preorder_id, $preorder_item_id, (float)$item['quantity'], $actual_qty)
            );
            if ($stmt_delivery !== false) {
                mysqli_stmt_close($stmt_delivery);
            }
            } // end delivery_compat_table_exists
        }

        // Update preorder with delivery status (but don't mark final yet)
        $sql_upd = "UPDATE po_preorders 
                    SET total_amount = ?, status = 'delivered', notes = ?, date_updated = NOW()
                    WHERE id = ?";
        $stmt_upd = db_prepare_execute($conn, $sql_upd, 'dsi', 
            array($total_actual_cost, $delivery_notes, $preorder_id)
        );
        if ($stmt_upd === false) {
            throw new Exception('Failed to update preorder total.');
        }
        mysqli_stmt_close($stmt_upd);

        db_commit($conn);
        
        return array(
            'success' => true,
            'message' => 'Delivery receipt recorded. New total: ' . number_format($total_actual_cost, 2),
            'preorder_id' => $preorder_id,
            'new_total' => $total_actual_cost
        );
    } catch (Exception $e) {
        db_rollback($conn);
        return array('success' => false, 'message' => 'Error: ' . $e->getMessage());
    }
}

/**
 * Finalize a delivery — marks it as complete and triggers debt creation.
 * Should be called after review of actual quantities.
 *
 * @param mysqli $conn          Database connection
 * @param int    $preorder_id   po_preorders.id
 * @param int    $finalized_by  po_users.id
 * @return array  {success: bool, message: string, debt_created: bool}
 */
function finalize_delivery($conn, $preorder_id, $finalized_by = 0) {
    if ($preorder_id <= 0) {
        return array('success' => false, 'message' => 'Invalid preorder ID.');
    }

    // Pre-flight: check delivery columns exist (migration 002)
    if (!delivery_has_actual_columns($conn)) {
        return array('success' => false, 'message' => 'Delivery features require migration 002. Please run database migrations first.');
    }

    $po = get_preorder_detail($conn, $preorder_id);
    if (!$po) {
        return array('success' => false, 'message' => 'Preorder not found.');
    }

    $cycle_guard = validate_cycle_writable($conn, (int)$po['cycle_id'], 'Delivery finalization');
    if (!$cycle_guard['success']) {
        return array('success' => false, 'message' => $cycle_guard['message']);
    }

    if ($po['status'] !== 'delivered') {
        return array('success' => false, 'message' => 'Preorder must be in delivered status.');
    }

    db_begin_transaction($conn);

    try {
        // Mark all line items as final
        $sql = "UPDATE po_preorder_items 
                SET is_delivery_final = 1, date_updated = NOW()
                WHERE preorder_id = ?";
        $stmt = db_prepare_execute($conn, $sql, 'i', array($preorder_id));
        if ($stmt === false) {
            throw new Exception('Failed to mark items as final.');
        }
        mysqli_stmt_close($stmt);

        // Mark compatibility delivery rows as finalized (only if table exists)
        if (delivery_compat_table_exists($conn)) {
            $sql_delivery = "UPDATE po_deliveries
                             SET delivery_status = 'finalized', date_updated = NOW()
                             WHERE preorder_id = ?";
            $stmt_delivery = db_prepare_execute($conn, $sql_delivery, 'i', array($preorder_id));
            if ($stmt_delivery !== false) {
                mysqli_stmt_close($stmt_delivery);
            }
        }

        // Create debt record (or update if exists)
        $final_total = (float)$po['total_amount'];
        $debt_created = create_debt_record($conn, $preorder_id, $po['employee_id'], 
                                           $final_total, $po['cycle_id'], $finalized_by);

        // Update preorder status to mark that debt is created
        $sql_status = "UPDATE po_preorders SET status = 'delivered', date_updated = NOW() WHERE id = ?";
        $stmt_status = db_prepare_execute($conn, $sql_status, 'i', array($preorder_id));
        if ($stmt_status === false) {
            throw new Exception('Failed to update preorder status.');
        }
        mysqli_stmt_close($stmt_status);

        // Recalculate employee balance
        recalculate_employee_balance($conn, $po['employee_id']);

        db_commit($conn);
        
        return array(
            'success' => true,
            'message' => 'Delivery finalized. Debt record created.',
            'preorder_id' => $preorder_id,
            'debt_created' => $debt_created
        );
    } catch (Exception $e) {
        db_rollback($conn);
        return array('success' => false, 'message' => 'Error: ' . $e->getMessage());
    }
}

/**
 * Get delivery queue — preorders that have been received but not yet finalized.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array  Array of preorders with computed actual totals
 */
function get_delivery_queue($conn, $cycle_id) {
    $sql = "SELECT po.id AS preorder_id, po.order_code, po.status, po.total_amount,
                   po.employee_id, e.full_name, e.employee_id AS emp_number,
                   po.date_created, po.date_updated,
                   COUNT(poi.id) AS item_count
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
            LEFT JOIN po_preorder_items poi ON poi.preorder_id = po.id
            WHERE po.cycle_id = ? AND po.status IN ('submitted', 'delivered')
            GROUP BY po.id
            ORDER BY po.status DESC, po.date_updated ASC";

    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);

    // Compute actual totals for each order
    foreach ($rows as &$row) {
        $actual_total = compute_preorder_actual_total($conn, (int)$row['preorder_id']);
        $row['actual_total'] = $actual_total;
        $row['final_items'] = count_final_items($conn, (int)$row['preorder_id']);
    }
    unset($row);

    return $rows;
}

/**
 * Count delivery queue rows for pagination.
 *
 * @param mysqli $conn
 * @param int    $cycle_id
 * @param string $status_filter
 * @return int
 */
function get_delivery_queue_count($conn, $cycle_id, $status_filter = '') {
    $sql = "SELECT COUNT(DISTINCT po.id) AS cnt
            FROM po_preorders po
            WHERE po.cycle_id = ? AND po.status IN ('submitted', 'delivered')";

    $types = 'i';
    $params = array((int)$cycle_id);

    if ($status_filter === 'submitted' || $status_filter === 'delivered') {
        $sql .= " AND po.status = ?";
        $types .= 's';
        $params[] = $status_filter;
    }

    $stmt = db_prepare_execute($conn, $sql, $types, $params);
    if ($stmt === false) {
        return 0;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['cnt'] : 0;
}

/**
 * Get paginated delivery queue rows with sortable columns.
 *
 * @param mysqli $conn
 * @param int    $cycle_id
 * @param string $status_filter
 * @param string $sort
 * @param string $dir
 * @param int    $offset
 * @param int    $limit
 * @return array
 */
function get_delivery_queue_paginated($conn, $cycle_id, $status_filter, $sort, $dir, $offset, $limit) {
    $sort_map = array(
        'date_updated' => 'po.date_updated',
        'employee' => 'e.full_name',
        'items' => 'item_count',
        'status' => 'po.status',
        'order_code' => 'po.order_code'
    );

    $sort_key = isset($sort_map[$sort]) ? $sort_map[$sort] : 'po.date_updated';
    $sort_dir = (strtolower($dir) === 'asc') ? 'ASC' : 'DESC';

    $sql = "SELECT po.id AS preorder_id, po.order_code, po.status,
                   po.total_amount AS original_total, po.total_amount,
                   po.employee_id, e.full_name, e.employee_id AS emp_number,
                   po.date_created, po.date_updated,
                   COUNT(poi.id) AS item_count,
                   COALESCE(SUM(COALESCE(poi.actual_line_total, 0)), 0) AS actual_total,
                   SUM(CASE WHEN poi.is_delivery_final = 1 THEN 1 ELSE 0 END) AS final_items
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
            LEFT JOIN po_preorder_items poi ON poi.preorder_id = po.id
            WHERE po.cycle_id = ? AND po.status IN ('submitted', 'delivered')";

    $types = 'i';
    $params = array((int)$cycle_id);

    if ($status_filter === 'submitted' || $status_filter === 'delivered') {
        $sql .= " AND po.status = ?";
        $types .= 's';
        $params[] = $status_filter;
    }

    $sql .= " GROUP BY po.id, po.order_code, po.status, po.total_amount,
                     po.employee_id, e.full_name, e.employee_id, po.date_created, po.date_updated";

    $sql .= " ORDER BY " . $sort_key . " " . $sort_dir;
    $sql .= " LIMIT ?, ?";
    $types .= 'ii';
    $params[] = (int)$offset;
    $params[] = (int)$limit;

    $stmt = db_prepare_execute($conn, $sql, $types, $params);
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get delivery status for a single preorder.
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @return array
 */
function get_preorder_delivery_status($conn, $preorder_id) {
    $po = get_preorder_detail($conn, $preorder_id);
    if (!$po) {
        return array();
    }

    $items = get_preorder_items($conn, $preorder_id);
    $actual_total = compute_preorder_actual_total($conn, $preorder_id);
    $final_count = count_final_items($conn, $preorder_id);

    return array(
        'preorder_id' => (int)$preorder_id,
        'order_code' => $po['order_code'],
        'status' => $po['status'],
        'employee_id' => (int)$po['employee_id'],
        'cycle_id' => (int)$po['cycle_id'],
        'original_total' => (float)$po['total_amount'],
        'actual_total' => $actual_total,
        'item_count' => count($items),
        'items_finalized' => $final_count,
        'all_items_final' => ($final_count === count($items)),
        'date_updated' => $po['date_updated']
    );
}

/**
 * Compute actual total for a preorder based on actual_quantity and SRP.
 * Helper function — returns 0 if no actual quantities recorded.
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @return float  Computed total
 */
function compute_preorder_actual_total($conn, $preorder_id) {
    $sql = "SELECT COALESCE(SUM(actual_line_total), 0) AS total
            FROM po_preorder_items WHERE preorder_id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$preorder_id));
    if ($stmt === false) {
        return 0;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (float)$row['total'] : 0;
}

/**
 * Count items marked as final in a preorder.
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @return int  Count of items with is_delivery_final = 1
 */
function count_final_items($conn, $preorder_id) {
    $sql = "SELECT COUNT(*) AS cnt FROM po_preorder_items 
            WHERE preorder_id = ? AND is_delivery_final = 1";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$preorder_id));
    if ($stmt === false) {
        return 0;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['cnt'] : 0;
}

/**
 * Helper: Prepare statement with error handling
 * (Wrapper around db_prepare_execute for this module)
 */
function q_one($conn, $sql, $types = '', $params = array()) {
    $stmt = db_prepare_execute($conn, $sql, $types, $params);
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}
