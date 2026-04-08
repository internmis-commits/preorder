<?php
/**
 * Delivery Queue — Record and finalize supplier deliveries
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';
require_accounting();

// --- Access Check ---
$current_user = get_current_user_name();
$current_role = get_current_user_type();
$active_page  = 'accounting_deliveries';

// --- Data ---
$cycle = get_latest_cycle($conn);
$cycle_id = $cycle ? (int)$cycle['id'] : 0;

$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$table_params = table_get_params(
    array('date_updated', 'employee', 'items', 'status', 'order_code'),
    'date_updated',
    'desc',
    20,
    array(10, 20, 50)
);

$query_base = array(
    'status' => $status_filter,
    'sort' => $table_params['sort'],
    'dir' => $table_params['dir'],
    'per_page' => $table_params['per_page']
);

$total_rows = $cycle_id ? get_delivery_queue_count($conn, $cycle_id, $status_filter) : 0;
$total_pages = ($table_params['per_page'] > 0) ? (int)ceil($total_rows / $table_params['per_page']) : 1;
if ($total_pages < 1) {
    $total_pages = 1;
}
if ($table_params['page'] > $total_pages) {
    $table_params['page'] = $total_pages;
    $table_params['offset'] = ($table_params['page'] - 1) * $table_params['per_page'];
}

$queue = $cycle_id
    ? get_delivery_queue_paginated(
        $conn,
        $cycle_id,
        $status_filter,
        $table_params['sort'],
        $table_params['dir'],
        $table_params['offset'],
        $table_params['per_page']
    )
    : array();

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<h1 class="mt-4">
    <i class="fas fa-dolly me-2"></i>Delivery Queue
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Deliveries</li>
</ol>

<?php echo render_flash_messages(); ?>

<?php if (!$cycle): ?>
<div class="alert alert-info">
    <i class="fas fa-info-circle me-1"></i> No cycles found. Please create a cycle first.
</div>
<?php else: ?>

<!-- Cycle Info -->
<div class="card mb-3">
    <div class="card-body py-2">
        <strong>Cycle:</strong> <?php echo esc($cycle['cycle_code']); ?> 
        (<?php echo date('M d', strtotime($cycle['start_date'])); ?> - <?php echo date('M d, Y', strtotime($cycle['end_date'])); ?>)
        | <strong>Status:</strong> <span class="badge <?php echo isset($CYCLE_LABELS[$cycle['status']]) ? $CYCLE_LABELS[$cycle['status']]['class'] : 'bg-secondary'; ?>">
            <?php echo isset($CYCLE_LABELS[$cycle['status']]) ? $CYCLE_LABELS[$cycle['status']]['label'] : ucfirst($cycle['status']); ?>
        </span>
    </div>
</div>

<!-- Controls -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row align-items-center g-2">
            <div class="col-auto">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="submitted"<?php echo ($status_filter === 'submitted') ? ' selected' : ''; ?>>submitted</option>
                    <option value="delivered"<?php echo ($status_filter === 'delivered') ? ' selected' : ''; ?>>delivered</option>
                </select>
            </div>
            <div class="col-auto">
                <select name="sort" class="form-select form-select-sm">
                    <option value="date_updated"<?php echo ($table_params['sort'] === 'date_updated') ? ' selected' : ''; ?>>Recent</option>
                    <option value="employee"<?php echo ($table_params['sort'] === 'employee') ? ' selected' : ''; ?>>Employee</option>
                    <option value="items"<?php echo ($table_params['sort'] === 'items') ? ' selected' : ''; ?>>Item Count</option>
                    <option value="status"<?php echo ($table_params['sort'] === 'status') ? ' selected' : ''; ?>>Status</option>
                </select>
            </div>
            <div class="col-auto">
                <select name="dir" class="form-select form-select-sm">
                    <option value="desc"<?php echo ($table_params['dir'] === 'desc') ? ' selected' : ''; ?>>Desc</option>
                    <option value="asc"<?php echo ($table_params['dir'] === 'asc') ? ' selected' : ''; ?>>Asc</option>
                </select>
            </div>
            <div class="col-auto">
                <select name="per_page" class="form-select form-select-sm">
                    <option value="10"<?php echo ($table_params['per_page'] === 10) ? ' selected' : ''; ?>>10 / page</option>
                    <option value="20"<?php echo ($table_params['per_page'] === 20) ? ' selected' : ''; ?>>20 / page</option>
                    <option value="50"<?php echo ($table_params['per_page'] === 50) ? ' selected' : ''; ?>>50 / page</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-filter me-1"></i>Apply
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Queue Table -->
<?php if (empty($queue)): ?>
<div class="alert alert-warning">
    <i class="fas fa-inbox me-1"></i> No deliveries to process.
</div>
<?php else: ?>

<div class="table-responsive">
    <table class="table table-hover table-sm table-bordered align-middle">
        <thead class="table-light">
            <tr>
                <th>Order Code</th>
                <th>Employee</th>
                <th>Items</th>
                <th>Original Total</th>
                <th>Actual Total</th>
                <th>Status</th>
                <th>Updated</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($queue as $order): ?>
            <tr>
                <td>
                    <a href="record.php?preorder_id=<?php echo (int)$order['preorder_id']; ?>">
                        <?php echo esc($order['order_code']); ?>
                    </a>
                </td>
                <td><?php echo esc($order['full_name']); ?> (<?php echo esc($order['emp_number']); ?>)</td>
                <td class="text-center"><?php echo (int)$order['item_count']; ?></td>
                <td class="text-end"><?php echo format_peso(isset($order['original_total']) ? $order['original_total'] : 0); ?></td>
                <td class="text-end">
                    <?php if ($order['actual_total'] > 0): ?>
                    <?php echo format_peso($order['actual_total']); ?>
                    <?php else: ?>
                    <span class="badge bg-secondary">pending</span>
                    <?php endif; ?>
                </td>
                <td>
                    <span class="badge bg-<?php echo ($order['status'] === 'delivered') ? 'success' : 'warning'; ?>">
                        <?php echo ucfirst($order['status']); ?>
                    </span>
                </td>
                <td class="small text-muted">
                    <?php echo $order['date_updated'] ? date('M d, g:ia', strtotime($order['date_updated'])) : '—'; ?>
                </td>
                <td>
                    <a href="record.php?preorder_id=<?php echo (int)$order['preorder_id']; ?>" 
                       class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-edit"></i> Process
                    </a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($total_pages > 1): ?>
<nav aria-label="Delivery pagination" class="mt-3">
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

<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
