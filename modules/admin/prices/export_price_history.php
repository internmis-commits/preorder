<?php
/**
 * Price History Excel Export
 * Supports per-item and global export.
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_accounting();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

$scope = isset($_GET['scope']) ? trim($_GET['scope']) : 'item';
$item_id = isset($_GET['item_id']) ? (int)$_GET['item_id'] : 0;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
if ($limit <= 0 || $limit > 200) {
    $limit = 20;
}

function export_excel_headers($filename) {
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo "\xEF\xBB\xBF";
}

function export_cell($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if ($scope === 'global') {
    $rows = get_all_price_history($conn);
    export_excel_headers('price_history_all_' . date('Ymd_His') . '.xls');
    echo '<table border="1">';
    echo '<tr>'
        . '<th>Item Code</th>'
        . '<th>Item Name</th>'
        . '<th>Cycle</th>'
        . '<th>Cycle Start</th>'
        . '<th>Price</th>'
        . '<th>Date Set</th>'
        . '<th>Set By</th>'
        . '</tr>';
    foreach ($rows as $row) {
        echo '<tr>'
            . '<td>' . export_cell($row['item_code']) . '</td>'
            . '<td>' . export_cell($row['item_name']) . '</td>'
            . '<td>' . export_cell($row['cycle_code']) . '</td>'
            . '<td>' . export_cell($row['start_date']) . '</td>'
            . '<td>' . export_cell(number_format((float)$row['price'], 2, '.', '')) . '</td>'
            . '<td>' . export_cell($row['date_set']) . '</td>'
            . '<td>' . export_cell(!empty($row['set_by_name']) ? $row['set_by_name'] : '—') . '</td>'
            . '</tr>';
    }
    echo '</table>';
    exit;
}

if ($item_id <= 0) {
    header('Location: price_history.php');
    exit;
}

$item = get_item_by_id($conn, $item_id);
if (!$item) {
    header('Location: price_history.php');
    exit;
}

$rows = get_item_price_history($conn, $item_id, $limit);
export_excel_headers('price_history_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $item['item_code']) . '_' . date('Ymd_His') . '.xls');
echo '<table border="1">';
echo '<tr>'
    . '<th>Cycle</th>'
    . '<th>Cycle Start</th>'
    . '<th>Price</th>'
    . '<th>Date Set</th>'
    . '<th>Set By</th>'
    . '</tr>';
foreach ($rows as $row) {
    echo '<tr>'
        . '<td>' . export_cell($row['cycle_code']) . '</td>'
        . '<td>' . export_cell($row['start_date']) . '</td>'
        . '<td>' . export_cell(number_format((float)$row['price'], 2, '.', '')) . '</td>'
        . '<td>' . export_cell($row['date_set']) . '</td>'
        . '<td>' . export_cell(!empty($row['set_by_name']) ? $row['set_by_name'] : '—') . '</td>'
        . '</tr>';
}
echo '</table>';
exit;