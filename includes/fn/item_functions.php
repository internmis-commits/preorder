<?php
/**
 * Item, Category & Unit Functions — Catalog management
 * PHP 5.6.3 Compatible
 *
 * Functions: get_active_items, get_item_by_id, get_all_items_admin,
 *            create_item, update_item, toggle_item_status,
 *            get_active_categories, get_active_units, get_active_sections
 */

/**
 * Get all active pre-order items with category and unit info.
 *
 * @param mysqli $conn  Database connection
 * @return array
 */
function get_active_items($conn) {
    $sql = "SELECT i.*, c.category_name, u.unit_name, u.unit_abbr, s.supplier_name
            FROM po_items i
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            LEFT JOIN " . POS_DB . ".supplier s ON s.id = i.supplier_id
            WHERE i.status = 1
            ORDER BY c.sort_order, i.item_name";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get a single pre-order item by ID.
 *
 * @param mysqli $conn  Database connection
 * @param int    $id    Item ID
 * @return array|null
 */
function get_item_by_id($conn, $id) {
    $sql = "SELECT i.*, c.category_name, u.unit_name, u.unit_abbr, s.supplier_name
            FROM po_items i
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            LEFT JOIN " . POS_DB . ".supplier s ON s.id = i.supplier_id
            WHERE i.id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array($id));
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get ALL items (including inactive) for admin management.
 *
 * @param mysqli $conn  Database connection
 * @return array
 */
function get_all_items_admin($conn) {
    $sql = "SELECT i.*, c.category_name, u.unit_name, u.unit_abbr, s.supplier_name
            FROM po_items i
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            LEFT JOIN " . POS_DB . ".supplier s ON s.id = i.supplier_id
            ORDER BY i.status DESC, c.sort_order, i.item_name";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Create a new pre-order item.
 *
 * @param mysqli $conn  Database connection
 * @param array  $data  Item data (item_name, category_id, unit_id, supplier_id, description, created_by)
 * @return array  Result with 'success', 'message', and optionally 'id', 'item_code'
 */
function create_item($conn, $data) {
    $code = generate_item_code($conn);
    $description = isset($data['description']) ? $data['description'] : '';
    $created_by = (int)$data['created_by'];

    if (!empty($data['supplier_id'])) {
        $sql = "INSERT INTO po_items (item_code, item_name, category_id, unit_id, supplier_id, description, status, created_by, date_created)
                VALUES (?, ?, ?, ?, ?, ?, 1, ?, NOW())";
        $stmt = db_prepare_execute($conn, $sql, 'ssiiisi', array(
            $code, $data['item_name'], (int)$data['category_id'], (int)$data['unit_id'],
            (int)$data['supplier_id'], $description, $created_by
        ));
    } else {
        $sql = "INSERT INTO po_items (item_code, item_name, category_id, unit_id, description, status, created_by, date_created)
                VALUES (?, ?, ?, ?, ?, 1, ?, NOW())";
        $stmt = db_prepare_execute($conn, $sql, 'ssiisi', array(
            $code, $data['item_name'], (int)$data['category_id'], (int)$data['unit_id'],
            $description, $created_by
        ));
    }

    if ($stmt === false) {
        return array('success' => false, 'message' => 'Database error creating item.');
    }
    $id = db_insert_id($conn);
    mysqli_stmt_close($stmt);
    return array('success' => true, 'id' => $id, 'item_code' => $code);
}

/**
 * Update an existing pre-order item.
 *
 * @param mysqli $conn  Database connection
 * @param int    $id    Item ID
 * @param array  $data  Updated data
 * @return bool
 */
function update_item($conn, $id, $data) {
    $description = isset($data['description']) ? $data['description'] : '';

    if (!empty($data['supplier_id'])) {
        $sql = "UPDATE po_items SET item_name = ?, category_id = ?, unit_id = ?, supplier_id = ?, description = ?, date_updated = NOW() WHERE id = ?";
        $stmt = db_prepare_execute($conn, $sql, 'siiisi', array(
            $data['item_name'], (int)$data['category_id'], (int)$data['unit_id'],
            (int)$data['supplier_id'], $description, (int)$id
        ));
    } else {
        $sql = "UPDATE po_items SET item_name = ?, category_id = ?, unit_id = ?, supplier_id = NULL, description = ?, date_updated = NOW() WHERE id = ?";
        $stmt = db_prepare_execute($conn, $sql, 'siisi', array(
            $data['item_name'], (int)$data['category_id'], (int)$data['unit_id'],
            $description, (int)$id
        ));
    }

    if ($stmt === false) {
        return false;
    }
    mysqli_stmt_close($stmt);
    return true;
}

/**
 * Toggle an item's active/inactive status.
 *
 * @param mysqli $conn        Database connection
 * @param int    $id          Item ID
 * @param int    $new_status  1=active, 0=inactive
 * @return bool
 */
function toggle_item_status($conn, $id, $new_status) {
    $sql = "UPDATE po_items SET status = ?, date_updated = NOW() WHERE id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'ii', array((int)$new_status, (int)$id));
    if ($stmt === false) {
        return false;
    }
    mysqli_stmt_close($stmt);
    return true;
}

/**
 * Get all active categories sorted by sort_order.
 */
function get_active_categories($conn) {
    $sql = "SELECT * FROM po_categories WHERE status = 1 ORDER BY sort_order, category_name";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get all active units.
 */
function get_active_units($conn) {
    $sql = "SELECT * FROM po_units WHERE status = 1 ORDER BY id";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get all active sections.
 */
function get_active_sections($conn) {
    $sql = "SELECT * FROM po_sections WHERE status = 1 ORDER BY sort_order, section_name";
    $stmt = db_prepare_execute($conn, $sql, '', array());
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}
