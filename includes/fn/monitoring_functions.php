<?php
/**
 * Monitoring Functions - Admin monitoring views and drilldowns
 * PHP 5.6.3 Compatible
 */

/**
 * Build WHERE clause and params for monitoring filters.
 *
 * @param array $filters
 * @return array
 */
function monitoring_build_filters($filters) {
    $where = array();
    $types = '';
    $params = array();

    $cycle_id = isset($filters['cycle_id']) ? (int)$filters['cycle_id'] : 0;
    $claim = isset($filters['claim']) ? trim($filters['claim']) : '';
    $payment = isset($filters['payment']) ? trim($filters['payment']) : '';
    $search = isset($filters['search']) ? trim($filters['search']) : '';

    if ($cycle_id > 0) {
        $where[] = 'po.cycle_id = ?';
        $types .= 'i';
        $params[] = $cycle_id;
    }

    if ($claim === 'claimed') {
        $where[] = "f.status = 'released'";
    } elseif ($claim === 'unclaimed') {
        $where[] = "(f.id IS NULL OR f.status <> 'released')";
    }

    if ($payment === 'paid') {
        $where[] = "(f.status = 'released' AND COALESCE(f.payment_status, 'pending') = 'paid')";
    } elseif ($payment === 'unpaid') {
        $where[] = "(f.id IS NULL OR f.status <> 'released' OR COALESCE(f.payment_status, 'pending') <> 'paid')";
    }

    if ($search !== '') {
        $like = '%' . $search . '%';
        $where[] = '(e.full_name LIKE ? OR e.employee_id LIKE ?)';
        $types .= 'ss';
        $params[] = $like;
        $params[] = $like;
    }

    return array(
        'where_sql' => empty($where) ? '' : (' WHERE ' . implode(' AND ', $where)),
        'types' => $types,
        'params' => $params
    );
}

/**
 * Shared latest-fulfillment subquery.
 *
 * @return string
 */
function monitoring_latest_fulfillment_sql() {
    return "
        LEFT JOIN (
            SELECT f1.*
            FROM po_fulfillment f1
            JOIN (
                SELECT preorder_id, MAX(id) AS max_id
                FROM po_fulfillment
                GROUP BY preorder_id
            ) fm ON fm.max_id = f1.id
        ) f ON f.preorder_id = po.id
    ";
}

/**
 * List available cycles for monitoring filters.
 *
 * @param mysqli $conn
 * @return array
 */
function get_monitoring_cycles($conn) {
    $sql = "SELECT id, cycle_code, start_date, end_date, status
            FROM po_cycles
            ORDER BY start_date DESC";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get paginated user monitoring summary.
 *
 * @param mysqli $conn
 * @param array  $filters
 * @param int    $page
 * @param int    $per_page
 * @return array
 */
function get_monitoring_user_summary($conn, $filters, $page, $per_page) {
    $page = (int)$page;
    $per_page = (int)$per_page;
    if ($page < 1) {
        $page = 1;
    }
    if ($per_page < 1) {
        $per_page = 20;
    }

    $filter = monitoring_build_filters($filters);

    $base_sql = "
        SELECT
            po.employee_id,
            e.full_name,
            e.employee_id AS emp_number,
            COUNT(po.id) AS total_orders,
            SUM(CASE WHEN f.status = 'released' THEN 1 ELSE 0 END) AS claimed_count,
            SUM(CASE WHEN f.status = 'released' AND COALESCE(f.payment_status, 'pending') = 'paid' THEN 1 ELSE 0 END) AS paid_count,
            MAX(COALESCE(f.payment_date, f.release_date, po.date_updated, po.date_created)) AS last_update
        FROM po_preorders po
        JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
        " . monitoring_latest_fulfillment_sql() . "
        " . $filter['where_sql'] . "
        GROUP BY po.employee_id, e.full_name, e.employee_id
    ";

    $count_sql = "SELECT COUNT(*) AS total_rows FROM (" . $base_sql . ") x";
    $count_stmt = db_prepare_execute($conn, $count_sql, $filter['types'], $filter['params']);
    $total_rows = 0;
    if ($count_stmt !== false) {
        $count_row = db_fetch_one($count_stmt);
        mysqli_stmt_close($count_stmt);
        $total_rows = $count_row ? (int)$count_row['total_rows'] : 0;
    }

    $total_pages = ($total_rows > 0) ? (int)ceil($total_rows / $per_page) : 1;
    if ($page > $total_pages) {
        $page = $total_pages;
    }
    if ($page < 1) {
        $page = 1;
    }

    $offset = ($page - 1) * $per_page;

    $data_sql = $base_sql . "
        ORDER BY e.full_name ASC
        LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;

    $data_stmt = db_prepare_execute($conn, $data_sql, $filter['types'], $filter['params']);
    $rows = array();
    if ($data_stmt !== false) {
        $rows = db_fetch_all($data_stmt);
        mysqli_stmt_close($data_stmt);
    }

    foreach ($rows as &$row) {
        $row['total_orders'] = (int)$row['total_orders'];
        $row['claimed_count'] = (int)$row['claimed_count'];
        $row['paid_count'] = (int)$row['paid_count'];
        $row['unclaimed_count'] = $row['total_orders'] - $row['claimed_count'];
        $row['unpaid_count'] = $row['total_orders'] - $row['paid_count'];
    }
    unset($row);

    return array(
        'rows' => $rows,
        'total_rows' => $total_rows,
        'page' => $page,
        'per_page' => $per_page,
        'total_pages' => $total_pages
    );
}

/**
 * Get a single monitored user summary row.
 *
 * @param mysqli $conn
 * @param int    $employee_id
 * @return array|null
 */
function get_monitoring_user_header($conn, $employee_id) {
    $sql = "
        SELECT
            e.id AS employee_id,
            e.full_name,
            e.employee_id AS emp_number
        FROM " . POS_DB . ".employees e
        WHERE e.id = ?
        LIMIT 1
    ";

    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$employee_id));
    if ($stmt === false) {
        return null;
    }

    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get paginated detailed monitoring rows for a user.
 *
 * @param mysqli $conn
 * @param int    $employee_id
 * @param array  $filters
 * @param int    $page
 * @param int    $per_page
 * @return array
 */
function get_monitoring_user_detail_rows($conn, $employee_id, $filters, $page, $per_page) {
    $employee_id = (int)$employee_id;
    $page = (int)$page;
    $per_page = (int)$per_page;
    if ($page < 1) {
        $page = 1;
    }
    if ($per_page < 1) {
        $per_page = 50;
    }

    $filter = monitoring_build_filters($filters);

    $where_sql = ' WHERE po.employee_id = ?';
    if ($filter['where_sql'] !== '') {
        $where_sql .= ' AND ' . substr($filter['where_sql'], 7);
    }

    $types = 'i' . $filter['types'];
    $params = array_merge(array($employee_id), $filter['params']);

    $base_sql = "
        SELECT
            po.id AS preorder_id,
            po.order_code,
            po.status AS order_status,
            po.cycle_id,
            cy.cycle_code,
            cy.start_date,
            cy.end_date,
            poi.id AS preorder_item_id,
            i.item_name,
            i.item_code,
            COALESCE(poi.actual_quantity, poi.quantity) AS quantity,
            COALESCE(f.status, 'pending') AS fulfill_status,
            COALESCE(f.payment_status, 'pending') AS payment_status,
            COALESCE(f.payment_date, f.release_date, poi.date_updated, poi.date_created, po.date_updated, po.date_created) AS status_date
        FROM po_preorders po
        JOIN po_cycles cy ON cy.id = po.cycle_id
        JOIN po_preorder_items poi ON poi.preorder_id = po.id
        JOIN po_items i ON i.id = poi.item_id
        " . monitoring_latest_fulfillment_sql() . "
        " . $where_sql . "
    ";

    $count_sql = "SELECT COUNT(*) AS total_rows FROM (" . $base_sql . ") x";
    $count_stmt = db_prepare_execute($conn, $count_sql, $types, $params);
    $total_rows = 0;
    if ($count_stmt !== false) {
        $count_row = db_fetch_one($count_stmt);
        mysqli_stmt_close($count_stmt);
        $total_rows = $count_row ? (int)$count_row['total_rows'] : 0;
    }

    $total_pages = ($total_rows > 0) ? (int)ceil($total_rows / $per_page) : 1;
    if ($page > $total_pages) {
        $page = $total_pages;
    }
    if ($page < 1) {
        $page = 1;
    }

    $offset = ($page - 1) * $per_page;

    $data_sql = $base_sql . "
        ORDER BY cy.start_date DESC, po.id DESC, i.item_name ASC
        LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;

    $data_stmt = db_prepare_execute($conn, $data_sql, $types, $params);
    $rows = array();
    if ($data_stmt !== false) {
        $rows = db_fetch_all($data_stmt);
        mysqli_stmt_close($data_stmt);
    }

    foreach ($rows as &$row) {
        $row['claimed_flag'] = ($row['fulfill_status'] === 'released') ? 1 : 0;
        $row['payment_flag'] = ($row['fulfill_status'] === 'released' && strtolower($row['payment_status']) === 'paid') ? 1 : 0;
        $row['claimed_text'] = $row['claimed_flag'] ? 'Claimed' : 'Unclaimed';
        $row['payment_text'] = $row['payment_flag'] ? 'Paid' : 'Unpaid';
    }
    unset($row);

    return array(
        'rows' => $rows,
        'total_rows' => $total_rows,
        'page' => $page,
        'per_page' => $per_page,
        'total_pages' => $total_pages
    );
}

/**
 * Check whether audit_logs table exists.
 *
 * @param mysqli $conn
 * @return bool
 */
function monitoring_has_audit_table($conn) {
    $sql = "SELECT COUNT(*) AS cnt FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_name = 'audit_logs'";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return false;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return ($row && (int)$row['cnt'] > 0);
}

/**
 * Get users available in audit_logs for filter dropdown.
 *
 * @param mysqli $conn
 * @return array
 */
function get_audit_users($conn) {
    if (!monitoring_has_audit_table($conn)) {
        return array();
    }

    $sql = "SELECT DISTINCT l.user_id, u.full_name, u.username
            FROM audit_logs l
            LEFT JOIN po_users u ON u.id = l.user_id
            WHERE l.user_id IS NOT NULL
            ORDER BY u.full_name ASC";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get modules available in audit_logs for filter dropdown.
 *
 * @param mysqli $conn
 * @return array
 */
function get_audit_modules($conn) {
    if (!monitoring_has_audit_table($conn)) {
        return array();
    }

    $sql = "SELECT DISTINCT module FROM audit_logs ORDER BY module ASC";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get paginated audit logs with filters.
 *
 * @param mysqli $conn
 * @param array  $filters
 * @param int    $page
 * @param int    $per_page
 * @return array
 */
function get_audit_logs($conn, $filters, $page, $per_page) {
    $page = (int)$page;
    $per_page = (int)$per_page;
    if ($page < 1) {
        $page = 1;
    }
    if ($per_page < 1) {
        $per_page = 50;
    }

    if (!monitoring_has_audit_table($conn)) {
        return array(
            'rows' => array(),
            'total_rows' => 0,
            'page' => 1,
            'per_page' => $per_page,
            'total_pages' => 1
        );
    }

    $where = array();
    $types = '';
    $params = array();

    $search = isset($filters['search']) ? trim($filters['search']) : '';
    $user_id = isset($filters['user_id']) ? (int)$filters['user_id'] : 0;
    $module = isset($filters['module']) ? trim($filters['module']) : '';
    $date_from = isset($filters['date_from']) ? trim($filters['date_from']) : '';
    $date_to = isset($filters['date_to']) ? trim($filters['date_to']) : '';

    if ($user_id > 0) {
        $where[] = 'l.user_id = ?';
        $types .= 'i';
        $params[] = $user_id;
    }

    if ($module !== '') {
        $where[] = 'l.module = ?';
        $types .= 's';
        $params[] = $module;
    }

    if ($date_from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
        $where[] = 'l.timestamp >= ?';
        $types .= 's';
        $params[] = $date_from . ' 00:00:00';
    }

    if ($date_to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
        $where[] = 'l.timestamp <= ?';
        $types .= 's';
        $params[] = $date_to . ' 23:59:59';
    }

    if ($search !== '') {
        $like = '%' . $search . '%';
        $where[] = '(l.action LIKE ? OR l.description LIKE ? OR l.affected_record LIKE ? OR u.full_name LIKE ? OR u.username LIKE ?)';
        $types .= 'sssss';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $where_sql = empty($where) ? '' : (' WHERE ' . implode(' AND ', $where));

    $base_sql = "
        FROM audit_logs l
        LEFT JOIN po_users u ON u.id = l.user_id
        " . $where_sql;

    $count_sql = 'SELECT COUNT(*) AS total_rows ' . $base_sql;
    $count_stmt = db_prepare_execute($conn, $count_sql, $types, $params);
    $total_rows = 0;
    if ($count_stmt !== false) {
        $count_row = db_fetch_one($count_stmt);
        mysqli_stmt_close($count_stmt);
        $total_rows = $count_row ? (int)$count_row['total_rows'] : 0;
    }

    $total_pages = ($total_rows > 0) ? (int)ceil($total_rows / $per_page) : 1;
    if ($page > $total_pages) {
        $page = $total_pages;
    }
    if ($page < 1) {
        $page = 1;
    }

    $offset = ($page - 1) * $per_page;

    $data_sql = "SELECT
                    l.log_id,
                    l.user_id,
                    l.role,
                    l.action,
                    l.module,
                    l.description,
                    l.affected_record,
                    l.ip_address,
                    l.timestamp,
                    u.username,
                    u.full_name
                " . $base_sql . "
                ORDER BY l.timestamp DESC
                LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;

    $data_stmt = db_prepare_execute($conn, $data_sql, $types, $params);
    $rows = array();
    if ($data_stmt !== false) {
        $rows = db_fetch_all($data_stmt);
        mysqli_stmt_close($data_stmt);
    }

    return array(
        'rows' => $rows,
        'total_rows' => $total_rows,
        'page' => $page,
        'per_page' => $per_page,
        'total_pages' => $total_pages
    );
}
