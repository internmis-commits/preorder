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
function activity_log_has_structured_fields($conn) {
    static $has_structured = null;
    if ($has_structured !== null) {
        return $has_structured;
    }

    $sql = "SELECT COUNT(*) AS cnt FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'po_activity_log' AND column_name = 'before_data'";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        $has_structured = false;
        return false;
    }

    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    $has_structured = ($row && (int)$row['cnt'] > 0);
    return $has_structured;
}

function audit_log_table_exists($conn) {
    static $table_exists = null;
    if ($table_exists !== null) {
        return $table_exists;
    }

    $sql = "SELECT COUNT(*) AS cnt FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_name = 'audit_logs'";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        $table_exists = false;
        return false;
    }

    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    $table_exists = ($row && (int)$row['cnt'] > 0);
    return $table_exists;
}

function audit_resolve_role($conn, $user_id, $fallback_role = '') {
    if ($fallback_role !== '') {
        return $fallback_role;
    }

    $resolved = '';
    if ($user_id !== null && (int)$user_id > 0) {
        $stmt = db_prepare_execute($conn, "SELECT user_type FROM po_users WHERE id = ? LIMIT 1", 'i', array((int)$user_id));
        if ($stmt !== false) {
            $row = db_fetch_one($stmt);
            mysqli_stmt_close($stmt);
            if ($row && isset($row['user_type'])) {
                $resolved = (string)$row['user_type'];
            }
        }
    }

    if ($resolved === '' && function_exists('get_current_user_type') && function_exists('is_logged_in') && is_logged_in()) {
        $resolved = (string)get_current_user_type();
    }

    return ($resolved !== '') ? $resolved : 'Unknown';
}

/**
 * Central audit logger for the dedicated audit_logs table.
 *
 * @param mysqli $conn
 * @param int|null $user_id
 * @param string $role
 * @param string $action
 * @param string $module
 * @param string $description
 * @param string|null $affected_record
 * @param string|null $ip_address
 * @param array|string|null $metadata
 * @return void
 */
function logActivity($conn, $user_id, $role, $action, $module, $description, $affected_record = null, $ip_address = null, $metadata = null) {
    if (!audit_log_table_exists($conn)) {
        return;
    }

    $uid = ($user_id !== null && (int)$user_id > 0) ? (int)$user_id : null;
    $resolved_role = audit_resolve_role($conn, $uid, (string)$role);
    $ip = $ip_address !== null ? (string)$ip_address : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1');
    $affected = ($affected_record !== null && $affected_record !== '') ? (string)$affected_record : null;

    $metadata_json = null;
    if ($metadata !== null) {
        $metadata_json = is_string($metadata) ? $metadata : json_encode($metadata);
        if ($metadata_json === false) {
            $metadata_json = null;
        }
    }

    if ($uid !== null && $affected !== null) {
        $sql = "INSERT INTO audit_logs (user_id, role, action, module, description, affected_record, ip_address, metadata, timestamp)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        $types = 'isssssss';
        $params = array($uid, $resolved_role, $action, $module, $description, $affected, $ip, $metadata_json);
    } elseif ($uid !== null) {
        $sql = "INSERT INTO audit_logs (user_id, role, action, module, description, ip_address, metadata, timestamp)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
        $types = 'issssss';
        $params = array($uid, $resolved_role, $action, $module, $description, $ip, $metadata_json);
    } elseif ($affected !== null) {
        $sql = "INSERT INTO audit_logs (role, action, module, description, affected_record, ip_address, metadata, timestamp)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
        $types = 'sssssss';
        $params = array($resolved_role, $action, $module, $description, $affected, $ip, $metadata_json);
    } else {
        $sql = "INSERT INTO audit_logs (role, action, module, description, ip_address, metadata, timestamp)
                VALUES (?, ?, ?, ?, ?, ?, NOW())";
        $types = 'ssssss';
        $params = array($resolved_role, $action, $module, $description, $ip, $metadata_json);
    }

    $stmt = db_prepare_execute($conn, $sql, $types, $params);
    if ($stmt !== false) {
        mysqli_stmt_close($stmt);
    }
}

function log_activity($conn, $user_id, $username, $action, $module, $description, $reference_id = null, $reference_type = null, $before_data = null, $after_data = null, $context_data = null) {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';

    // Handle NULL reference_id properly: store SQL NULL, not 0
    $ref_id  = ($reference_id !== null) ? (int)$reference_id : null;
    $ref_type = ($reference_type !== null) ? (string)$reference_type : null;

    $before_json = null;
    $after_json = null;
    $context_json = null;

    if ($before_data !== null) {
        $before_json = is_string($before_data) ? $before_data : json_encode($before_data);
        if ($before_json === false) {
            $before_json = null;
        }
    }
    if ($after_data !== null) {
        $after_json = is_string($after_data) ? $after_data : json_encode($after_data);
        if ($after_json === false) {
            $after_json = null;
        }
    }
    if ($context_data !== null) {
        $context_json = is_string($context_data) ? $context_data : json_encode($context_data);
        if ($context_json === false) {
            $context_json = null;
        }
    }

    $supports_structured = activity_log_has_structured_fields($conn);

    if ($supports_structured) {
        if ($ref_id !== null && $ref_type !== null) {
            $sql = "INSERT INTO po_activity_log (user_id, username, action, module, description, reference_id, reference_type, ip_address, before_data, after_data, context_data, date_logged)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $types = 'issssisssss';
            $params = array($user_id, $username, $action, $module, $description, $ref_id, $ref_type, $ip, $before_json, $after_json, $context_json);
        } elseif ($ref_id !== null) {
            $sql = "INSERT INTO po_activity_log (user_id, username, action, module, description, reference_id, ip_address, before_data, after_data, context_data, date_logged)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $types = 'isssisssss';
            $params = array($user_id, $username, $action, $module, $description, $ref_id, $ip, $before_json, $after_json, $context_json);
        } else {
            $sql = "INSERT INTO po_activity_log (user_id, username, action, module, description, ip_address, before_data, after_data, context_data, date_logged)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $types = 'issssssss';
            $params = array($user_id, $username, $action, $module, $description, $ip, $before_json, $after_json, $context_json);
        }

        $stmt = db_prepare_execute($conn, $sql, $types, $params);
        if ($stmt !== false) {
            mysqli_stmt_close($stmt);
        }

        $audit_record = null;
        if ($reference_type !== null && $reference_id !== null) {
            $audit_record = (string)$reference_type . ':' . (string)$reference_id;
        } elseif ($reference_id !== null) {
            $audit_record = (string)$reference_id;
        }
        logActivity($conn, $user_id, '', (string)$action, (string)$module, (string)$description, $audit_record, $ip, $context_data);
        return;
    }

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

    $audit_record = null;
    if ($reference_type !== null && $reference_id !== null) {
        $audit_record = (string)$reference_type . ':' . (string)$reference_id;
    } elseif ($reference_id !== null) {
        $audit_record = (string)$reference_id;
    }
    logActivity($conn, $user_id, '', (string)$action, (string)$module, (string)$description, $audit_record, $ip, $context_data);
}

/**
 * Format numbers for audit text, trimming unnecessary trailing zeros.
 *
 * @param float $number
 * @param int   $decimals
 * @return string
 */
function audit_format_number($number, $decimals = 2) {
    $formatted = number_format((float)$number, (int)$decimals, '.', '');
    $formatted = rtrim(rtrim($formatted, '0'), '.');
    return ($formatted === '') ? '0' : $formatted;
}

/**
 * Format generic values for audit description text.
 *
 * @param mixed $value
 * @return string
 */
function audit_format_value($value) {
    if ($value === null || $value === '') {
        return 'N/A';
    }
    if (is_bool($value)) {
        return $value ? 'Yes' : 'No';
    }
    return (string)$value;
}

/**
 * Build a numeric change label for audit logs.
 *
 * @param float $old_value
 * @param float $new_value
 * @param int   $decimals
 * @return string
 */
function audit_numeric_change_label($old_value, $new_value, $decimals = 2) {
    $diff = (float)$new_value - (float)$old_value;
    if (abs($diff) < 0.00001) {
        return '';
    }
    if ($diff > 0) {
        return 'Increase: +' . audit_format_number($diff, $decimals);
    }
    return 'Decrease: ' . audit_format_number($diff, $decimals);
}

/**
 * Read normalized table params from GET for reusable server-side lists.
 *
 * @param array  $allowed_sorts
 * @param string $default_sort
 * @param string $default_dir
 * @param int    $default_per_page
 * @param array  $allowed_per_page
 * @return array
 */
function table_get_params($allowed_sorts, $default_sort, $default_dir, $default_per_page, $allowed_per_page) {
    $sort = isset($_GET['sort']) ? trim($_GET['sort']) : $default_sort;
    if (!in_array($sort, $allowed_sorts, true)) {
        $sort = $default_sort;
    }

    $dir = isset($_GET['dir']) ? strtolower(trim($_GET['dir'])) : strtolower($default_dir);
    if ($dir !== 'asc' && $dir !== 'desc') {
        $dir = strtolower($default_dir);
    }

    $per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : (int)$default_per_page;
    if (!in_array($per_page, $allowed_per_page, true)) {
        $per_page = (int)$default_per_page;
    }

    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    if ($page < 1) {
        $page = 1;
    }

    return array(
        'sort' => $sort,
        'dir' => $dir,
        'per_page' => $per_page,
        'page' => $page,
        'offset' => ($page - 1) * $per_page
    );
}

/**
 * Build query string while preserving existing filter/sort state.
 *
 * @param array $params
 * @param array $overrides
 * @return string
 */
function table_query_string($params, $overrides) {
    $merged = $params;
    foreach ($overrides as $k => $v) {
        $merged[$k] = $v;
    }

    foreach ($merged as $k => $v) {
        if ($v === '' || $v === null || $v === 0 || $v === '0') {
            unset($merged[$k]);
        }
    }

    return http_build_query($merged);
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
