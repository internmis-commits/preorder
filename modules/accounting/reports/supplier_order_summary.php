<?php
/**
 * Supplier Order Summary Report
 * Filters: cycle, employee, item
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';
require_accounting();

$page_title = 'Supplier Order Summary';
$current_role = get_current_user_type();
$current_user = get_current_user_name();
$active_page = 'acct_report_supplier_summary';

$all_cycles = get_all_cycles($conn);
$employees = get_all_employees($conn);
$items = get_active_items($conn);

$selected_cycle_id = isset($_GET['cycle_id']) ? (int)$_GET['cycle_id'] : 0;
$selected_employee_id = isset($_GET['employee_id']) ? (int)$_GET['employee_id'] : 0;
$selected_item_id = isset($_GET['item_id']) ? (int)$_GET['item_id'] : 0;
$search_text = isset($_GET['search']) ? trim($_GET['search']) : '';

$table_params = table_get_params(
    array('supplier', 'item', 'category', 'qty', 'srp', 'total', 'employees'),
    'supplier',
    'asc',
    20,
    array(10, 20, 50)
);

if ($selected_cycle_id <= 0) {
    $latest = get_latest_cycle($conn);
    if ($latest) {
        $selected_cycle_id = (int)$latest['id'];
    }
}

$query_base = array(
    'cycle_id' => $selected_cycle_id,
    'employee_id' => $selected_employee_id,
    'item_id' => $selected_item_id,
    'search' => $search_text,
    'sort' => $table_params['sort'],
    'dir' => $table_params['dir'],
    'per_page' => $table_params['per_page']
);

$rows = array();
$grand_qty = 0;
$grand_total = 0;
$total_rows = 0;
$total_pages = 1;
if ($selected_cycle_id > 0) {
    $sql_from = " FROM po_preorder_items poi
                  JOIN po_preorders po ON po.id = poi.preorder_id
                  JOIN po_items i ON i.id = poi.item_id
                  LEFT JOIN po_units u ON u.id = i.unit_id
                  LEFT JOIN po_categories c ON c.id = i.category_id
                  LEFT JOIN " . POS_DB . ".supplier s ON s.id = i.supplier_id
                  LEFT JOIN po_prices pp ON pp.item_id = i.id
                      AND pp.cycle_id = ?
                      AND pp.id = (
                          SELECT MAX(px.id)
                          FROM po_prices px
                          WHERE px.item_id = i.id AND px.cycle_id = ?
                      )
                  WHERE po.cycle_id = ?";

    $types = 'iii';
    $params = array($selected_cycle_id, $selected_cycle_id, $selected_cycle_id);

    if ($selected_employee_id > 0) {
        $sql_from .= " AND po.employee_id = ?";
        $types .= 'i';
        $params[] = $selected_employee_id;
    }

    if ($selected_item_id > 0) {
        $sql_from .= " AND i.id = ?";
        $types .= 'i';
        $params[] = $selected_item_id;
    }

    if ($search_text !== '') {
        $sql_from .= " AND (i.item_name LIKE ? OR c.category_name LIKE ? OR s.supplier_name LIKE ?)";
        $like = '%' . $search_text . '%';
        $types .= 'sss';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $group_by = " GROUP BY i.id, i.item_name, u.unit_abbr, c.category_name, s.supplier_name, pp.id, pp.srp, pp.price";

    $count_sql = "SELECT COUNT(*) AS cnt FROM (SELECT i.id" . $sql_from . $group_by . ") x";
    $count_stmt = db_prepare_execute($conn, $count_sql, $types, $params);
    if ($count_stmt !== false) {
        $count_row = db_fetch_one($count_stmt);
        mysqli_stmt_close($count_stmt);
        $total_rows = $count_row ? (int)$count_row['cnt'] : 0;
    }

    $sort_map = array(
        'supplier' => 'supplier_name',
        'item' => 'item_name',
        'category' => 'category_name',
        'qty' => 'total_qty',
        'srp' => 'latest_srp',
        'total' => 'total_amount',
        'employees' => 'employee_count'
    );
    $sort_col = isset($sort_map[$table_params['sort']]) ? $sort_map[$table_params['sort']] : 'supplier_name';
    $sort_dir = ($table_params['dir'] === 'desc') ? 'DESC' : 'ASC';

    $total_pages = ($table_params['per_page'] > 0) ? (int)ceil($total_rows / $table_params['per_page']) : 1;
    if ($total_pages < 1) {
        $total_pages = 1;
    }
    if ($table_params['page'] > $total_pages) {
        $table_params['page'] = $total_pages;
        $table_params['offset'] = ($table_params['page'] - 1) * $table_params['per_page'];
    }

    $sql = "SELECT i.id AS item_id, i.item_name, u.unit_abbr, c.category_name,
                   s.supplier_name,
                   SUM(COALESCE(poi.actual_quantity, poi.quantity)) AS total_qty,
                   COUNT(DISTINCT po.employee_id) AS employee_count,
                   COALESCE(pp.srp, pp.price, 0) AS latest_srp,
                   SUM(COALESCE(poi.actual_quantity, poi.quantity) * COALESCE(pp.srp, pp.price, 0)) AS total_amount" .
           $sql_from .
           $group_by .
           " ORDER BY " . $sort_col . " " . $sort_dir . " LIMIT ?, ?";

    $row_types = $types . 'ii';
    $row_params = $params;
    $row_params[] = (int)$table_params['offset'];
    $row_params[] = (int)$table_params['per_page'];

    $stmt = db_prepare_execute($conn, $sql, $row_types, $row_params);
    if ($stmt !== false) {
        $rows = db_fetch_all($stmt);
        mysqli_stmt_close($stmt);
    }

    foreach ($rows as $row) {
        $grand_qty += (float)$row['total_qty'];
        $grand_total += (float)$row['total_amount'];
    }
}

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<h1 class="mt-4"><i class="fas fa-truck-loading me-2"></i>Supplier Order Summary</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Supplier Order Summary</li>
</ol>

<div class="mb-3 text-end">
    <a href="supplier_preorder_pdf.php?cycle_id=<?php echo (int)$selected_cycle_id; ?>" class="btn btn-outline-danger btn-sm">
        <i class="fas fa-file-pdf me-1"></i> Generate Supplier PDF-Style Report
    </a>
</div>

<?php echo render_flash_messages(); ?>

<div class="card mb-4">
    <div class="card-header"><i class="fas fa-filter me-1"></i>Filters</div>
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-bold">Cycle</label>
                <select name="cycle_id" class="form-select form-select-sm">
                    <?php foreach ($all_cycles as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>"<?php echo ($selected_cycle_id === (int)$c['id']) ? ' selected' : ''; ?>>
                        <?php echo esc($c['cycle_code']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Employee</label>
                <select name="employee_id" class="form-select form-select-sm">
                    <option value="0">All Employees</option>
                    <?php foreach ($employees as $emp): ?>
                    <option value="<?php echo (int)$emp['id']; ?>"<?php echo ($selected_employee_id === (int)$emp['id']) ? ' selected' : ''; ?>>
                        <?php echo esc($emp['full_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Item</label>
                <select name="item_id" class="form-select form-select-sm">
                    <option value="0">All Items</option>
                    <?php foreach ($items as $it): ?>
                    <option value="<?php echo (int)$it['id']; ?>"<?php echo ($selected_item_id === (int)$it['id']) ? ' selected' : ''; ?>>
                        <?php echo esc($it['item_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Search</label>
                <input type="text" class="form-control form-control-sm" name="search" value="<?php echo esc($search_text); ?>" placeholder="Supplier/item/category">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Sort</label>
                <select class="form-select form-select-sm" name="sort">
                    <option value="supplier"<?php echo ($table_params['sort'] === 'supplier') ? ' selected' : ''; ?>>Supplier</option>
                    <option value="item"<?php echo ($table_params['sort'] === 'item') ? ' selected' : ''; ?>>Item</option>
                    <option value="qty"<?php echo ($table_params['sort'] === 'qty') ? ' selected' : ''; ?>>Qty</option>
                    <option value="total"<?php echo ($table_params['sort'] === 'total') ? ' selected' : ''; ?>>Total</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Dir / Size</label>
                <div class="d-flex gap-1">
                    <select class="form-select form-select-sm" name="dir">
                        <option value="asc"<?php echo ($table_params['dir'] === 'asc') ? ' selected' : ''; ?>>Asc</option>
                        <option value="desc"<?php echo ($table_params['dir'] === 'desc') ? ' selected' : ''; ?>>Desc</option>
                    </select>
                    <select class="form-select form-select-sm" name="per_page">
                        <option value="10"<?php echo ($table_params['per_page'] === 10) ? ' selected' : ''; ?>>10</option>
                        <option value="20"<?php echo ($table_params['per_page'] === 20) ? ' selected' : ''; ?>>20</option>
                        <option value="50"<?php echo ($table_params['per_page'] === 50) ? ' selected' : ''; ?>>50</option>
                    </select>
                </div>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-sync me-1"></i>Apply</button>
                <a href="supplier_order_summary.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-table me-1"></i>Results</div>
        <span class="badge bg-primary"><?php echo (int)$total_rows; ?> items</span>
    </div>
    <div class="card-body">
        <?php if (empty($rows)): ?>
        <p class="text-muted mb-0">No supplier summary data found for selected filters.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Supplier</th>
                        <th>Item</th>
                        <th>Category</th>
                        <th class="text-end">Qty</th>
                        <th>Unit</th>
                        <th class="text-end">Latest SRP</th>
                        <th class="text-end">Total</th>
                        <th class="text-center">Employees</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo esc($row['supplier_name'] ? $row['supplier_name'] : 'No Supplier'); ?></td>
                        <td class="fw-bold"><?php echo esc($row['item_name']); ?></td>
                        <td><?php echo esc($row['category_name']); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['total_qty'], 2); ?></td>
                        <td><?php echo esc($row['unit_abbr']); ?></td>
                        <td class="text-end"><?php echo format_peso($row['latest_srp']); ?></td>
                        <td class="text-end"><?php echo format_peso($row['total_amount']); ?></td>
                        <td class="text-center"><?php echo (int)$row['employee_count']; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <td colspan="3" class="text-end fw-bold">Grand Total</td>
                        <td class="text-end fw-bold"><?php echo number_format($grand_qty, 2); ?></td>
                        <td></td>
                        <td></td>
                        <td class="text-end fw-bold text-primary"><?php echo format_peso($grand_total); ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="Supplier summary pagination" class="mt-3">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item<?php echo ($table_params['page'] <= 1) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="supplier_order_summary.php?<?php echo table_query_string($query_base, array('page' => $table_params['page'] - 1)); ?>">Previous</a>
                </li>
                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <li class="page-item<?php echo ($p === $table_params['page']) ? ' active' : ''; ?>">
                    <a class="page-link" href="supplier_order_summary.php?<?php echo table_query_string($query_base, array('page' => $p)); ?>"><?php echo $p; ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item<?php echo ($table_params['page'] >= $total_pages) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="supplier_order_summary.php?<?php echo table_query_string($query_base, array('page' => $table_params['page'] + 1)); ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
