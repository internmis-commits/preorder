<?php
/**
 * Process Prices — Handle batch price assignment for a cycle
 * Receives POST from set_prices.php
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

$redirect = 'set_prices.php';

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

// --- Get cycle_id ---
$cycle_id = isset($_POST['cycle_id']) ? (int)$_POST['cycle_id'] : 0;
if ($cycle_id <= 0) {
    set_flash('error', 'Invalid cycle.');
    header('Location: ' . $redirect);
    exit;
}

// Verify cycle exists
$cycle = get_cycle_by_id($conn, $cycle_id);
if (!$cycle) {
    set_flash('error', 'Cycle not found.');
    header('Location: ' . $redirect);
    exit;
}

// --- Get prices array ---
$prices = isset($_POST['prices']) ? $_POST['prices'] : array();
if (empty($prices) || !is_array($prices)) {
    set_flash('error', 'No prices submitted.');
    header('Location: ' . $redirect);
    exit;
}

// --- Process each price ---
$user_id   = get_current_user_id();
$saved     = 0;
$skipped   = 0;
$errors    = 0;

foreach ($prices as $item_id => $price_value) {
    $item_id = (int)$item_id;
    $price_value = trim($price_value);

    // Skip empty prices
    if ($price_value === '' || $price_value === null) {
        $skipped++;
        continue;
    }

    $price_float = (float)$price_value;

    // Skip zero or negative prices
    if ($price_float <= 0) {
        $skipped++;
        continue;
    }

    $data = array(
        'item_id'  => $item_id,
        'cycle_id' => $cycle_id,
        'price'    => $price_float,
        'set_by'   => $user_id
    );

    $result = set_item_price($conn, $data);
    if ($result) {
        $saved++;
    } else {
        $errors++;
    }
}

// --- Recalculate order totals and update statuses after pricing ---
if ($saved > 0) {
    // Get all orders for this cycle
    $cycle_orders = get_cycle_preorders($conn, $cycle_id);
    foreach ($cycle_orders as $co) {
        $po_id = (int)$co['id'];
        // Recalculate total_amount from line items × prices
        $recalc_sql = "SELECT COALESCE(SUM(pi.quantity * COALESCE(p.price, 0)), 0) AS calc_total
                        FROM po_preorder_items pi
                        LEFT JOIN po_prices p ON p.item_id = pi.item_id AND p.cycle_id = ?
                        WHERE pi.preorder_id = ?";
        $recalc_stmt = db_prepare_execute($conn, $recalc_sql, 'ii', array($cycle_id, $po_id));
        if ($recalc_stmt) {
            $recalc_row = db_fetch_one($recalc_stmt);
            mysqli_stmt_close($recalc_stmt);
            $new_total = $recalc_row ? (float)$recalc_row['calc_total'] : 0;

            // Check if ALL items in this order are priced
            $unpriced_sql = "SELECT COUNT(*) AS cnt FROM po_preorder_items pi
                             LEFT JOIN po_prices p ON p.item_id = pi.item_id AND p.cycle_id = ?
                             WHERE pi.preorder_id = ? AND p.id IS NULL";
            $unpriced_stmt = db_prepare_execute($conn, $unpriced_sql, 'ii', array($cycle_id, $po_id));
            $all_priced = true;
            if ($unpriced_stmt) {
                $unpriced_row = db_fetch_one($unpriced_stmt);
                mysqli_stmt_close($unpriced_stmt);
                if ($unpriced_row && (int)$unpriced_row['cnt'] > 0) {
                    $all_priced = false;
                }
            }

            // Populate per-line price snapshots (price_id, unit_price, line_total)
            $line_upd_sql = "UPDATE po_preorder_items pi
                             JOIN po_prices p ON p.item_id = pi.item_id AND p.cycle_id = ?
                             SET pi.price_id = p.id,
                                 pi.unit_price = p.price,
                                 pi.line_total = pi.quantity * p.price,
                                 pi.date_updated = NOW()
                             WHERE pi.preorder_id = ?";
            $line_upd_stmt = db_prepare_execute($conn, $line_upd_sql, 'ii', array($cycle_id, $po_id));
            if ($line_upd_stmt) { mysqli_stmt_close($line_upd_stmt); }

            // Update total_amount
            $upd_sql = "UPDATE po_preorders SET total_amount = ?, date_updated = NOW() WHERE id = ?";
            $upd_stmt = db_prepare_execute($conn, $upd_sql, 'di', array($new_total, $po_id));
            if ($upd_stmt) { mysqli_stmt_close($upd_stmt); }

            // If all items priced and order is still pending_pricing, move to 'priced'
            if ($all_priced && $co['status'] === 'pending_pricing') {
                update_preorder_status($conn, $po_id, 'priced');
            }

            // Recalculate employee balance
            recalculate_employee_balance($conn, (int)$co['employee_id']);
        }
    }
}

// --- Log activity ---
if ($saved > 0) {
    log_activity($conn, $user_id, get_current_user_name(),
        'Price Set', 'pricing',
        'Set ' . $saved . ' price(s) for cycle ' . $cycle['cycle_code'],
        $cycle_id, 'cycle');
}

// --- Flash message ---
$msg = $saved . ' price(s) saved successfully.';
if ($skipped > 0) {
    $msg .= ' ' . $skipped . ' skipped (empty or zero).';
}
if ($errors > 0) {
    $msg .= ' ' . $errors . ' failed.';
    set_flash('warning', $msg);
} else {
    set_flash('success', $msg);
}

header('Location: ' . $redirect);
exit;
