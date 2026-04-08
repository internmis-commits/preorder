<?php
/**
 * database.php — Database connection (mysqli)
 * PHP 5.6.3 Compatible
 *
 * Usage:
 *   require_once dirname(__FILE__) . '/database.php';
 *   // $conn is now available as a mysqli connection
 *
 * Dedicated 'preorder' database — separate from POS.
 * Cross-database references to grocery_pos_db for employees/suppliers.
 */

// ============================================================
// DATABASE CREDENTIALS
// ============================================================
// Override these via config/db_credentials.php for production.
// Create that file with define() overrides — it is gitignored.
if (file_exists(dirname(__FILE__) . '/db_credentials.php')) {
    require_once dirname(__FILE__) . '/db_credentials.php';
}
if (!defined('DB_HOST'))    define('DB_HOST', '127.0.0.1');
if (!defined('DB_USER'))    define('DB_USER', 'root');
if (!defined('DB_PASS'))    define('DB_PASS', '');
if (!defined('DB_NAME'))    define('DB_NAME', 'preorder');
if (!defined('DB_PORT'))    define('DB_PORT', 3306);
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8');

// POS database name (for cross-database queries to employees/supplier tables)
define('POS_DB', 'grocery_pos_db');

// ============================================================
// CREATE CONNECTION
// ============================================================
$conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

if (!$conn) {
    // Log error but don't expose details to user
    error_log('Pre-Order DB Connection Failed: ' . mysqli_connect_error());
    die('<div style="padding:20px;font-family:Arial;color:#721c24;background:#f8d7da;border:1px solid #f5c6cb;border-radius:4px;margin:20px;">
        <strong>Database Connection Error</strong><br>
        Unable to connect to the database. Please contact the administrator.
    </div>');
}

// Set charset
mysqli_set_charset($conn, DB_CHARSET);

// Set timezone (Philippines = UTC+8)
mysqli_query($conn, "SET time_zone = '+08:00'");

// ============================================================
// HELPER: Safe query execution with error logging
// ============================================================

/**
 * Execute a query and return the result.
 * Logs errors automatically.
 *
 * @param mysqli $conn  Database connection
 * @param string $sql   SQL query string
 * @return mysqli_result|bool  Result object or false on failure
 */
function db_query($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if ($result === false) {
        error_log('Pre-Order SQL Error: ' . mysqli_error($conn) . ' | Query: ' . substr($sql, 0, 500));
    }
    return $result;
}

/**
 * Prepare and execute a parameterized query (prevents SQL injection).
 *
 * @param mysqli $conn    Database connection
 * @param string $sql     SQL with ? placeholders
 * @param string $types   Parameter types string (s=string, i=int, d=double)
 * @param array  $params  Array of parameter values
 * @return mysqli_stmt|false  Statement object or false on failure
 */
function db_prepare_execute($conn, $sql, $types, $params) {
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt === false) {
        error_log('Pre-Order Prepare Error: ' . mysqli_error($conn) . ' | Query: ' . substr($sql, 0, 500));
        return false;
    }

    if (!empty($params)) {
        // Build reference array for call_user_func_array (PHP 5.6 compatible)
        $bind_params = array($stmt, $types);
        for ($i = 0; $i < count($params); $i++) {
            $bind_params[] = &$params[$i];
        }
        call_user_func_array('mysqli_stmt_bind_param', $bind_params);
    }

    $success = mysqli_stmt_execute($stmt);
    if (!$success) {
        error_log('Pre-Order Execute Error: ' . mysqli_stmt_error($stmt) . ' | Query: ' . substr($sql, 0, 500));
        return false;
    }

    return $stmt;
}

/**
 * Fetch all rows from a prepared statement as associative arrays.
 *
 * @param mysqli_stmt $stmt  Executed statement
 * @return array  Array of associative arrays
 */
function db_fetch_all($stmt) {
    $result = mysqli_stmt_get_result($stmt);
    if ($result === false) {
        return array();
    }
    $rows = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_free_result($result);
    return $rows;
}

/**
 * Fetch a single row from a prepared statement.
 *
 * @param mysqli_stmt $stmt  Executed statement
 * @return array|null  Associative array or null
 */
function db_fetch_one($stmt) {
    $result = mysqli_stmt_get_result($stmt);
    if ($result === false) {
        return null;
    }
    $row = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    return $row;
}

/**
 * Get the last inserted auto-increment ID.
 *
 * @param mysqli $conn  Database connection
 * @return int  Last insert ID
 */
function db_insert_id($conn) {
    return mysqli_insert_id($conn);
}

/**
 * Get the number of affected rows from the last query.
 *
 * @param mysqli $conn  Database connection
 * @return int  Number of affected rows
 */
function db_affected_rows($conn) {
    return mysqli_affected_rows($conn);
}

/**
 * Escape a string for safe SQL usage (use prepared statements instead when possible).
 *
 * @param mysqli $conn   Database connection
 * @param string $value  String to escape
 * @return string  Escaped string
 */
function db_escape($conn, $value) {
    return mysqli_real_escape_string($conn, $value);
}

/**
 * Begin a database transaction.
 *
 * @param mysqli $conn  Database connection
 * @return bool
 */
function db_begin_transaction($conn) {
    return mysqli_begin_transaction($conn);
}

/**
 * Commit the current transaction.
 *
 * @param mysqli $conn  Database connection
 * @return bool
 */
function db_commit($conn) {
    return mysqli_commit($conn);
}

/**
 * Rollback the current transaction.
 *
 * @param mysqli $conn  Database connection
 * @return bool
 */
function db_rollback($conn) {
    return mysqli_rollback($conn);
}
