<?php
/**
 * Employee & Supplier Functions — User/employee lookup and supplier listing
 * PHP 5.6.3 Compatible
 *
 * Functions: get_employee_by_id, search_employees, get_po_user_by_id,
 *            get_all_employees, get_all_suppliers
 */

/**
 * Get employee from the existing POS employees table by ID.
 *
 * @param mysqli $conn  Database connection
 * @param int    $id    employees.id
 * @return array|null
 */
function get_employee_by_id($conn, $id) {
    $sql = "SELECT * FROM " . POS_DB . ".employees WHERE id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array($id));
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Search employees by name or employee_id (for autocomplete).
 *
 * @param mysqli $conn    Database connection
 * @param string $search  Search term
 * @param int    $limit   Max results
 * @return array
 */
function search_employees($conn, $search, $limit = 20) {
    $like = '%' . $search . '%';
    $sql = "SELECT id, employee_id, full_name, firstname, lastname, emp_load
            FROM " . POS_DB . ".employees
            WHERE full_name LIKE ? OR employee_id LIKE ?
            ORDER BY full_name
            LIMIT ?";
    $stmt = db_prepare_execute($conn, $sql, 'ssi', array($like, $like, $limit));
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get a po_users record by ID.
 *
 * @param mysqli $conn  Database connection
 * @param int    $id    po_users.id
 * @return array|null
 */
function get_po_user_by_id($conn, $id) {
    $sql = "SELECT u.*, s.section_name
            FROM po_users u
            LEFT JOIN po_sections s ON s.id = u.section_id
            WHERE u.id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array($id));
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get all employees from the POS database.
 *
 * @param mysqli $conn   Database connection
 * @param int    $limit  Max rows (0=all)
 * @return array
 */
function get_all_employees($conn, $limit = 0) {
    $sql = "SELECT id, employee_id, full_name, firstname, lastname, type, emp_load
            FROM " . POS_DB . ".employees
            ORDER BY full_name";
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
 * Get all suppliers from the existing POS supplier table.
 */
function get_all_suppliers($conn) {
    $sql = "SELECT * FROM " . POS_DB . ".supplier ORDER BY supplier_name";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}
