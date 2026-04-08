<?php
/**
 * My Orders — Employee order history list
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_employee();

require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';

$employee_id = get_current_employee_id();
$filter_status = isset($_GET['status']) ? trim($_GET['status']) : '';
$filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';

$table_params = table_get_params(
    array('order_code', 'cycle', 'items', 'total', 'status', 'date'),
    'date',
    'desc',
    10,
    array(10, 20, 50)
);

$orders = array();
$total_rows = 0;
$total_pages = 1;
if ($employee_id) {
    $result = get_employee_orders_paginated(
        $conn,
        $employee_id,
        array('status' => $filter_status, 'search' => $filter_search),
        $table_params['page'],
        $table_params['per_page'],
        $table_params['sort'],
        $table_params['dir']
    );
    $orders = $result['rows'];
    $total_rows = $result['total_rows'];
    $total_pages = $result['total_pages'];
    $table_params['page'] = $result['page'];
}

$query_base = array(
    'status' => $filter_status,
    'search' => $filter_search,
    'sort' => $table_params['sort'],
    'dir' => $table_params['dir'],
    'per_page' => $table_params['per_page']
);

$page_title   = 'My Orders';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'employee_orders';

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-list-alt me-2"></i>My Orders
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">My Orders</li>
</ol>

<!-- Orders Table -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-table me-1"></i> Order History</div>
        <span class="badge bg-secondary"><?php echo (int)$total_rows; ?> order(s)</span>
    </div>
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end mb-3">
            <div class="col-md-2">
                <label class="form-label small fw-bold">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="pending_pricing"<?php echo ($filter_status === 'pending_pricing') ? ' selected' : ''; ?>>Pending Pricing</option>
                    <option value="priced"<?php echo ($filter_status === 'priced') ? ' selected' : ''; ?>>Priced</option>
                    <option value="submitted"<?php echo ($filter_status === 'submitted') ? ' selected' : ''; ?>>Submitted</option>
                    <option value="delivered"<?php echo ($filter_status === 'delivered') ? ' selected' : ''; ?>>Delivered</option>
                    <option value="fulfilled"<?php echo ($filter_status === 'fulfilled') ? ' selected' : ''; ?>>Fulfilled</option>
                    <option value="closed"<?php echo ($filter_status === 'closed') ? ' selected' : ''; ?>>Closed</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Search</label>
                <input type="text" name="search" class="form-control form-control-sm" value="<?php echo esc($filter_search); ?>" placeholder="Order code or cycle">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Sort</label>
                <select name="sort" class="form-select form-select-sm">
                    <option value="date"<?php echo ($table_params['sort'] === 'date') ? ' selected' : ''; ?>>Date</option>
                    <option value="cycle"<?php echo ($table_params['sort'] === 'cycle') ? ' selected' : ''; ?>>Cycle</option>
                    <option value="total"<?php echo ($table_params['sort'] === 'total') ? ' selected' : ''; ?>>Total</option>
                    <option value="status"<?php echo ($table_params['sort'] === 'status') ? ' selected' : ''; ?>>Status</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Dir / Size</label>
                <div class="d-flex gap-1">
                    <select name="dir" class="form-select form-select-sm">
                        <option value="desc"<?php echo ($table_params['dir'] === 'desc') ? ' selected' : ''; ?>>Desc</option>
                        <option value="asc"<?php echo ($table_params['dir'] === 'asc') ? ' selected' : ''; ?>>Asc</option>
                    </select>
                    <select name="per_page" class="form-select form-select-sm">
                        <option value="10"<?php echo ($table_params['per_page'] === 10) ? ' selected' : ''; ?>>10</option>
                        <option value="20"<?php echo ($table_params['per_page'] === 20) ? ' selected' : ''; ?>>20</option>
                        <option value="50"<?php echo ($table_params['per_page'] === 50) ? ' selected' : ''; ?>>50</option>
                    </select>
                </div>
            </div>
            <div class="col-md-3 text-end">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-filter me-1"></i>Apply</button>
                <a href="my_orders.php" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>

        <?php if (empty($orders)): ?>
        <div class="text-center py-5">
            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
            <h5 class="text-muted">No Orders Yet</h5>
            <p class="text-muted">You haven't placed any pre-orders yet.</p>
            <a href="preorder_form.php" class="btn btn-primary">
                <i class="fas fa-plus me-1"></i> Create Pre-Order
            </a>
        </div>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table table-hover table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>Order Code</th>
                    <th>Cycle</th>
                    <th>Date Range</th>
                    <th>Items</th>
                    <th class="text-end">Total Amount</th>
                    <th>Status</th>
                    <th class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $o): ?>
                <tr>
                    <td><strong><?php echo esc($o['order_code']); ?></strong></td>
                    <td><?php echo esc($o['cycle_code']); ?></td>
                    <td><?php echo format_date($o['start_date']); ?> – <?php echo format_date($o['end_date']); ?></td>
                    <td><?php echo (int)$o['item_count']; ?> item(s)</td>
                    <td class="text-end">
                        <?php if ((float)$o['total_amount'] > 0): ?>
                            <?php echo format_peso($o['total_amount']); ?>
                        <?php else: ?>
                            <em class="text-muted">Awaiting price</em>
                        <?php endif; ?>
                    </td>
                    <td><?php echo status_badge($o['status']); ?></td>
                    <td class="text-center">
                        <a href="order_detail.php?id=<?php echo (int)$o['id']; ?>" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-eye"></i> View
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="My orders pagination" class="mt-3">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item<?php echo ($table_params['page'] <= 1) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="my_orders.php?<?php echo table_query_string($query_base, array('page' => $table_params['page'] - 1)); ?>">Previous</a>
                </li>
                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <li class="page-item<?php echo ($p === $table_params['page']) ? ' active' : ''; ?>">
                    <a class="page-link" href="my_orders.php?<?php echo table_query_string($query_base, array('page' => $p)); ?>"><?php echo $p; ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item<?php echo ($table_params['page'] >= $total_pages) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="my_orders.php?<?php echo table_query_string($query_base, array('page' => $table_params['page'] + 1)); ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
