<?php
/**
 * Helpers — Activity log, dashboard counters, formatting, badges
 * PHP 5.6.3 Compatible
 *
 * Functions: log_activity,
 *            count_active_items, count_total_employees, count_cycle_orders,
 *            count_unpriced_orders, get_demand_summary,
 *            category_badge, format_peso, format_date, format_datetime,
 *            status_badge, cycle_status_badge, esc, now,
 *            fulfillment_badge, so_status_badge, payment_method_badge
 */

/**
 * Write an entry to the pre-order activity log.
 *
 * @param mysqli $conn           Database connection
 * @param int    $user_id        po_users.id (or null for system actions)
 * @param string $username       Display name for the log
 * @param string $action         Action type (Create, Update, Delete, Login, etc.)
 * @param string $module         Module name (preorder, cycle, pricing, etc.)
 * @param string $description    Human-readable description
 * @param int    $reference_id   ID of affected record (optional)
 * @param string $reference_type Type of record (optional)
 */
function log_activity($conn, $user_id, $username, $action, $module, $description, $reference_id = null, $reference_type = null) {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';

    // Handle NULL reference_id properly: store SQL NULL, not 0
    $ref_id  = ($reference_id !== null) ? (int)$reference_id : null;
    $ref_type = ($reference_type !== null) ? (string)$reference_type : null;

    if ($ref_id !== null && $ref_type !== null) {
        $sql = "INSERT INTO po_activity_log (user_id, username, action, module, description, reference_id, reference_type, ip_address, date_logged)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        $types = 'issssiss';
        $params = array($user_id, $username, $action, $module, $description, $ref_id, $ref_type, $ip);
    } elseif ($ref_id !== null) {
        $sql = "INSERT INTO po_activity_log (user_id, username, action, module, description, reference_id, ip_address, date_logged)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
        $types = 'isssis';
        $params = array($user_id, $username, $action, $module, $description, $ref_id, $ip);
    } else {
        $sql = "INSERT INTO po_activity_log (user_id, username, action, module, description, ip_address, date_logged)
                VALUES (?, ?, ?, ?, ?, ?, NOW())";
        $types = 'isssss';
        $params = array($user_id, $username, $action, $module, $description, $ip);
    }

    $stmt = db_prepare_execute($conn, $sql, $types, $params);
    if ($stmt !== false) {
        mysqli_stmt_close($stmt);
    }
}


// ============================================================
// DASHBOARD / COUNTING FUNCTIONS
// ============================================================

/**
 * Count active pre-order items.
 */
function count_active_items($conn) {
    $sql = "SELECT COUNT(*) AS cnt FROM po_items WHERE status = 1";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) return 0;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['cnt'] : 0;
}

/**
 * Count total employees in the POS database.
 */
function count_total_employees($conn) {
    $sql = "SELECT COUNT(*) AS cnt FROM " . POS_DB . ".employees";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) return 0;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['cnt'] : 0;
}

/**
 * Count orders for a given cycle.
 */
function count_cycle_orders($conn, $cycle_id) {
    $sql = "SELECT COUNT(*) AS cnt FROM po_preorders WHERE cycle_id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt === false) return 0;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['cnt'] : 0;
}

/**
 * Count unpriced orders (status=pending_pricing) for a cycle.
 */
function count_unpriced_orders($conn, $cycle_id) {
    $sql = "SELECT COUNT(*) AS cnt FROM po_preorders WHERE cycle_id = ? AND status = 'pending_pricing'";
    $stmt = db_prepare_execute($conn, $sql, 'i', array((int)$cycle_id));
    if ($stmt === false) return 0;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['cnt'] : 0;
}

/**
 * Get demand summary: top items by total quantity for a cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @param int    $limit     Max items (default 10)
 * @return array
 */
function get_demand_summary($conn, $cycle_id, $limit = 10) {
    $sql = "SELECT i.id, i.item_name, c.category_name, u.unit_abbr,
                   SUM(pi.quantity) AS total_qty,
                   COUNT(DISTINCT po.id) AS order_count
            FROM po_preorder_items pi
            JOIN po_preorders po ON po.id = pi.preorder_id
            JOIN po_items i ON i.id = pi.item_id
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            WHERE po.cycle_id = ?
            GROUP BY i.id, i.item_name, c.category_name, u.unit_abbr
            ORDER BY total_qty DESC
            LIMIT ?";
    $stmt = db_prepare_execute($conn, $sql, 'ii', array((int)$cycle_id, (int)$limit));
    if ($stmt === false) return array();
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}


// ============================================================
// FORMATTING HELPERS
// ============================================================

/**
 * Format amount with peso sign.
 *
 * @param float  $amount  Amount to format
 * @param int    $dec     Decimal places (default 2)
 * @return string  e.g. "₱ 1,200.00"
 */
function format_peso($amount, $dec = 2) {
    return '&#8369; ' . number_format((float)$amount, $dec);
}

/**
 * Format a date string.
 *
 * @param string $date    Date string (Y-m-d or datetime)
 * @param string $format  Output format (default: 'M d, Y')
 * @return string
 */
function format_date($date, $format = 'M d, Y') {
    if (empty($date) || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return '—';
    }
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return '—';
    }
    return date($format, $timestamp);
}

/**
 * Format a datetime string.
 *
 * @param string $datetime  Datetime string
 * @return string  e.g. "Mar 03, 2026 10:30 AM"
 */
function format_datetime($datetime) {
    return format_date($datetime, 'M d, Y h:i A');
}

/**
 * Get the Bootstrap badge class for an order status.
 *
 * @param string $status  Status key
 * @return string  HTML badge
 */
function status_badge($status) {
    global $STATUS_LABELS;
    if (isset($STATUS_LABELS[$status])) {
        $label = $STATUS_LABELS[$status]['label'];
        $class = $STATUS_LABELS[$status]['class'];
    } else {
        $label = ucfirst(str_replace('_', ' ', $status));
        $class = 'bg-secondary';
    }
    return '<span class="badge ' . $class . '">' . htmlspecialchars($label) . '</span>';
}

/**
 * Get the Bootstrap badge for a cycle status.
 *
 * @param string $status  Cycle status key
 * @return string  HTML badge
 */
function cycle_status_badge($status) {
    global $CYCLE_LABELS;
    if (isset($CYCLE_LABELS[$status])) {
        $label = $CYCLE_LABELS[$status]['label'];
        $class = $CYCLE_LABELS[$status]['class'];
    } else {
        $label = ucfirst($status);
        $class = 'bg-secondary';
    }
    return '<span class="badge ' . $class . '">' . htmlspecialchars($label) . '</span>';
}

/**
 * Safely output a value (htmlspecialchars with defaults).
 *
 * @param string $value   Value to escape
 * @param string $default Default if empty
 * @return string
 */
function esc($value, $default = '') {
    if ($value === null || $value === '') {
        return htmlspecialchars($default, ENT_QUOTES, 'UTF-8');
    }
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/**
 * Get current datetime formatted for DB insertion.
 *
 * @return string  Y-m-d H:i:s
 */
function now() {
    return date('Y-m-d H:i:s');
}


// ============================================================
// BADGE HELPERS (status badges for fulfillment, supplier orders, payments)
// ============================================================

/**
 * Get a fulfillment badge based on fulfillment status.
 *
 * @param string $status  Fulfillment status
 * @return string  HTML badge
 */
function fulfillment_badge($status) {
    global $FULFILL_LABELS;
    if (isset($FULFILL_LABELS[$status])) {
        $label = $FULFILL_LABELS[$status]['label'];
        $class = $FULFILL_LABELS[$status]['class'];
    } else {
        $label = ucfirst($status);
        $class = 'bg-secondary';
    }
    return '<span class="badge ' . $class . '">' . htmlspecialchars($label) . '</span>';
}

/**
 * Get a supplier order status badge.
 *
 * @param string $status  Supplier order status
 * @return string  HTML badge
 */
function so_status_badge($status) {
    global $SO_LABELS;
    if (isset($SO_LABELS[$status])) {
        $label = $SO_LABELS[$status]['label'];
        $class = $SO_LABELS[$status]['class'];
    } else {
        $label = ucfirst($status);
        $class = 'bg-secondary';
    }
    return '<span class="badge ' . $class . '">' . htmlspecialchars($label) . '</span>';
}

/**
 * Get a category badge with color based on category name.
 *
 * @param string $category_name  Category name
 * @return string  HTML badge
 */
function category_badge($category_name) {
    $name = strtolower($category_name);
    $colors = array(
        'meat'          => 'bg-danger bg-opacity-10 text-danger',
        'fish'          => 'bg-info bg-opacity-10 text-info',
        'vegetables'    => 'bg-success bg-opacity-10 text-success',
        'fruits'        => 'bg-warning bg-opacity-25 text-dark',
        'dry goods'     => 'bg-secondary bg-opacity-10 text-secondary',
        'canned goods'  => 'bg-primary bg-opacity-10 text-primary',
        'beverages'     => 'bg-primary bg-opacity-10 text-primary',
        'others'        => 'bg-secondary bg-opacity-10 text-secondary',
        'personal care' => 'bg-warning bg-opacity-10 text-dark',
        'household'     => 'bg-dark bg-opacity-10 text-dark'
    );
    $class = isset($colors[$name]) ? $colors[$name] : 'bg-secondary bg-opacity-10 text-secondary';
    return '<span class="badge ' . $class . '">' . htmlspecialchars($category_name) . '</span>';
}

/**
 * Get a payment method badge.
 *
 * @param string $method  Payment method
 * @return string  HTML badge
 */
function payment_method_badge($method) {
    $colors = array(
        'Cash' => 'bg-success',
        'Payroll Deduction' => 'bg-info text-dark',
        'GCash' => 'bg-warning text-dark'
    );
    $class = isset($colors[$method]) ? $colors[$method] : 'bg-secondary';
    return '<span class="badge ' . $class . '">' . htmlspecialchars($method) . '</span>';
}
