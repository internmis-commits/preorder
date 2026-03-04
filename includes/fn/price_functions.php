<?php
/**
 * Price Functions — Item pricing per cycle
 * PHP 5.6.3 Compatible
 *
 * Functions: get_item_price, get_cycle_prices, get_item_price_history,
 *            get_pricing_items, set_item_price
 */

/**
 * Get the price for an item in a specific cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $item_id   po_items.id
 * @param int    $cycle_id  po_cycles.id
 * @return array|null  Price row or null if not yet priced
 */
function get_item_price($conn, $item_id, $cycle_id) {
    $sql = "SELECT * FROM po_prices WHERE item_id = ? AND cycle_id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'ii', array($item_id, $cycle_id));
    if ($stmt === false) {
        return null;
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get all prices for a cycle (with item details).
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array
 */
function get_cycle_prices($conn, $cycle_id) {
    $sql = "SELECT p.*, i.item_name, i.item_code, c.category_name, u.unit_abbr
            FROM po_prices p
            JOIN po_items i ON i.id = p.item_id
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            WHERE p.cycle_id = ?
            ORDER BY c.sort_order, i.item_name";
    $stmt = db_prepare_execute($conn, $sql, 'i', array($cycle_id));
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get price history for an item (across cycles).
 *
 * @param mysqli $conn     Database connection
 * @param int    $item_id  Item ID
 * @param int    $limit    Max rows
 * @return array
 */
function get_item_price_history($conn, $item_id, $limit = 10) {
    $sql = "SELECT p.*, cy.cycle_code, cy.start_date
            FROM po_prices p
            JOIN po_cycles cy ON cy.id = p.cycle_id
            WHERE p.item_id = ?
            ORDER BY cy.start_date DESC
            LIMIT ?";
    $stmt = db_prepare_execute($conn, $sql, 'ii', array($item_id, $limit));
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Get items with demand data and current price for a pricing cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $cycle_id  Cycle ID
 * @return array  Items ordered in this cycle with total_demand, current_price
 */
function get_pricing_items($conn, $cycle_id) {
    $sql = "SELECT i.id AS item_id, i.item_name, i.item_code,
                   c.category_name, u.unit_abbr,
                   SUM(pi.quantity) AS total_demand,
                   COUNT(DISTINCT po.id) AS order_count,
                   pr.id AS price_id, pr.price AS current_price
            FROM po_preorder_items pi
            JOIN po_preorders po ON po.id = pi.preorder_id
            JOIN po_items i ON i.id = pi.item_id
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            LEFT JOIN po_prices pr ON pr.item_id = i.id AND pr.cycle_id = ?
            WHERE po.cycle_id = ?
            GROUP BY i.id, i.item_name, i.item_code, c.category_name,
                     u.unit_abbr, pr.id, pr.price
            ORDER BY c.sort_order, i.item_name";
    $stmt = db_prepare_execute($conn, $sql, 'ii', array((int)$cycle_id, (int)$cycle_id));
    if ($stmt === false) {
        return array();
    }
    $rows = db_fetch_all($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Set (insert or update) a price for an item in a cycle.
 *
 * @param mysqli $conn  Database connection
 * @param array  $data  Keys: item_id, cycle_id, price, set_by
 * @return bool
 */
function set_item_price($conn, $data) {
    $item_id  = (int)$data['item_id'];
    $cycle_id = (int)$data['cycle_id'];
    $price    = (float)$data['price'];
    $set_by   = (int)$data['set_by'];

    // Check if price already exists
    $existing = get_item_price($conn, $item_id, $cycle_id);

    if ($existing) {
        $sql = "UPDATE po_prices SET price = ?, set_by = ?, date_set = NOW() WHERE id = ?";
        $stmt = db_prepare_execute($conn, $sql, 'dii', array($price, $set_by, (int)$existing['id']));
    } else {
        $sql = "INSERT INTO po_prices (item_id, cycle_id, price, set_by, date_set)
                VALUES (?, ?, ?, ?, NOW())";
        $stmt = db_prepare_execute($conn, $sql, 'iidi', array($item_id, $cycle_id, $price, $set_by));
    }

    if ($stmt === false) {
        return false;
    }
    mysqli_stmt_close($stmt);
    return true;
}
