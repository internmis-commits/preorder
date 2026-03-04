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

$action = isset($_POST['action']) ? $_POST['action'] : '';

switch ($action) {

    // ── ADD NEW ITEM ──────────────────────────────
    case 'add':
        $item_name   = isset($_POST['item_name'])   ? trim($_POST['item_name']) : '';
        $category_id = isset($_POST['category_id'])  ? (int)$_POST['category_id'] : 0;
        $unit_id     = isset($_POST['unit_id'])      ? (int)$_POST['unit_id'] : 0;
        $supplier_id = isset($_POST['supplier_id'])  ? $_POST['supplier_id'] : '';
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
                'Create', 'items',
                'Created item ' . $result['item_code'] . ': ' . $item_name,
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
        $supplier_id = isset($_POST['supplier_id'])    ? $_POST['supplier_id'] : '';
        $description = isset($_POST['description'])    ? trim($_POST['description']) : '';

        if ($item_id <= 0 || empty($item_name) || $category_id <= 0 || $unit_id <= 0) {
            set_flash('error', 'Invalid input for item update.');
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
            log_activity($conn, get_current_user_id(), get_current_user_name(),
                'Update', 'items',
                'Updated item #' . $item_id . ': ' . $item_name,
                $item_id, 'po_items');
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

        $ok = toggle_item_status($conn, $item_id, $new_status);
        $action_name = $new_status == 1 ? 'activated' : 'deactivated';

        if ($ok) {
            log_activity($conn, get_current_user_id(), get_current_user_name(),
                'Update', 'items',
                ucfirst($action_name) . ' item #' . $item_id,
                $item_id, 'po_items');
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
