<?php
/**
 * All Orders — Admin view of all pre-orders
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin_or_accounting();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// --- Filters from GET ---
$filter_cycle  = isset($_GET['cycle_id']) ? (int)$_GET['cycle_id'] : 0;
$filter_status = isset($_GET['status'])   ? $_GET['status'] : '';
$filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';

$table_params = table_get_params(
    array('order_code', 'employee', 'cycle', 'items', 'total', 'status', 'date'),
    'date',
    'desc',
    20,
    array(10, 20, 50)
);

$query_base = array(
    'cycle_id' => $filter_cycle,
    'status' => $filter_status,
    'search' => $filter_search,
    'sort' => $table_params['sort'],
    'dir' => $table_params['dir'],
    'per_page' => $table_params['per_page']
);

// --- Fetch data ---
$all_cycles = get_all_cycles($conn);
$orders_result = get_cycle_preorders_paginated(
    $conn,
    array('cycle_id' => $filter_cycle, 'status' => $filter_status, 'search' => $filter_search),
    $table_params['page'],
    $table_params['per_page'],
    $table_params['sort'],
    $table_params['dir']
);

$orders = $orders_result['rows'];
$total_rows = $orders_result['total_rows'];
$total_pages = $orders_result['total_pages'];
$table_params['page'] = $orders_result['page'];

$page_title   = 'All Orders';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = ($current_role === ROLE_ACCOUNTING) ? 'acct_orders' : 'admin_orders';

$dashboard_link = ($current_role === ROLE_ACCOUNTING)
    ? '../../accounting/dashboard.php'
    : '../dashboard.php';

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-clipboard-list me-2"></i>All Orders
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="<?php echo $dashboard_link; ?>">Dashboard</a></li>
    <li class="breadcrumb-item active">All Orders</li>
</ol>

<!-- Filters -->
<div class="card mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-bold">Cycle</label>
                <select class="form-select form-select-sm" name="cycle_id">
                    <option value="0">All Cycles</option>
                    <?php foreach ($all_cycles as $cy): ?>
                    <option value="<?php echo (int)$cy['id']; ?>"
                        <?php if ($filter_cycle == (int)$cy['id']) echo 'selected'; ?>>
                        <?php echo esc($cy['cycle_code']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Status</label>
                <select class="form-select form-select-sm" name="status">
                    <option value="">All Statuses</option>
                    <?php
                    $status_options = array(
                        'pending_pricing' => 'Pending Pricing',
                        'priced'          => 'Priced',
                        'submitted'       => 'Submitted',
                        'delivered'       => 'Delivered',
                        'fulfilled'       => 'Fulfilled',
                        'unpaid'          => 'Unpaid',
                        'closed'          => 'Closed'
                    );
                    foreach ($status_options as $key => $label): ?>
                    <option value="<?php echo $key; ?>"
                        <?php if ($filter_status === $key) echo 'selected'; ?>>
                        <?php echo $label; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Search</label>
                <input type="text" name="search" class="form-control form-control-sm" value="<?php echo esc($filter_search); ?>" placeholder="Order/employee">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Sort</label>
                <select class="form-select form-select-sm" name="sort">
                    <option value="date"<?php echo ($table_params['sort'] === 'date') ? ' selected' : ''; ?>>Date</option>
                    <option value="employee"<?php echo ($table_params['sort'] === 'employee') ? ' selected' : ''; ?>>Employee</option>
                    <option value="total"<?php echo ($table_params['sort'] === 'total') ? ' selected' : ''; ?>>Total</option>
                    <option value="status"<?php echo ($table_params['sort'] === 'status') ? ' selected' : ''; ?>>Status</option>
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
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-filter me-1"></i> Filter
                </button>
                <a href="list.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Orders Table -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-table me-1"></i> Pre-Orders</div>
        <span class="badge bg-secondary"><?php echo (int)$total_rows; ?> orders</span>
    </div>
    <div class="card-body">
        <?php if (empty($orders)): ?>
        <div class="text-center py-4 text-muted">
            <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
            <p>No orders found<?php echo ($filter_cycle || $filter_status) ? ' matching your filters' : ''; ?>.</p>
            <?php if (empty($all_cycles)): ?>
            <p><a href="../cycles/list.php" class="btn btn-sm btn-primary">Create a cycle first</a></p>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table table-hover table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>Order Code</th>
                    <th>Employee</th>
                    <th>Cycle</th>
                    <th class="text-center">Items</th>
                    <th class="text-end">Total</th>
                    <th>Status</th>
                    <th>Date Ordered</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $o): ?>
                <tr>
                    <td><strong><?php echo esc($o['order_code']); ?></strong></td>
                    <td><?php echo esc($o['employee_name']); ?></td>
                    <td><?php echo esc($o['cycle_code']); ?></td>
                    <td class="text-center"><?php echo (int)$o['item_count']; ?></td>
                    <td class="text-end">
                        <?php echo $o['total_amount'] > 0 ? format_peso($o['total_amount']) : '<em class="text-muted">Unpriced</em>'; ?>
                    </td>
                    <td><?php echo status_badge($o['status']); ?></td>
                    <td><?php echo format_date($o['date_created']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="Orders pagination" class="mt-3">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item<?php echo ($table_params['page'] <= 1) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="list.php?<?php echo table_query_string($query_base, array('page' => $table_params['page'] - 1)); ?>">Previous</a>
                </li>
                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <li class="page-item<?php echo ($p === $table_params['page']) ? ' active' : ''; ?>">
                    <a class="page-link" href="list.php?<?php echo table_query_string($query_base, array('page' => $p)); ?>"><?php echo $p; ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item<?php echo ($table_params['page'] >= $total_pages) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="list.php?<?php echo table_query_string($query_base, array('page' => $table_params['page'] + 1)); ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
