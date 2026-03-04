<?php
/**
 * Pre-order Functions — Order CRUD and status management
 * PHP 5.6.3 Compatible
 *
 * Functions: get_employee_preorder, get_preorder_detail, get_preorder_items,
 *            get_cycle_preorders, get_employee_orders, create_preorder,
 *            update_preorder_items, update_preorder_status
 */

/**
 * Get employee's pre-order for a specific cycle.
 *
 * @param mysqli $conn         Database connection
 * @param int    $employee_id  employees.id
 * @param int    $cycle_id     po_cycles.id
 * @return array|null
 */
function get_employee_preorder($conn, $employee_id, $cycle_id) {
    $sql = "SELECT * FROM po_preorders WHERE employee_id = ? AND cycle_id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'ii', array($employee_id, $cycle_id));
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get pre-order by ID with employee name and cycle code.
 *
 * @param mysqli $conn  Database connection
 * @param int    $id    po_preorders.id
 * @return array|null
 */
function get_preorder_detail($conn, $id) {
    $sql = "SELECT po.*, e.full_name AS employee_name, e.employee_id AS emp_number,
                   cy.cycle_code, cy.start_date, cy.end_date
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
            JOIN po_cycles cy ON cy.id = po.cycle_id
            WHERE po.id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array($id));
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get line items for a pre-order with item details and pricing.
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @return array
 */
function get_preorder_items($conn, $preorder_id) {
    $sql = "SELECT pi.*, i.item_name, i.item_code, c.category_name,
                   u.unit_name, u.unit_abbr
            FROM po_preorder_items pi
            JOIN po_items i ON i.id = pi.item_id
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            WHERE pi.preorder_id = ?
            ORDER BY c.sort_order, i.item_name";
    $stmt = db_prepare_execute($conn, $sql, 'i', array($preorder_id));
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get all pre-orders for a cycle with employee info.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID (0 for all)
 * @param string $status    Filter by status ('' for all)
 * @return array
 */
function get_cycle_preorders($conn, $cycle_id = 0, $status = '') {
    $sql = "SELECT po.*, e.full_name AS employee_name, e.employee_id AS emp_number,
                   cy.cycle_code
            FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
            JOIN po_cycles cy ON cy.id = po.cycle_id";

    $conditions = array();
    $types = '';
    $params = array();

    if ($cycle_id > 0) {
        $conditions[] = "po.cycle_id = ?";
        $types .= 'i';
        $params[] = $cycle_id;
    }
    if ($status !== '') {
        $conditions[] = "po.status = ?";
        $types .= 's';
        $params[] = $status;
    }

    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(' AND ', $conditions);
    }
    $sql .= " ORDER BY e.full_name";

    $stmt = db_prepare_execute($conn, $sql, $types, $params);
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get all pre-orders for a specific employee, with cycle info.
 *
 * @param mysqli $conn         Database connection
 * @param int    $employee_id  employees.id
 * @param int    $limit        Max rows (0=all)
 * @return array
 */
function get_employee_orders($conn, $employee_id, $limit = 0) {
    $sql = "SELECT po.*, cy.cycle_code, cy.start_date, cy.end_date
            FROM po_preorders po
            JOIN po_cycles cy ON cy.id = po.cycle_id
            WHERE po.employee_id = ?
            ORDER BY po.date_created DESC";
    if ($limit > 0) {
        $sql .= " LIMIT " . (int)$limit;
    }
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$employee_id));
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Create a new pre-order with line items (transaction).
 *
 * @param mysqli $conn  Database connection
 * @param array  $data  Keys: employee_id, user_id, cycle_id, notes, items (array of [item_id, quantity])
 * @return array  Result with 'success', 'message', optionally 'id', 'order_code'
 */
function create_preorder($conn, $data) {
    $employee_id = (int)$data['employee_id'];
    $user_id     = (int)$data['user_id'];
    $cycle_id    = (int)$data['cycle_id'];
    $notes       = isset($data['notes']) ? $data['notes'] : '';
    $items       = $data['items'];   // array of array('item_id'=>..., 'quantity'=>...)

    if (empty($items)) {
        return array('success' => false, 'message' => 'No items in order.');
    }

    // Check for existing order in this cycle
    $existing = get_employee_preorder($conn, $employee_id, $cycle_id);
    if ($existing) {
        return array('success' => false, 'message' => 'You already have an order for this cycle. Please edit it instead.');
    }

    $order_code = generate_order_code($conn);
    $item_count = count($items);

    db_begin_transaction($conn);

    // Insert header
    $sql = "INSERT INTO po_preorders (order_code, cycle_id, employee_id, user_id, status, total_amount, item_count, notes, date_created)
            VALUES (?, ?, ?, ?, 'pending_pricing', 0.00, ?, ?, NOW())";
    $stmt = db_prepare_execute($conn, $sql, 'siiiis', array(
        $order_code, $cycle_id, $employee_id, $user_id, $item_count, $notes
    ));
    if ($stmt === false) {
        db_rollback($conn);
        return array('success' => false, 'message' => 'Failed to create order header.');
    }
    $preorder_id = db_insert_id($conn);
    mysqli_stmt_close($stmt);

    // Insert line items
    foreach ($items as $item) {
        $sql2 = "INSERT INTO po_preorder_items (preorder_id, item_id, quantity, date_created)
                 VALUES (?, ?, ?, NOW())";
        $stmt2 = db_prepare_execute($conn, $sql2, 'iid', array(
            $preorder_id, (int)$item['item_id'], (float)$item['quantity']
        ));
        if ($stmt2 === false) {
            db_rollback($conn);
            return array('success' => false, 'message' => 'Failed to insert order item.');
        }
        mysqli_stmt_close($stmt2);
    }

    db_commit($conn);

    return array(
        'success'    => true,
        'id'         => $preorder_id,
        'order_code' => $order_code,
        'message'    => 'Pre-order ' . $order_code . ' created successfully.'
    );
}

/**
 * Update an existing pre-order's items (replace all items).
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @param array  $items        array of array('item_id'=>..., 'quantity'=>...)
 * @return array  Result with 'success', 'message'
 */
function update_preorder_items($conn, $preorder_id, $items) {
    if (empty($items)) {
        return array('success' => false, 'message' => 'No items in order.');
    }

    db_begin_transaction($conn);

    // Delete existing items
    $sql = "DELETE FROM po_preorder_items WHERE preorder_id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array($preorder_id));
    if ($stmt === false) {
        db_rollback($conn);
        return array('success' => false, 'message' => 'Failed to clear existing items.');
    }
    mysqli_stmt_close($stmt);

    // Insert new items
    $item_count = count($items);
    foreach ($items as $item) {
        $sql2 = "INSERT INTO po_preorder_items (preorder_id, item_id, quantity, date_created)
                 VALUES (?, ?, ?, NOW())";
        $stmt2 = db_prepare_execute($conn, $sql2, 'iid', array(
            $preorder_id, (int)$item['item_id'], (float)$item['quantity']
        ));
        if ($stmt2 === false) {
            db_rollback($conn);
            return array('success' => false, 'message' => 'Failed to insert order item.');
        }
        mysqli_stmt_close($stmt2);
    }

    // Update header item_count
    $sql3 = "UPDATE po_preorders SET item_count = ?, date_updated = NOW() WHERE id = ?";
    $stmt3 = db_prepare_execute($conn, $sql3, 'ii', array($item_count, $preorder_id));
    if ($stmt3 === false) {
        db_rollback($conn);
        return array('success' => false, 'message' => 'Failed to update order header.');
    }
    mysqli_stmt_close($stmt3);

    db_commit($conn);

    return array('success' => true, 'message' => $item_count . ' item(s) updated successfully.');
}

/**
 * Update a pre-order's status.
 *
 * @param mysqli $conn         Database connection
 * @param int    $preorder_id  po_preorders.id
 * @param string $new_status   New status value
 * @return bool
 */
function update_preorder_status($conn, $preorder_id, $new_status) {
    $sql = "UPDATE po_preorders SET status = ?, date_updated = NOW() WHERE id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'si', array($new_status, (int)$preorder_id));
    if ($stmt === false) return false;
    mysqli_stmt_close($stmt);
    return true;
}
