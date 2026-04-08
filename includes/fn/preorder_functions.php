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
 * Get ordering state for a cycle using database NOW() against cutoff_date.
 *
 * @param mysqli $conn
 * @param int    $cycle_id
 * @return array|null
 */
function get_cycle_ordering_state($conn, $cycle_id) {
    $stmt = db_prepare_execute(
        $conn,
        "SELECT c.*, 
                CASE WHEN c.status = 'open' AND NOW() <= c.cutoff_date THEN 1 ELSE 0 END AS can_order_now,
                CASE WHEN NOW() > c.cutoff_date THEN 1 ELSE 0 END AS cutoff_passed
         FROM po_cycles c
         WHERE c.id = ?",
        'i',
        array((int)$cycle_id)
    );
    if ($stmt === false) {
        return null;
    }

    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? $row : null;
}

/**
 * Shared employee ordering gate.
 * Checks employee account linkage, cycle status/cutoff, balance, and debt blockers.
 *
 * @param mysqli $conn
 * @param int    $employee_id
 * @param int    $cycle_id
 * @return array
 */
function can_employee_order($conn, $employee_id, $cycle_id) {
    $employee_id = (int)$employee_id;
    $cycle_id = (int)$cycle_id;

    $state = array(
        'can_order' => true,
        'blocked_by' => '',
        'reason' => '',
        'balance_amount' => 0,
        'unpaid_total' => 0,
        'cycle' => null,
        'cutoff_passed' => false
    );

    if ($employee_id <= 0) {
        $state['can_order'] = false;
        $state['blocked_by'] = 'employee';
        $state['reason'] = 'No employee account is linked to this user.';
        return $state;
    }

    if ($cycle_id > 0) {
        $cycle_state = get_cycle_ordering_state($conn, $cycle_id);
        if (!$cycle_state) {
            $state['can_order'] = false;
            $state['blocked_by'] = 'cycle';
            $state['reason'] = 'The selected cycle was not found.';
            return $state;
        }

        $state['cycle'] = $cycle_state;
        $state['cutoff_passed'] = !empty($cycle_state['cutoff_passed']);

        if ($cycle_state['status'] !== 'open') {
            $state['can_order'] = false;
            $state['blocked_by'] = 'cycle';
            $state['reason'] = 'This cycle is not open for ordering.';
            return $state;
        }

        if ((int)$cycle_state['can_order_now'] !== 1) {
            $state['can_order'] = false;
            $state['blocked_by'] = 'cutoff';
            $state['reason'] = 'The ordering cutoff has already passed for cycle ' . $cycle_state['cycle_code'] . '.';
            return $state;
        }
    }

    $balance_row = get_employee_balance($conn, $employee_id);
    if ($balance_row) {
        $state['balance_amount'] = (float)$balance_row['balance'];
        if (((int)$balance_row['has_unpaid'] === 1) || ((float)$balance_row['balance'] > 0.005)) {
            $state['can_order'] = false;
            $state['blocked_by'] = 'balance';
            $state['reason'] = 'You have an unpaid balance of ' . format_peso($balance_row['balance']) . '. Please settle payment before placing a new order.';
            return $state;
        }
    }

    $debt_state = check_employee_can_order_by_debt($conn, $employee_id);
    $state['unpaid_total'] = isset($debt_state['unpaid_total']) ? (float)$debt_state['unpaid_total'] : 0;
    if (!$debt_state['can_order']) {
        $state['can_order'] = false;
        $state['blocked_by'] = 'debt';
        $state['reason'] = $debt_state['reason'];
        return $state;
    }

    return $state;
}

/**
 * Backward-compatible camelCase wrapper.
 *
 * @param mysqli $conn
 * @param int    $employee_id
 * @param int    $cycle_id
 * @return array
 */
function canEmployeeOrder($conn, $employee_id, $cycle_id) {
    return can_employee_order($conn, $employee_id, $cycle_id);
}

/**
 * Validate preorder item payload before any transaction starts.
 *
 * @param array $items
 * @return array
 */
function validate_preorder_items_payload($items) {
    if (empty($items) || !is_array($items)) {
        return array('success' => false, 'message' => 'No items in order.');
    }

    $seen_item_ids = array();
    foreach ($items as $item) {
        $item_id = isset($item['item_id']) ? (int)$item['item_id'] : 0;
        $quantity = isset($item['quantity']) ? (float)$item['quantity'] : 0;

        if ($item_id <= 0) {
            return array('success' => false, 'message' => 'Invalid item detected in the order.');
        }
        if ($quantity <= 0) {
            return array('success' => false, 'message' => 'All item quantities must be greater than zero.');
        }
        if (isset($seen_item_ids[$item_id])) {
            return array('success' => false, 'message' => 'Duplicate items are not allowed in a single pre-order.');
        }

        $seen_item_ids[$item_id] = true;
    }

    return array('success' => true, 'message' => 'OK');
}

/**
 * Get paginated preorders for admin/accounting order list.
 *
 * @param mysqli $conn
 * @param array  $filters  Keys: cycle_id, status, search
 * @param int    $page
 * @param int    $per_page
 * @param string $sort
 * @param string $dir
 * @return array
 */
function get_cycle_preorders_paginated($conn, $filters, $page, $per_page, $sort, $dir) {
    $sort_map = array(
        'order_code' => 'po.order_code',
        'employee' => 'e.full_name',
        'cycle' => 'cy.cycle_code',
        'items' => 'po.item_count',
        'total' => 'po.total_amount',
        'status' => 'po.status',
        'date' => 'po.date_created'
    );

    $sort_col = isset($sort_map[$sort]) ? $sort_map[$sort] : 'po.date_created';
    $sort_dir = (strtolower($dir) === 'asc') ? 'ASC' : 'DESC';
    $offset = ((int)$page - 1) * (int)$per_page;
    if ($offset < 0) {
        $offset = 0;
    }

    $sql_from = " FROM po_preorders po
                  JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
                  JOIN po_cycles cy ON cy.id = po.cycle_id";

    $where = array();
    $types = '';
    $params = array();

    $cycle_id = isset($filters['cycle_id']) ? (int)$filters['cycle_id'] : 0;
    $status = isset($filters['status']) ? trim($filters['status']) : '';
    $search = isset($filters['search']) ? trim($filters['search']) : '';

    if ($cycle_id > 0) {
        $where[] = 'po.cycle_id = ?';
        $types .= 'i';
        $params[] = $cycle_id;
    }
    if ($status !== '') {
        $where[] = 'po.status = ?';
        $types .= 's';
        $params[] = $status;
    }
    if ($search !== '') {
        $where[] = '(po.order_code LIKE ? OR e.full_name LIKE ? OR e.employee_id LIKE ?)';
        $like = '%' . $search . '%';
        $types .= 'sss';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $where_sql = '';
    if (!empty($where)) {
        $where_sql = ' WHERE ' . implode(' AND ', $where);
    }

    $count_sql = 'SELECT COUNT(*) AS cnt' . $sql_from . $where_sql;
    $count_stmt = db_prepare_execute($conn, $count_sql, $types, $params);
    $total_rows = 0;
    if ($count_stmt !== false) {
        $count_row = db_fetch_one($count_stmt);
        mysqli_stmt_close($count_stmt);
        $total_rows = $count_row ? (int)$count_row['cnt'] : 0;
    }

    $select_sql = "SELECT po.*, e.full_name AS employee_name, e.employee_id AS emp_number,
                          cy.cycle_code" . $sql_from . $where_sql .
                 " ORDER BY " . $sort_col . " " . $sort_dir .
                 " LIMIT ?, ?";

    $row_types = $types . 'ii';
    $row_params = $params;
    $row_params[] = (int)$offset;
    $row_params[] = (int)$per_page;

    $stmt = db_prepare_execute($conn, $select_sql, $row_types, $row_params);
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
 * Get paginated orders for an employee.
 *
 * @param mysqli $conn
 * @param int    $employee_id
 * @param array  $filters Keys: status, search
 * @param int    $page
 * @param int    $per_page
 * @param string $sort
 * @param string $dir
 * @return array
 */
function get_employee_orders_paginated($conn, $employee_id, $filters, $page, $per_page, $sort, $dir) {
    $sort_map = array(
        'order_code' => 'po.order_code',
        'cycle' => 'cy.cycle_code',
        'items' => 'po.item_count',
        'total' => 'po.total_amount',
        'status' => 'po.status',
        'date' => 'po.date_created'
    );
    $sort_col = isset($sort_map[$sort]) ? $sort_map[$sort] : 'po.date_created';
    $sort_dir = (strtolower($dir) === 'asc') ? 'ASC' : 'DESC';
    $offset = ((int)$page - 1) * (int)$per_page;
    if ($offset < 0) {
        $offset = 0;
    }

    $status = isset($filters['status']) ? trim($filters['status']) : '';
    $search = isset($filters['search']) ? trim($filters['search']) : '';

    $where = array('po.employee_id = ?');
    $types = 'i';
    $params = array((int)$employee_id);

    if ($status !== '') {
        $where[] = 'po.status = ?';
        $types .= 's';
        $params[] = $status;
    }
    if ($search !== '') {
        $where[] = '(po.order_code LIKE ? OR cy.cycle_code LIKE ?)';
        $like = '%' . $search . '%';
        $types .= 'ss';
        $params[] = $like;
        $params[] = $like;
    }

    $where_sql = ' WHERE ' . implode(' AND ', $where);
    $from_sql = " FROM po_preorders po JOIN po_cycles cy ON cy.id = po.cycle_id";

    $count_stmt = db_prepare_execute($conn, 'SELECT COUNT(*) AS cnt' . $from_sql . $where_sql, $types, $params);
    $total_rows = 0;
    if ($count_stmt !== false) {
        $count_row = db_fetch_one($count_stmt);
        mysqli_stmt_close($count_stmt);
        $total_rows = $count_row ? (int)$count_row['cnt'] : 0;
    }

    $sql = "SELECT po.*, cy.cycle_code, cy.start_date, cy.end_date" . $from_sql . $where_sql .
           " ORDER BY " . $sort_col . " " . $sort_dir . " LIMIT ?, ?";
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

    $item_check = validate_preorder_items_payload($items);
    if (!$item_check['success']) {
        return $item_check;
    }

    $cycle_guard = validate_cycle_writable($conn, $cycle_id, 'Order submission');
    if (!$cycle_guard['success']) {
        return array('success' => false, 'message' => $cycle_guard['message']);
    }

    $ordering_gate = can_employee_order($conn, $employee_id, $cycle_id);
    if (!$ordering_gate['can_order']) {
        return array('success' => false, 'message' => $ordering_gate['reason']);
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
    $item_check = validate_preorder_items_payload($items);
    if (!$item_check['success']) {
        return $item_check;
    }

    $order = get_preorder_detail($conn, (int)$preorder_id);
    if (!$order) {
        return array('success' => false, 'message' => 'Order not found.');
    }

    $cycle_guard = validate_cycle_writable($conn, (int)$order['cycle_id'], 'Order update');
    if (!$cycle_guard['success']) {
        return array('success' => false, 'message' => $cycle_guard['message']);
    }

    $ordering_gate = can_employee_order($conn, (int)$order['employee_id'], (int)$order['cycle_id']);
    if (!$ordering_gate['can_order']) {
        return array('success' => false, 'message' => $ordering_gate['reason']);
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
    $order = get_preorder_detail($conn, (int)$preorder_id);
    if (!$order) {
        return false;
    }

    $cycle_guard = validate_cycle_writable($conn, (int)$order['cycle_id'], 'Status update');
    if (!$cycle_guard['success']) {
        return false;
    }

    if (!can_transition_preorder_status($order['status'], $new_status)) {
        return false;
    }

    $sql = "UPDATE po_preorders SET status = ?, date_updated = NOW() WHERE id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'si', array($new_status, (int)$preorder_id));
    if ($stmt === false) return false;
    mysqli_stmt_close($stmt);
    return true;
}
