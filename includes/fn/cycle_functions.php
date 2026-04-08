<?php
/**
 * Cycle Functions — Weekly ordering cycle management
 * PHP 5.6.3 Compatible
 *
 * Functions: get_active_cycle, get_cycle_by_id, get_all_cycles,
 *            create_cycle, update_cycle_status, get_latest_cycle
 */

/**
 * Get the current active (open) cycle.
 *
 * @param mysqli $conn  Database connection
 * @return array|null   Cycle row or null if none open
 */
function get_active_cycle($conn) {
    $sql = "SELECT * FROM po_cycles WHERE status = 'open' ORDER BY start_date DESC LIMIT 1";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get a cycle by ID.
 *
 * @param mysqli $conn  Database connection
 * @param int    $id    Cycle ID
 * @return array|null
 */
function get_cycle_by_id($conn, $id) {
    $sql = "SELECT * FROM po_cycles WHERE id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array($id));
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get all cycles ordered by start_date descending.
 *
 * @param mysqli $conn    Database connection
 * @param int    $limit   Max rows (0=all)
 * @return array
 */
function get_all_cycles($conn, $limit = 0) {
    $sql = "SELECT c.*,
                   (SELECT COUNT(*) FROM po_preorders WHERE cycle_id = c.id) AS order_count
            FROM po_cycles c ORDER BY c.start_date DESC";
    if ($limit > 0) {
        $sql .= " LIMIT " . (int)$limit;
    }
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Create a new ordering cycle.
 *
 * @param mysqli $conn  Database connection
 * @param array  $data  Cycle data (start_date, end_date, cutoff_date, pricing_deadline, delivery_date, notes, created_by)
 * @return array  Result with 'success', 'message', and optionally 'id', 'cycle_code'
 */
function create_cycle($conn, $data) {
    // generate_cycle_code now receives $conn to auto-resolve week collisions
    $code = generate_cycle_code($data['start_date'], $conn);

    // Check for duplicate cycle_code (safeguard for edge cases)
    $check = db_prepare_execute($conn, "SELECT id FROM po_cycles WHERE cycle_code = ?", 's', array($code));
    if ($check !== false) {
        $existing = db_fetch_one($check);
        mysqli_stmt_close($check);
        if ($existing !== null) {
            return array('success' => false, 'message' => 'Cycle ' . $code . ' already exists.');
        }
    }

    // Check no other cycle is currently open
    $open_check = db_prepare_execute($conn, "SELECT id, cycle_code FROM po_cycles WHERE status = 'open' LIMIT 1", '', array());
    if ($open_check !== false) {
        $open_cycle = db_fetch_one($open_check);
        mysqli_stmt_close($open_check);
        if ($open_cycle !== null) {
            return array('success' => false, 'message' => 'Cycle ' . $open_cycle['cycle_code'] . ' is still open. Close it first.');
        }
    }

    $notes = isset($data['notes']) ? $data['notes'] : '';

    if (!empty($data['delivery_date'])) {
        $sql = "INSERT INTO po_cycles (cycle_code, start_date, end_date, cutoff_date, pricing_deadline, delivery_date, status, notes, created_by, date_created)
                VALUES (?, ?, ?, ?, ?, ?, 'open', ?, ?, NOW())";
        $stmt = db_prepare_execute($conn, $sql, 'sssssssi', array(
            $code, $data['start_date'], $data['end_date'],
            $data['cutoff_date'], $data['pricing_deadline'],
            $data['delivery_date'], $notes, (int)$data['created_by']
        ));
    } else {
        $sql = "INSERT INTO po_cycles (cycle_code, start_date, end_date, cutoff_date, pricing_deadline, status, notes, created_by, date_created)
                VALUES (?, ?, ?, ?, ?, 'open', ?, ?, NOW())";
        $stmt = db_prepare_execute($conn, $sql, 'ssssssi', array(
            $code, $data['start_date'], $data['end_date'],
            $data['cutoff_date'], $data['pricing_deadline'],
            $notes, (int)$data['created_by']
        ));
    }

    if ($stmt === false) {
        return array('success' => false, 'message' => 'Database error creating cycle.');
    }

    $id = db_insert_id($conn);
    mysqli_stmt_close($stmt);
    return array('success' => true, 'id' => $id, 'cycle_code' => $code);
}

/**
 * Update an existing cycle's editable fields.
 *
 * @param mysqli $conn  Database connection
 * @param int    $id    Cycle ID
 * @param array  $data  cycle_code, start_date, end_date, cutoff_date, pricing_deadline, delivery_date, notes
 * @return array
 */
function update_cycle($conn, $id, $data) {
    $id = (int)$id;
    if ($id <= 0) {
        return array('success' => false, 'message' => 'Invalid cycle selected.');
    }

    $cycle = get_cycle_by_id($conn, $id);
    if (!$cycle) {
        return array('success' => false, 'message' => 'Cycle not found.');
    }

    $code = isset($data['cycle_code']) ? trim((string)$data['cycle_code']) : '';
    if ($code === '') {
        return array('success' => false, 'message' => 'Cycle code is required.');
    }

    $dup_stmt = db_prepare_execute(
        $conn,
        "SELECT id FROM po_cycles WHERE cycle_code = ? AND id <> ? LIMIT 1",
        'si',
        array($code, $id)
    );
    if ($dup_stmt !== false) {
        $dup = db_fetch_one($dup_stmt);
        mysqli_stmt_close($dup_stmt);
        if ($dup) {
            return array('success' => false, 'message' => 'Cycle code is already in use.');
        }
    }

    $delivery_date = isset($data['delivery_date']) ? trim((string)$data['delivery_date']) : '';
    if ($delivery_date === '') {
        $delivery_date = null;
    }

    $notes = isset($data['notes']) ? trim((string)$data['notes']) : '';

    $stmt = db_prepare_execute(
        $conn,
        "UPDATE po_cycles
         SET cycle_code = ?,
             start_date = ?,
             end_date = ?,
             cutoff_date = ?,
             pricing_deadline = ?,
             delivery_date = ?,
             notes = ?,
             date_updated = NOW()
         WHERE id = ?",
        'sssssssi',
        array(
            $code,
            $data['start_date'],
            $data['end_date'],
            $data['cutoff_date'],
            $data['pricing_deadline'],
            $delivery_date,
            $notes,
            $id
        )
    );

    if ($stmt === false) {
        return array('success' => false, 'message' => 'Failed to update cycle.');
    }

    mysqli_stmt_close($stmt);
    return array('success' => true, 'message' => 'Cycle updated successfully.');
}

/**
 * Update a cycle's status.
 *
 * @param mysqli $conn        Database connection
 * @param int    $id          Cycle ID
 * @param string $new_status  New status value
 * @return bool
 */
function update_cycle_status($conn, $id, $new_status) {
    $current = get_cycle_by_id($conn, (int)$id);
    if (!$current) {
        return false;
    }

    if (!can_transition_cycle_status($current['status'], $new_status)) {
        return false;
    }

    $sql = "UPDATE po_cycles SET status = ?, date_updated = NOW() WHERE id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'si', array($new_status, (int)$id));
    if ($stmt === false) {
        return false;
    }
    mysqli_stmt_close($stmt);
    return true;
}

/**
 * Get the most recent cycle (any status) for accounting use.
 * Falls back to latest cycle if none is open.
 *
 * @param mysqli $conn  Database connection
 * @return array|null
 */
function get_latest_cycle($conn) {
    $sql = "SELECT * FROM po_cycles ORDER BY FIELD(status,'open','closed','supplier_ordered','received','priced','actuals_encoded','pricing','submitted','delivered','completed'), start_date DESC LIMIT 1";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) return null;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Count preorders in a cycle that are not yet closed.
 * Used to prevent completing a cycle while operational work is still pending.
 *
 * @param mysqli $conn
 * @param int    $cycle_id
 * @return int
 */
function count_cycle_non_closed_preorders($conn, $cycle_id) {
    $stmt = db_prepare_execute(
        $conn,
        "SELECT COUNT(*) AS cnt FROM po_preorders WHERE cycle_id = ? AND status <> 'closed'",
        'i',
        array((int)$cycle_id)
    );
    if ($stmt === false) {
        return 0;
    }

    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['cnt'] : 0;
}
