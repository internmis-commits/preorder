<?php
/**
 * Paid vs Unpaid Employees Report
 * Filters: cycle, employee, item
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';
require_accounting();

$page_title = 'Paid vs Unpaid Employees';
$current_role = get_current_user_type();
$current_user = get_current_user_name();
$active_page = 'acct_report_paid_unpaid';

$all_cycles = get_all_cycles($conn);
$employees = get_all_employees($conn);
$items = get_active_items($conn);

$selected_cycle_id = isset($_GET['cycle_id']) ? (int)$_GET['cycle_id'] : 0;
$selected_employee_id = isset($_GET['employee_id']) ? (int)$_GET['employee_id'] : 0;
$selected_item_id = isset($_GET['item_id']) ? (int)$_GET['item_id'] : 0;
$selected_payment_filter = isset($_GET['payment_filter']) ? trim($_GET['payment_filter']) : '';
$search_text = isset($_GET['search']) ? trim($_GET['search']) : '';

$table_params = table_get_params(
    array('employee', 'total_ordered', 'total_paid', 'outstanding'),
    'outstanding',
    'desc',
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
    'payment_filter' => $selected_payment_filter,
    'search' => $search_text,
    'sort' => $table_params['sort'],
    'dir' => $table_params['dir'],
    'per_page' => $table_params['per_page']
);

$rows = array();
$paid_count = 0;
$unpaid_count = 0;
$total_rows = 0;
$total_pages = 1;
if ($selected_cycle_id > 0) {
    $sql_from = " FROM po_preorders po
            JOIN " . POS_DB . ".employees e ON e.id = po.employee_id
            LEFT JOIN po_payments pay ON pay.preorder_id = po.id
            WHERE po.cycle_id = ?";

    $types = 'i';
    $params = array($selected_cycle_id);

    if ($selected_employee_id > 0) {
        $sql_from .= " AND po.employee_id = ?";
        $types .= 'i';
        $params[] = $selected_employee_id;
    }

    if ($selected_item_id > 0) {
        $sql_from .= " AND EXISTS (
                    SELECT 1 FROM po_preorder_items poi
                    WHERE poi.preorder_id = po.id AND poi.item_id = ?
                  )";
        $types .= 'i';
        $params[] = $selected_item_id;
    }

    if ($search_text !== '') {
        $sql_from .= " AND (e.full_name LIKE ? OR e.employee_id LIKE ?)";
        $like = '%' . $search_text . '%';
        $types .= 'ss';
        $params[] = $like;
        $params[] = $like;
    }

    $group_by = " GROUP BY po.employee_id, e.full_name, e.employee_id";

    $having = '';
    if ($selected_payment_filter === 'paid') {
        $having = ' HAVING outstanding <= 0.01';
    } elseif ($selected_payment_filter === 'unpaid') {
        $having = ' HAVING outstanding > 0.01';
    }

    // Build count from the same grouped dataset to keep pagination accurate.
    $count_select = "SELECT po.employee_id,
                           SUM(po.total_amount) AS total_ordered,
                           COALESCE(SUM(pay.amount), 0) AS total_paid,
                           SUM(po.total_amount) - COALESCE(SUM(pay.amount), 0) AS outstanding";
    $count_stmt = db_prepare_execute($conn, "SELECT COUNT(*) AS cnt FROM (" . $count_select . $sql_from . $group_by . $having . ") t", $types, $params);
    if ($count_stmt !== false) {
        $count_row = db_fetch_one($count_stmt);
        mysqli_stmt_close($count_stmt);
        $total_rows = $count_row ? (int)$count_row['cnt'] : 0;
    }

    $sort_map = array(
        'employee' => 'full_name',
        'total_ordered' => 'total_ordered',
        'total_paid' => 'total_paid',
        'outstanding' => 'outstanding'
    );
    $sort_col = isset($sort_map[$table_params['sort']]) ? $sort_map[$table_params['sort']] : 'outstanding';
    $sort_dir = ($table_params['dir'] === 'asc') ? 'ASC' : 'DESC';

    $total_pages = ($table_params['per_page'] > 0) ? (int)ceil($total_rows / $table_params['per_page']) : 1;
    if ($total_pages < 1) {
        $total_pages = 1;
    }
    if ($table_params['page'] > $total_pages) {
        $table_params['page'] = $total_pages;
        $table_params['offset'] = ($table_params['page'] - 1) * $table_params['per_page'];
    }

    $sql = "SELECT po.employee_id,
                   e.full_name,
                   e.employee_id AS emp_number,
                   SUM(po.total_amount) AS total_ordered,
                   COALESCE(SUM(pay.amount), 0) AS total_paid,
                   SUM(po.total_amount) - COALESCE(SUM(pay.amount), 0) AS outstanding,
                   MAX(po.date_created) AS last_order_date" .
            $sql_from .
            $group_by .
            $having .
            " ORDER BY " . $sort_col . " " . $sort_dir . ", full_name ASC LIMIT ?, ?";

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
        if ((float)$row['outstanding'] > 0.01) {
            $unpaid_count++;
        } else {
            $paid_count++;
        }
    }
}

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<h1 class="mt-4"><i class="fas fa-balance-scale me-2"></i>Paid vs Unpaid Employees</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Paid vs Unpaid Employees</li>
</ol>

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
                <label class="form-label small fw-bold">Filter</label>
                <select name="payment_filter" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="paid"<?php echo ($selected_payment_filter === 'paid') ? ' selected' : ''; ?>>Paid only</option>
                    <option value="unpaid"<?php echo ($selected_payment_filter === 'unpaid') ? ' selected' : ''; ?>>Unpaid only</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Search</label>
                <input type="text" class="form-control form-control-sm" name="search" value="<?php echo esc($search_text); ?>" placeholder="Employee">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Sort</label>
                <select class="form-select form-select-sm" name="sort">
                    <option value="outstanding"<?php echo ($table_params['sort'] === 'outstanding') ? ' selected' : ''; ?>>Outstanding</option>
                    <option value="employee"<?php echo ($table_params['sort'] === 'employee') ? ' selected' : ''; ?>>Employee</option>
                    <option value="total_ordered"<?php echo ($table_params['sort'] === 'total_ordered') ? ' selected' : ''; ?>>Total Ordered</option>
                    <option value="total_paid"<?php echo ($table_params['sort'] === 'total_paid') ? ' selected' : ''; ?>>Total Paid</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Dir / Size</label>
                <div class="d-flex gap-1">
                    <select class="form-select form-select-sm" name="dir">
                        <option value="desc"<?php echo ($table_params['dir'] === 'desc') ? ' selected' : ''; ?>>Desc</option>
                        <option value="asc"<?php echo ($table_params['dir'] === 'asc') ? ' selected' : ''; ?>>Asc</option>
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
                <a href="paid_unpaid_employees.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row mb-4">
    <div class="col-md-6">
        <div class="card bg-success text-white">
            <div class="card-body">
                <div class="small">Paid / Clear Employees</div>
                <div class="fs-4 fw-bold"><?php echo $paid_count; ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card bg-danger text-white">
            <div class="card-body">
                <div class="small">Unpaid Employees</div>
                <div class="fs-4 fw-bold"><?php echo $unpaid_count; ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-table me-1"></i>Results</div>
        <span class="badge bg-primary"><?php echo (int)$total_rows; ?> employee(s)</span>
    </div>
    <div class="card-body">
        <?php if (empty($rows)): ?>
        <p class="text-muted mb-0">No employee records found for selected filters.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Employee</th>
                        <th class="text-end">Total Ordered</th>
                        <th class="text-end">Total Paid</th>
                        <th class="text-end">Outstanding</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo esc($row['full_name']); ?></td>
                        <td class="text-end"><?php echo format_peso($row['total_ordered']); ?></td>
                        <td class="text-end"><?php echo format_peso($row['total_paid']); ?></td>
                        <td class="text-end"><?php echo format_peso($row['outstanding']); ?></td>
                        <td>
                            <?php if ((float)$row['outstanding'] > 0.01): ?>
                            <span class="badge bg-danger">Unpaid</span>
                            <?php else: ?>
                            <span class="badge bg-success">Paid</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="Paid/unpaid pagination" class="mt-3">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item<?php echo ($table_params['page'] <= 1) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="paid_unpaid_employees.php?<?php echo table_query_string($query_base, array('page' => $table_params['page'] - 1)); ?>">Previous</a>
                </li>
                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <li class="page-item<?php echo ($p === $table_params['page']) ? ' active' : ''; ?>">
                    <a class="page-link" href="paid_unpaid_employees.php?<?php echo table_query_string($query_base, array('page' => $p)); ?>"><?php echo $p; ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item<?php echo ($table_params['page'] >= $total_pages) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="paid_unpaid_employees.php?<?php echo table_query_string($query_base, array('page' => $table_params['page'] + 1)); ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
