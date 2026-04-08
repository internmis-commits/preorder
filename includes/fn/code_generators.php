<?php
/**
 * Code Generators — Auto-generate sequential codes
 * PHP 5.6.3 Compatible
 *
 * Functions: generate_next_code, generate_order_code, generate_payment_code,
 *            generate_supplier_order_code, generate_item_code, generate_cycle_code
 */

/**
 * Generate next sequential code with a given prefix.
 * Example: prefix='PRE-', pad=6 → PRE-000001, PRE-000002, etc.
 *
 * @param mysqli $conn    Database connection
 * @param string $table   Table name
 * @param string $column  Column containing the codes
 * @param string $prefix  Code prefix (e.g. 'PRE-', 'PAY-', 'SO-')
 * @param int    $pad     Zero-padding width (default 6)
 * @return string  Next code in sequence
 */
function generate_next_code($conn, $table, $column, $prefix, $pad = 6) {
    $sql = "SELECT " . $column . " FROM " . $table
         . " WHERE " . $column . " LIKE ?"
         . " ORDER BY id DESC LIMIT 1";
    $stmt = db_prepare_execute($conn, $sql, 's', array($prefix . '%'));
    if ($stmt === false) {
        return $prefix . str_pad('1', $pad, '0', STR_PAD_LEFT);
    }
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);

    if ($row === null) {
        return $prefix . str_pad('1', $pad, '0', STR_PAD_LEFT);
    }

    $last_num = (int)str_replace($prefix, '', $row[$column]);
    $next_num = $last_num + 1;
    return $prefix . str_pad($next_num, $pad, '0', STR_PAD_LEFT);
}

/**
 * Generate next order code: PRE-000001
 */
function generate_order_code($conn) {
    return generate_next_code($conn, 'po_preorders', 'order_code', 'PRE-');
}

/**
 * Generate next payment code: PAY-000001
 */
function generate_payment_code($conn) {
    return generate_next_code($conn, 'po_payments', 'payment_code', 'PAY-');
}

/**
 * Generate next supplier order code: SO-000001
 */
function generate_supplier_order_code($conn) {
    return generate_next_code($conn, 'po_supplier_orders', 'order_code', 'SO-');
}

/**
 * Generate next item code: PO-ITEM-001
 */
function generate_item_code($conn) {
    return generate_next_code($conn, 'po_items', 'item_code', 'PO-ITEM-', 3);
}

/**
 * Generate next cycle code based on year and week number.
 * If $conn is supplied, checks for uniqueness and appends -2, -3, etc. on collision.
 *
 * @param string      $start_date  Cycle start date (Y-m-d)
 * @param mysqli|null $conn        Optional DB connection for duplicate check
 * @return string  Cycle code like WK-2026-09
 */
function generate_cycle_code($start_date, $conn = null) {
    $timestamp = strtotime($start_date);
    $year = date('Y', $timestamp);
    $week = date('W', $timestamp);
    $base_code = 'WK-' . $year . '-' . str_pad($week, 2, '0', STR_PAD_LEFT);

    if ($conn === null) {
        return $base_code;
    }

    // Check for duplicates and append suffix if needed
    $code   = $base_code;
    $suffix = 2;
    while (true) {
        $stmt = db_prepare_execute($conn,
            "SELECT id FROM po_cycles WHERE cycle_code = ? LIMIT 1",
            's', array($code));
        if ($stmt === false) {
            break; // DB error: return current code and let the caller handle it
        }
        $row = db_fetch_one($stmt);
        mysqli_stmt_close($stmt);
        if ($row === null) {
            break; // Code is available
        }
        $code = $base_code . '-' . $suffix;
        $suffix++;
    }
    return $code;
}
