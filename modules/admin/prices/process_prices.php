<?php
/**
 * Process Prices — Handle batch price assignment for a cycle
 * Receives POST from set_prices.php
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_accounting();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

$redirect = 'set_prices.php';

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

// CSRF validation
$csrf_token = isset($_POST['_csrf_token']) ? $_POST['_csrf_token'] : '';
if (!validate_csrf_token($csrf_token)) {
    set_flash('error', 'Invalid request token. Please try again.');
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

$cycle_guard = validate_cycle_writable($conn, $cycle_id, 'Pricing update');
if (!$cycle_guard['success']) {
    set_flash('error', $cycle_guard['message']);
    header('Location: ' . $redirect);
    exit;
}

// --- Get prices array ---
$prices = isset($_POST['prices']) ? $_POST['prices'] : array();
$supplier_prices = isset($_POST['supplier_prices']) ? $_POST['supplier_prices'] : array();
$markups = isset($_POST['markups']) ? $_POST['markups'] : array();
$global_markup_raw = isset($_POST['global_markup']) ? trim($_POST['global_markup']) : '';
$global_markup = ($global_markup_raw === '') ? 0 : (float)$global_markup_raw;

$submitted_item_ids = array();
if (is_array($prices)) {
    $submitted_item_ids = array_merge($submitted_item_ids, array_keys($prices));
}
if (is_array($supplier_prices)) {
    $submitted_item_ids = array_merge($submitted_item_ids, array_keys($supplier_prices));
}
if (is_array($markups)) {
    $submitted_item_ids = array_merge($submitted_item_ids, array_keys($markups));
}
$submitted_item_ids = array_unique($submitted_item_ids);

if (empty($submitted_item_ids)) {
    set_flash('error', 'No prices submitted.');
    header('Location: ' . $redirect);
    exit;
}

// --- Process each price ---
$user_id   = get_current_user_id();
$saved   = 0;
$skipped = 0;
$errors  = 0;

foreach ($submitted_item_ids as $item_id) {
    $item_id = (int)$item_id;
    $legacy_price_value = isset($prices[$item_id]) ? trim($prices[$item_id]) : '';
    $supplier_price_value = isset($supplier_prices[$item_id]) ? trim($supplier_prices[$item_id]) : $legacy_price_value;
    $markup_value = isset($markups[$item_id]) ? trim($markups[$item_id]) : '';

    if ($supplier_price_value === '' || $supplier_price_value === null) {
        $skipped++;
        continue;
    }

    $supplier_price_float = (float)$supplier_price_value;
    $markup_float = ($markup_value === '' || $markup_value === null) ? $global_markup : (float)$markup_value;
    $srp_float = $supplier_price_float + $markup_float;

    $old_price_row = get_item_price($conn, $item_id, $cycle_id);
    $old_supplier_price = $old_price_row
        ? (float)(isset($old_price_row['supplier_price']) && $old_price_row['supplier_price'] !== null ? $old_price_row['supplier_price'] : $old_price_row['price'])
        : null;
    $old_markup = $old_price_row && isset($old_price_row['markup']) ? (float)$old_price_row['markup'] : 0;
    $old_srp = $old_price_row
        ? (float)(isset($old_price_row['srp']) && $old_price_row['srp'] !== null ? $old_price_row['srp'] : $old_price_row['price'])
        : null;

    // Skip invalid values
    if ($supplier_price_float <= 0 || $markup_float < 0 || $srp_float <= 0) {
        $skipped++;
        continue;
    }

    // Skip unchanged prices to avoid unnecessary writes and noisy audit logs
    if ($old_srp !== null
            && abs($old_supplier_price - $supplier_price_float) < 0.00001
            && abs($old_markup - $markup_float) < 0.00001
            && abs($old_srp - $srp_float) < 0.00001) {
        $skipped++;
        continue;
    }

    $data = array(
        'item_id'        => $item_id,
        'cycle_id'       => $cycle_id,
        'supplier_price' => $supplier_price_float,
        'markup'         => $markup_float,
        'srp'            => $srp_float,
        'price'          => $srp_float,
        'set_by'         => $user_id
    );

    $result = set_item_price($conn, $data);
    if ($result) {
        $saved++;

        $item_info = get_item_by_id($conn, $item_id);
        $item_name = $item_info ? $item_info['item_name'] : ('Item #' . $item_id);
        $old_supplier_text = ($old_supplier_price !== null) ? audit_format_number($old_supplier_price, 2) : 'N/A';
        $old_markup_text = audit_format_number($old_markup, 2);
        $old_srp_text = ($old_srp !== null) ? audit_format_number($old_srp, 2) : 'N/A';
        $new_supplier_text = audit_format_number($supplier_price_float, 2);
        $new_markup_text = audit_format_number($markup_float, 2);
        $new_srp_text = audit_format_number($srp_float, 2);
        $description_lines = array(
            'Updated price for item "' . $item_name . '"',
            'Old Supplier Price: ' . $old_supplier_text,
            'Old Markup: ' . $old_markup_text,
            'Old SRP: ' . $old_srp_text,
            'New Supplier Price: ' . $new_supplier_text,
            'New Markup: ' . $new_markup_text,
            'New SRP: ' . $new_srp_text
        );

        if ($old_srp !== null) {
            $delta_line = audit_numeric_change_label($old_srp, $srp_float, 2);
            if ($delta_line !== '') {
                $description_lines[] = $delta_line;
            }
        }

        $price_context = array('cycle_id' => $cycle_id);
        if ($old_srp !== null) {
            $price_context['difference'] = (float)$srp_float - (float)$old_srp;
        }

        log_activity(
            $conn,
            $user_id,
            get_current_user_name(),
            'Price Updated',
            'pricing',
            implode("\n", $description_lines),
            $item_id,
            'po_items',
            array('supplier_price' => $old_supplier_price, 'markup' => $old_markup, 'srp' => $old_srp),
            array('supplier_price' => $supplier_price_float, 'markup' => $markup_float, 'srp' => $srp_float),
            $price_context
        );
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
        $recalc_sql = "SELECT COALESCE(SUM(pi.quantity * COALESCE(p.srp, p.price, 0)), 0) AS calc_total
                        FROM po_preorder_items pi
                        LEFT JOIN po_prices p ON p.item_id = pi.item_id
                             AND p.cycle_id = ?
                             AND p.id = (
                                 SELECT MAX(px.id) FROM po_prices px
                                 WHERE px.item_id = pi.item_id AND px.cycle_id = ?
                             )
                        WHERE pi.preorder_id = ?";
        $recalc_stmt = db_prepare_execute($conn, $recalc_sql, 'iii', array($cycle_id, $cycle_id, $po_id));
        if ($recalc_stmt) {
            $recalc_row = db_fetch_one($recalc_stmt);
            mysqli_stmt_close($recalc_stmt);
            $new_total = $recalc_row ? (float)$recalc_row['calc_total'] : 0;

            // Check if ALL items in this order are priced
            $unpriced_sql = "SELECT COUNT(*) AS cnt FROM po_preorder_items pi
                             LEFT JOIN po_prices p ON p.item_id = pi.item_id
                                  AND p.cycle_id = ?
                                  AND p.id = (
                                      SELECT MAX(px.id) FROM po_prices px
                                      WHERE px.item_id = pi.item_id AND px.cycle_id = ?
                                  )
                             WHERE pi.preorder_id = ? AND p.id IS NULL";
            $unpriced_stmt = db_prepare_execute($conn, $unpriced_sql, 'iii', array($cycle_id, $cycle_id, $po_id));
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
                             JOIN po_prices p ON p.item_id = pi.item_id
                                  AND p.cycle_id = ?
                                  AND p.id = (
                                      SELECT MAX(px.id) FROM po_prices px
                                      WHERE px.item_id = pi.item_id AND px.cycle_id = ?
                                  )
                                     SET pi.price_id = p.id,
                                         pi.unit_price = COALESCE(p.srp, p.price),
                                         pi.line_total = pi.quantity * COALESCE(p.srp, p.price),
                                 pi.date_updated = NOW()
                             WHERE pi.preorder_id = ?";
            $line_upd_stmt = db_prepare_execute($conn, $line_upd_sql, 'iii', array($cycle_id, $cycle_id, $po_id));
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

// --- Log summary activity ---
if ($saved > 0) {
    log_activity($conn, $user_id, get_current_user_name(),
    'Pricing Batch Updated', 'pricing',
    'Pricing batch saved for cycle ' . $cycle['cycle_code'] . "\nChanged Rows: " . $saved,
        $cycle_id, 'cycle',
        array('saved' => 0),
        array('saved' => $saved),
        array('skipped' => $skipped, 'errors' => $errors));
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
