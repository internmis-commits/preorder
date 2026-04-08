<?php
/**
 * Payments — Payment recording and history
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';
require_accounting_or_canteen();

$page_title   = 'Payment Records';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = ($current_role === ROLE_CANTEEN) ? 'canteen_payments' : 'acct_payments';

// --- Cycle selection ---
$all_cycles = get_all_cycles($conn);
$selected_cycle_id = 0;
if (isset($_GET['cycle_id']) && (int)$_GET['cycle_id'] > 0) {
    $selected_cycle_id = (int)$_GET['cycle_id'];
} else {
    $latest = get_latest_cycle($conn);
    if ($latest) { $selected_cycle_id = (int)$latest['id']; }
}
$cycle = $selected_cycle_id ? get_cycle_by_id($conn, $selected_cycle_id) : null;
$filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_method = isset($_GET['method']) ? trim($_GET['method']) : '';

$table_params = table_get_params(
    array('date', 'employee', 'amount', 'method', 'payment_code'),
    'date',
    'desc',
    20,
    array(10, 20, 50)
);

$query_base = array(
    'cycle_id' => $selected_cycle_id,
    'search' => $filter_search,
    'method' => $filter_method,
    'sort' => $table_params['sort'],
    'dir' => $table_params['dir'],
    'per_page' => $table_params['per_page']
);

$payment_result = $selected_cycle_id
    ? get_payment_list_paginated(
        $conn,
        $selected_cycle_id,
        array('search' => $filter_search, 'method' => $filter_method),
        $table_params['page'],
        $table_params['per_page'],
        $table_params['sort'],
        $table_params['dir']
    )
    : array('rows' => array(), 'total_rows' => 0, 'total_pages' => 1, 'page' => 1);

$payments = $payment_result['rows'];
$total_payment_rows = $payment_result['total_rows'];
$total_payment_pages = $payment_result['total_pages'];
$table_params['page'] = $payment_result['page'];
$stats    = $selected_cycle_id ? get_payment_stats($conn, $selected_cycle_id) : array('total_collected'=>0,'pending_collection'=>0,'payment_count'=>0,'collection_rate'=>0);
$employees_with_balance = $selected_cycle_id ? get_employees_with_balance($conn, $selected_cycle_id) : array();

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<h1 class="mt-4">
    <i class="fas fa-money-bill-wave me-2"></i>Payment Records
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="<?php echo ($current_role === ROLE_CANTEEN) ? BASE_URL . '/modules/canteen/dashboard.php' : BASE_URL . '/modules/accounting/dashboard.php'; ?>">Dashboard</a></li>
    <li class="breadcrumb-item active">Payments</li>
</ol>

<?php echo render_flash_messages(); ?>

<!-- Cycle Selector + Record Button -->
<div class="card mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-bold">Select Cycle</label>
                <select name="cycle_id" class="form-select form-select-sm">
                    <?php if (empty($all_cycles)): ?>
                    <option value="">No cycles available</option>
                    <?php endif; ?>
                    <?php foreach ($all_cycles as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>"<?php echo ($selected_cycle_id == (int)$c['id']) ? ' selected' : ''; ?>>
                        <?php echo esc($c['cycle_code']); ?> (<?php echo format_date($c['start_date'], 'M d') . '–' . format_date($c['end_date'], 'M d'); ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-sync me-1"></i> Load</button>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Method</label>
                <select name="method" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="Cash"<?php echo ($filter_method === 'Cash') ? ' selected' : ''; ?>>Cash</option>
                    <option value="Payroll Deduction"<?php echo ($filter_method === 'Payroll Deduction') ? ' selected' : ''; ?>>Payroll Deduction</option>
                    <option value="GCash"<?php echo ($filter_method === 'GCash') ? ' selected' : ''; ?>>GCash</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Search</label>
                <input type="text" class="form-control form-control-sm" name="search" value="<?php echo esc($filter_search); ?>" placeholder="Code/employee/ref">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Sort</label>
                <select name="sort" class="form-select form-select-sm">
                    <option value="date"<?php echo ($table_params['sort'] === 'date') ? ' selected' : ''; ?>>Date</option>
                    <option value="employee"<?php echo ($table_params['sort'] === 'employee') ? ' selected' : ''; ?>>Employee</option>
                    <option value="amount"<?php echo ($table_params['sort'] === 'amount') ? ' selected' : ''; ?>>Amount</option>
                    <option value="method"<?php echo ($table_params['sort'] === 'method') ? ' selected' : ''; ?>>Method</option>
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
            <div class="col-md-2 text-end">
                <a href="list.php?cycle_id=<?php echo (int)$selected_cycle_id; ?>" class="btn btn-outline-secondary btn-sm mt-4">Reset</a>
            </div>

        </form>
    </div>
</div>

<?php if (!$cycle): ?>
<div class="alert alert-info"><i class="fas fa-info-circle me-1"></i> No cycle selected or no cycles exist.</div>
<?php else: ?>

<!-- Summary Cards -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-success border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-check-double fa-2x text-success"></i></div>
                    <div>
                        <div class="text-muted small">Total Collected</div>
                        <div class="fs-4 fw-bold"><?php echo format_peso($stats['total_collected']); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-danger border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-clock fa-2x text-danger"></i></div>
                    <div>
                        <div class="text-muted small">Pending Collection</div>
                        <div class="fs-4 fw-bold"><?php echo format_peso($stats['pending_collection']); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-primary border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-receipt fa-2x text-primary"></i></div>
                    <div>
                        <div class="text-muted small">Payments This Cycle</div>
                        <div class="fs-4 fw-bold"><?php echo (int)$stats['payment_count']; ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-info border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-percentage fa-2x text-info"></i></div>
                    <div>
                        <div class="text-muted small">Collection Rate</div>
                        <div class="fs-4 fw-bold"><?php echo $stats['collection_rate']; ?>%</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Unpaid Orders — Pay Full Per Row -->
<?php if (!empty($employees_with_balance)): ?>
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-exclamation-circle me-1 text-danger"></i> Unpaid Orders — <?php echo esc($cycle['cycle_code']); ?></div>
        <span class="badge bg-danger"><?php echo count($employees_with_balance); ?> unpaid</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-striped table-hover table-bordered align-middle mb-0">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Order Code</th>
                    <th class="text-end">Total</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Balance</th>
                    <th>Method</th>
                    <th class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($employees_with_balance as $eb): ?>
                <tr>
                    <td>
                        <span class="fw-bold"><?php echo esc($eb['full_name']); ?></span><br>
                        <small class="text-muted"><?php echo esc($eb['emp_number']); ?></small>
                    </td>
                    <td><?php echo esc($eb['order_code']); ?></td>
                    <td class="text-end"><?php echo format_peso($eb['total_amount']); ?></td>
                    <td class="text-end"><?php echo format_peso($eb['total_paid']); ?></td>
                    <td class="text-end fw-bold text-danger"><?php echo format_peso($eb['balance_due']); ?></td>
                    <td>
                        <form method="post" action="<?php echo BASE_URL; ?>/modules/accounting/process_payment.php" class="d-flex align-items-center gap-1" onsubmit="return confirm('Record FULL payment of <?php echo format_peso($eb['balance_due']); ?> for <?php echo esc($eb['full_name']); ?>?');">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$selected_cycle_id; ?>">
                            <input type="hidden" name="preorder_id" value="<?php echo (int)$eb['preorder_id']; ?>">
                            <input type="hidden" name="amount" value="<?php echo number_format((float)$eb['balance_due'], 2, '.', ''); ?>">
                            <input type="hidden" name="payment_date" value="<?php echo date('Y-m-d'); ?>">
                            <select name="payment_method" class="form-select form-select-sm" style="width:140px;">
                                <option value="Cash">Cash</option>
                                <option value="Payroll Deduction">Payroll</option>
                                <option value="GCash">GCash</option>
                            </select>
                    </td>
                    <td class="text-center">
                            <button type="submit" class="btn btn-success btn-sm">
                                <i class="fas fa-money-bill-wave me-1"></i> Pay Full <?php echo format_peso($eb['balance_due']); ?>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Payment History Table -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-history me-1"></i> Recent Payments — <?php echo esc($cycle['cycle_code']); ?></div>
        <span class="badge bg-secondary"><?php echo (int)$total_payment_rows; ?> record(s)</span>
    </div>
    <div class="card-body">
        <?php if (empty($payments)): ?>
        <p class="text-muted mb-0">No payments recorded for this cycle yet.</p>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table table-striped table-hover table-bordered align-middle">
            <thead>
                <tr>
                    <th>Payment #</th>
                    <th>Date</th>
                    <th>Employee</th>
                    <th>Cycle</th>
                    <th class="text-end">Amount</th>
                    <th>Method</th>
                    <th>Recorded By</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $p): ?>
                <tr>
                    <td><span class="fw-bold text-primary"><?php echo esc($p['payment_code']); ?></span></td>
                    <td><?php echo format_date($p['payment_date']); ?></td>
                    <td><?php echo esc($p['employee_name']); ?></td>
                    <td><?php echo esc($p['cycle_code']); ?></td>
                    <td class="text-end"><?php echo format_peso($p['amount']); ?></td>
                    <td><?php echo payment_method_badge($p['payment_method']); ?></td>
                    <td><?php echo esc($p['recorded_by_name'], 'System'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>

        <?php if ($total_payment_pages > 1): ?>
        <nav aria-label="Payments pagination" class="mt-3">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item<?php echo ($table_params['page'] <= 1) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="list.php?<?php echo table_query_string($query_base, array('page' => $table_params['page'] - 1)); ?>">Previous</a>
                </li>
                <?php for ($p = 1; $p <= $total_payment_pages; $p++): ?>
                <li class="page-item<?php echo ($p === $table_params['page']) ? ' active' : ''; ?>">
                    <a class="page-link" href="list.php?<?php echo table_query_string($query_base, array('page' => $p)); ?>"><?php echo $p; ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item<?php echo ($table_params['page'] >= $total_payment_pages) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="list.php?<?php echo table_query_string($query_base, array('page' => $table_params['page'] + 1)); ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>



<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
