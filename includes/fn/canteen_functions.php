<?php
/**
 * Canteen / Fulfillment Functions — Order release and fulfillment tracking
 * PHP 5.6.3 Compatible
 *
 * Functions: get_fulfillment_queue, get_fulfillment_progress,
 *            release_order, get_canteen_stats
 */

/**
 * Get fulfillment queue for a cycle (orders with their items).
 *
 * @param mysqli $conn         Database connection
 * @param int    $cycle_id     Cycle ID
 * @param string $status_filter  'pending', 'released', or '' for all
 * @return array  Array of orders, each with 'items' sub-array
 */
function get_fulfillment_queue($conn, $cycle_id, $status_filter = '') {
    // Get all orders for cycle that are at 'delivered' or 'fulfilled' status
    $sql = "SELECT po.id AS preorder_id, po.order_code, po.status AS order_status,
                   po.item_count, po.employee_id,
                   e.full_name, e.employee_id AS emp_number,
                   pu.section_id,
                   sec.section_name,
                   f.id AS fulfillment_id, f.status AS fulfill_status,
                   f.released_by, f.release_date, f.notes AS fulfill_notes,
                   rel_user.full_name AS released_by_name
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
            LEFT JOIN po_users pu ON pu.employee_id = po.employee_id AND pu.user_type = 'Employee'
            LEFT JOIN po_sections sec ON sec.id = pu.section_id
            LEFT JOIN po_fulfillment f ON f.preorder_id = po.id
            LEFT JOIN po_users rel_user ON rel_user.id = f.released_by
            WHERE po.cycle_id = ?
              AND po.status IN ('delivered', 'fulfilled', 'submitted')";

    $types = 'i';
    $params = array((int)$cycle_id);

    if ($status_filter === 'pending') {
        $sql .= " AND (f.id IS NULL OR f.status = 'pending')";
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
            LEFT JOIN po_users pu ON pu.employee_id = po.employee_id AND pu.user_type = 'Employee'
            LEFT JOIN po_sections sec ON sec.id = pu.section_id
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
        $sql = "UPDATE po_fulfillment SET status = 'released', released_by = ?, release_date = NOW(), notes = ? WHERE id = ?";
        $stmt = db_prepare_execute($conn, $sql, 'isi', array($released_by, $notes, (int)$existing['id']));
    } else {
        $sql = "INSERT INTO po_fulfillment (preorder_id, status, released_by, release_date, notes, date_created)
                VALUES (?, 'released', ?, NOW(), ?, NOW())";
        $stmt = db_prepare_execute($conn, $sql, 'iis', array((int)$preorder_id, $released_by, $notes));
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
        'total_items' => 0
    );

    $sql = "SELECT COUNT(po.id) AS total_orders,
                   SUM(CASE WHEN f.status = 'released' THEN 1 ELSE 0 END) AS released_count,
                   SUM(po.item_count) AS total_items
            FROM po_preorders po
            LEFT JOIN po_fulfillment f ON f.preorder_id = po.id
            WHERE po.cycle_id = ?
              AND po.status IN ('delivered', 'fulfilled', 'submitted')";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt !== false) {
        $row = db_fetch_one($stmt);
        mysqli_stmt_close($stmt);
        if ($row) {
            $result['total_orders'] = (int)$row['total_orders'];
            $result['released_count'] = (int)$row['released_count'];
            $result['total_items'] = (int)$row['total_items'];
            $result['pending_release'] = $result['total_orders'] - $result['released_count'];
        }
    }

    return $result;
}
