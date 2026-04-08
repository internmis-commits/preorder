<?php
/**
 * Process Item actions (Add, Edit, Toggle Status)
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: list.php');
    exit;
}

// CSRF validation
$csrf_token = isset($_POST['_csrf_token']) ? $_POST['_csrf_token'] : '';
if (!validate_csrf_token($csrf_token)) {
    set_flash('error', 'Invalid request token. Please try again.');
    header('Location: list.php');
    exit;
}

$action = isset($_POST['action']) ? $_POST['action'] : '';

switch ($action) {

    // ── ADD NEW ITEM ──────────────────────────────
    case 'add':
        $item_name   = isset($_POST['item_name'])   ? trim($_POST['item_name']) : '';
        $category_id = isset($_POST['category_id'])  ? (int)$_POST['category_id'] : 0;
        $unit_id     = isset($_POST['unit_id'])      ? (int)$_POST['unit_id'] : 0;
        $supplier_id = isset($_POST['supplier_id'])  ? (int)$_POST['supplier_id'] : 0;
        $description = isset($_POST['description'])  ? trim($_POST['description']) : '';

        if (empty($item_name) || $category_id <= 0 || $unit_id <= 0) {
            set_flash('error', 'Item name, category, and unit are required.');
            header('Location: list.php');
            exit;
        }

        $result = create_item($conn, array(
            'item_name'   => $item_name,
            'category_id' => $category_id,
            'unit_id'     => $unit_id,
            'supplier_id' => $supplier_id,
            'description' => $description,
            'created_by'  => get_current_user_id()
        ));

        if ($result['success']) {
            log_activity($conn, get_current_user_id(), get_current_user_name(),
                'Item Created', 'items',
                'Created item "' . $item_name . '"' . "\n"
                . 'Item Code: ' . $result['item_code'],
                $result['id'], 'po_items');
            set_flash('success', 'Item "' . $item_name . '" (' . $result['item_code'] . ') created successfully.');
        } else {
            set_flash('error', $result['message']);
        }
        break;

    // ── EDIT ITEM ─────────────────────────────────
    case 'edit':
        $item_id     = isset($_POST['item_id'])      ? (int)$_POST['item_id'] : 0;
        $item_name   = isset($_POST['item_name'])     ? trim($_POST['item_name']) : '';
        $category_id = isset($_POST['category_id'])   ? (int)$_POST['category_id'] : 0;
        $unit_id     = isset($_POST['unit_id'])        ? (int)$_POST['unit_id'] : 0;
        $supplier_id = isset($_POST['supplier_id'])    ? (int)$_POST['supplier_id'] : 0;
        $description = isset($_POST['description'])    ? trim($_POST['description']) : '';

        if ($item_id <= 0 || empty($item_name) || $category_id <= 0 || $unit_id <= 0) {
            set_flash('error', 'Invalid input for item update.');
            header('Location: list.php');
            exit;
        }

        $existing_item = get_item_by_id($conn, $item_id);
        if (!$existing_item) {
            set_flash('error', 'Item not found.');
            header('Location: list.php');
            exit;
        }

        $ok = update_item($conn, $item_id, array(
            'item_name'   => $item_name,
            'category_id' => $category_id,
            'unit_id'     => $unit_id,
            'supplier_id' => $supplier_id,
            'description' => $description
        ));

        if ($ok) {
            $change_lines = array();

            if ((string)$existing_item['item_name'] !== $item_name) {
                $change_lines[] = 'Item Name: ' . audit_format_value($existing_item['item_name']) . ' -> ' . audit_format_value($item_name);
            }

            if ((int)$existing_item['category_id'] !== $category_id) {
                $old_category = !empty($existing_item['category_name']) ? $existing_item['category_name'] : ('Category #' . (int)$existing_item['category_id']);
                $new_category = 'Category #' . $category_id;
                $categories = get_active_categories($conn);
                foreach ($categories as $cat_row) {
                    if ((int)$cat_row['id'] === $category_id) {
                        $new_category = $cat_row['category_name'];
                        break;
                    }
                }
                $change_lines[] = 'Category: ' . audit_format_value($old_category) . ' -> ' . audit_format_value($new_category);
            }

            if ((int)$existing_item['unit_id'] !== $unit_id) {
                $old_unit = !empty($existing_item['unit_abbr']) ? $existing_item['unit_abbr'] : ('Unit #' . (int)$existing_item['unit_id']);
                $new_unit = 'Unit #' . $unit_id;
                $units = get_active_units($conn);
                foreach ($units as $unit_row) {
                    if ((int)$unit_row['id'] === $unit_id) {
                        $new_unit = !empty($unit_row['unit_abbr']) ? $unit_row['unit_abbr'] : $unit_row['unit_name'];
                        break;
                    }
                }
                $change_lines[] = 'Unit: ' . audit_format_value($old_unit) . ' -> ' . audit_format_value($new_unit);
            }

            $old_supplier_id = !empty($existing_item['supplier_id']) ? (int)$existing_item['supplier_id'] : 0;
            if ($old_supplier_id !== $supplier_id) {
                $old_supplier = !empty($existing_item['supplier_name']) ? $existing_item['supplier_name'] : (($old_supplier_id > 0) ? ('Supplier #' . $old_supplier_id) : 'None');
                $new_supplier = 'None';
                if ($supplier_id > 0) {
                    $new_supplier = 'Supplier #' . $supplier_id;
                    $suppliers = get_all_suppliers($conn);
                    foreach ($suppliers as $supplier_row) {
                        if ((int)$supplier_row['id'] === $supplier_id) {
                            $new_supplier = $supplier_row['supplier_name'];
                            break;
                        }
                    }
                }
                $change_lines[] = 'Supplier: ' . audit_format_value($old_supplier) . ' -> ' . audit_format_value($new_supplier);
            }

            if (trim((string)$existing_item['description']) !== $description) {
                $change_lines[] = 'Description: ' . audit_format_value(trim((string)$existing_item['description'])) . ' -> ' . audit_format_value($description);
            }

            if (!empty($change_lines)) {
                log_activity($conn, get_current_user_id(), get_current_user_name(),
                    'Item Updated', 'items',
                    'Updated item "' . $item_name . '"' . "\n" . implode("\n", $change_lines),
                    $item_id, 'po_items');
            }
            set_flash('success', 'Item "' . $item_name . '" updated successfully.');
        } else {
            set_flash('error', 'Failed to update item.');
        }
        break;

    // ── TOGGLE STATUS ─────────────────────────────
    case 'toggle':
        $item_id    = isset($_POST['item_id'])    ? (int)$_POST['item_id'] : 0;
        $new_status = isset($_POST['new_status']) ? (int)$_POST['new_status'] : 0;

        if ($item_id <= 0) {
            set_flash('error', 'Invalid item ID.');
            header('Location: list.php');
            exit;
        }

        $existing_item = get_item_by_id($conn, $item_id);
        if (!$existing_item) {
            set_flash('error', 'Item not found.');
            header('Location: list.php');
            exit;
        }

        $ok = toggle_item_status($conn, $item_id, $new_status);
        $action_name = $new_status == 1 ? 'activated' : 'deactivated';

        if ($ok) {
            $old_status_text = ((int)$existing_item['status'] === 1) ? 'Active' : 'Inactive';
            $new_status_text = ($new_status === 1) ? 'Active' : 'Inactive';
            if ($old_status_text !== $new_status_text) {
                log_activity($conn, get_current_user_id(), get_current_user_name(),
                    'Item Status Updated', 'items',
                    'Item status changed for "' . $existing_item['item_name'] . '"' . "\n"
                    . 'Status: ' . $old_status_text . ' -> ' . $new_status_text,
                    $item_id, 'po_items');
            }
            set_flash('success', 'Item ' . $action_name . ' successfully.');
        } else {
            set_flash('error', 'Failed to toggle item status.');
        }
        break;

    default:
        set_flash('error', 'Unknown action.');
        break;
}

header('Location: list.php');
exit;
