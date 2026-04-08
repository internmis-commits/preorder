<?php
/**
 * Price Functions — Item pricing per cycle
 * PHP 5.6.3 Compatible
 *
 * Functions: get_item_price, get_cycle_prices, get_item_price_history,
 *            get_pricing_items, set_item_price
 */

/**
 * Check whether markup-aware pricing columns are available on po_prices.
 *
 * @param mysqli $conn Database connection
 * @return bool
 */
function price_has_markup_fields($conn) {
    static $has_fields = null;
    if ($has_fields !== null) {
        return $has_fields;
    }

    $stmt = db_prepare_execute(
        $conn,
        "SELECT COUNT(*) AS cnt FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'po_prices'
           AND column_name IN ('supplier_price', 'markup', 'srp')",
        '',
        array()
    );
    if ($stmt === false) {
        $has_fields = false;
        return false;
    }

    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    $has_fields = ($row && (int)$row['cnt'] === 3);
    return $has_fields;
}

/**
 * Get the price for an item in a specific cycle.
 *
 * @param mysqli $conn      Database connection
 * @param int    $item_id   po_items.id
 * @param int    $cycle_id  po_cycles.id
 * @return array|null  Price row or null if not yet priced
 */

function get_item_price($conn, $item_id, $cycle_id) {
    // ORDER BY id DESC LIMIT 1 returns the latest price (supports versioned history)
    $sql = "SELECT * FROM po_prices WHERE item_id = ? AND cycle_id = ? ORDER BY id DESC LIMIT 1";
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
    // Only return the latest price per item (highest id per item_id/cycle_id pair)
    $sql = "SELECT p.*, i.item_name, i.item_code, c.category_name, u.unit_abbr
            FROM po_prices p
            JOIN po_items i ON i.id = p.item_id
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            WHERE p.cycle_id = ?
              AND p.id = (SELECT MAX(px.id) FROM po_prices px
                          WHERE px.item_id = p.item_id AND px.cycle_id = p.cycle_id)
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
    $sql = "SELECT p.*, cy.cycle_code, cy.start_date, u.full_name AS set_by_name
            FROM po_prices p
            JOIN po_cycles cy ON cy.id = p.cycle_id
            LEFT JOIN po_users u ON u.id = p.set_by
            WHERE p.item_id = ?
            ORDER BY p.date_set DESC, p.id DESC, cy.start_date DESC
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
 * Get complete price history across all items for export/reporting.
 *
 * @param mysqli $conn Database connection
 * @return array
 */
function get_all_price_history($conn) {
    $sql = "SELECT p.*, i.item_code, i.item_name,
                   cy.cycle_code, cy.start_date,
                   u.full_name AS set_by_name
            FROM po_prices p
            JOIN po_items i ON i.id = p.item_id
            JOIN po_cycles cy ON cy.id = p.cycle_id
            LEFT JOIN po_users u ON u.id = p.set_by
            ORDER BY i.item_name ASC, cy.start_date DESC, p.date_set DESC, p.id DESC";
    $stmt = db_prepare_execute($conn, $sql, '', array());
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
    $has_markup_fields = price_has_markup_fields($conn);
    $previous_cycle_id = 0;

    $prev_cycle_stmt = db_prepare_execute(
        $conn,
        "SELECT prev.id
         FROM po_cycles curr
         JOIN po_cycles prev ON prev.start_date < curr.start_date
         WHERE curr.id = ?
         ORDER BY prev.start_date DESC
         LIMIT 1",
        'i',
        array((int)$cycle_id)
    );
    if ($prev_cycle_stmt !== false) {
        $prev_cycle_row = db_fetch_one($prev_cycle_stmt);
        mysqli_stmt_close($prev_cycle_stmt);
        if ($prev_cycle_row) {
            $previous_cycle_id = (int)$prev_cycle_row['id'];
        }
    }

    $select_price_fields = 'pr.id AS price_id, pr.price AS current_price, pr.price AS current_supplier_price, 0 AS current_markup, pr.price AS current_srp';
    $group_price_fields = 'pr.id, pr.price';
    if ($has_markup_fields) {
        $select_price_fields = "pr.id AS price_id,
                   COALESCE(pr.srp, pr.price) AS current_price,
                   COALESCE(pr.supplier_price, pr.price) AS current_supplier_price,
                   COALESCE(pr.markup, 0) AS current_markup,
                   COALESCE(pr.srp, pr.price) AS current_srp";
        $group_price_fields = 'pr.id, pr.price, pr.supplier_price, pr.markup, pr.srp';
    }

    $select_last_price_fields = 'lp.id AS last_price_id, lp.price AS last_price, lp.price AS last_supplier_price, 0 AS last_markup, lp.price AS last_srp';
    $group_last_price_fields = 'lp.id, lp.price';
    if ($has_markup_fields) {
        $select_last_price_fields = "lp.id AS last_price_id,
                   COALESCE(lp.srp, lp.price) AS last_price,
                   COALESCE(lp.supplier_price, lp.price) AS last_supplier_price,
                   COALESCE(lp.markup, 0) AS last_markup,
                   COALESCE(lp.srp, lp.price) AS last_srp";
        $group_last_price_fields = 'lp.id, lp.price, lp.supplier_price, lp.markup, lp.srp';
    }

    // Correlated subquery ensures only the LATEST price per item per cycle is joined
    $sql = "SELECT i.id AS item_id, i.item_name, i.item_code,
                   c.category_name, u.unit_abbr,
                   SUM(pi.quantity) AS total_demand,
                   COUNT(DISTINCT po.id) AS order_count,
                   " . $select_price_fields . ",
                   " . $select_last_price_fields . "
            FROM po_preorder_items pi
            JOIN po_preorders po ON po.id = pi.preorder_id
            JOIN po_items i ON i.id = pi.item_id
            LEFT JOIN po_categories c ON c.id = i.category_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            LEFT JOIN po_prices pr ON pr.item_id = i.id
                AND pr.cycle_id = ?
                AND pr.id = (SELECT MAX(px.id) FROM po_prices px
                             WHERE px.item_id = i.id AND px.cycle_id = ?)
            LEFT JOIN po_prices lp ON lp.item_id = i.id
                AND lp.id = (SELECT MAX(px2.id) FROM po_prices px2
                             WHERE px2.item_id = i.id AND px2.cycle_id = ?)
            WHERE po.cycle_id = ?
            GROUP BY i.id, i.item_name, i.item_code, c.category_name,
                     u.unit_abbr, " . $group_price_fields . ", " . $group_last_price_fields . "
            ORDER BY c.sort_order, i.item_name";
    $stmt = db_prepare_execute(
        $conn,
        $sql,
        'iiii',
        array((int)$cycle_id, (int)$cycle_id, (int)$previous_cycle_id, (int)$cycle_id)
    );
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
    $notes    = isset($data['notes']) ? (string)$data['notes'] : '';
    $has_markup_fields = price_has_markup_fields($conn);

    $supplier_price = isset($data['supplier_price']) ? (float)$data['supplier_price'] : $price;
    $markup = isset($data['markup']) ? (float)$data['markup'] : 0;
    $srp = isset($data['srp']) ? (float)$data['srp'] : ($supplier_price + $markup);

    if ($has_markup_fields) {
        $price = $srp;
    }

    // Validate price is positive
    if ($price <= 0) {
        error_log("set_item_price: Rejected non-positive price ($price) for item_id=$item_id, cycle_id=$cycle_id");
        return false;
    }
    if ($has_markup_fields && ($supplier_price <= 0 || $markup < 0 || $srp <= 0)) {
        error_log("set_item_price: Invalid supplier/markup/SRP combination for item_id=$item_id, cycle_id=$cycle_id");
        return false;
    }

    $cycle_guard = validate_cycle_writable($conn, $cycle_id, 'Pricing');
    if (!$cycle_guard['success']) {
        return false;
    }

    if ($has_markup_fields) {
        // Keep legacy price column equal to SRP for existing reports/queries.
        $sql = "INSERT INTO po_prices (item_id, cycle_id, supplier_price, markup, srp, price, set_by, date_set, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)";
        $stmt = db_prepare_execute($conn, $sql, 'iiddddis', array(
            $item_id, $cycle_id, $supplier_price, $markup, $srp, $price, $set_by, $notes
        ));

        if ($stmt === false) {
            $sql_fallback = "INSERT INTO po_prices (item_id, cycle_id, supplier_price, markup, srp, price, set_by, date_set, notes)
                             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)
                             ON DUPLICATE KEY UPDATE supplier_price = VALUES(supplier_price),
                                                     markup = VALUES(markup),
                                                     srp = VALUES(srp),
                                                     price = VALUES(price),
                                                     set_by = VALUES(set_by),
                                                     date_set = NOW(),
                                                     notes = VALUES(notes)";
            $stmt = db_prepare_execute($conn, $sql_fallback, 'iiddddis', array(
                $item_id, $cycle_id, $supplier_price, $markup, $srp, $price, $set_by, $notes
            ));
            if ($stmt === false) {
                return false;
            }
        }
        mysqli_stmt_close($stmt);
        return true;
    }

    // Try INSERT for versioned history (works when migration 001 has dropped the UNIQUE KEY).
    $sql = "INSERT INTO po_prices (item_id, cycle_id, price, set_by, date_set, notes)
            VALUES (?, ?, ?, ?, NOW(), ?)";
    $stmt = db_prepare_execute($conn, $sql, 'iidis', array($item_id, $cycle_id, $price, $set_by, $notes));

    if ($stmt === false) {
        // Fallback: UNIQUE KEY still exists (migration 001 not applied).
        // Use ON DUPLICATE KEY UPDATE to safely update the existing row.
        $sql_fallback = "INSERT INTO po_prices (item_id, cycle_id, price, set_by, date_set, notes)
                         VALUES (?, ?, ?, ?, NOW(), ?)
                         ON DUPLICATE KEY UPDATE price = VALUES(price), set_by = VALUES(set_by),
                                                 date_set = NOW(), notes = VALUES(notes)";
        $stmt = db_prepare_execute($conn, $sql_fallback, 'iidis', array($item_id, $cycle_id, $price, $set_by, $notes));
        if ($stmt === false) {
            return false;
        }
    }
    mysqli_stmt_close($stmt);
    return true;
}
