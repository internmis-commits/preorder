<?php
/**
 * Employee Dashboard
 * Shows: current cycle status, balance, active order, recent history
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_employee();

require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';

// --- Fetch data ---
$employee_id = get_current_employee_id();
$user_id     = get_current_user_id();

// Active cycle
$cycle = get_active_cycle($conn);
$ordering_state = ($cycle && $employee_id)
    ? can_employee_order($conn, $employee_id, (int)$cycle['id'])
    : array('can_order' => false, 'blocked_by' => '', 'reason' => '', 'balance_amount' => 0, 'unpaid_total' => 0, 'cycle' => null, 'cutoff_passed' => false);

// Employee's order for current cycle (if any)
$current_order = null;
$order_items   = array();
if ($cycle && $employee_id) {
    $current_order = get_employee_preorder($conn, $employee_id, (int)$cycle['id']);
    if ($current_order) {
        $order_items = get_preorder_items($conn, (int)$current_order['id']);
    }
}

// Balance
$balance = null;
if ($employee_id) {
    $balance = get_employee_balance($conn, $employee_id);
}
$has_unpaid = ($balance && (((int)$balance['has_unpaid'] === 1) || (float)$balance['balance'] > 0.005))
    || (!$ordering_state['can_order'] && in_array($ordering_state['blocked_by'], array('balance', 'debt')));

// Recent orders (last 5)
$recent_orders = array();
if ($employee_id) {
    $recent_orders = get_employee_orders($conn, $employee_id, 5);
}

// Page config
$page_title   = 'Dashboard';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'employee_dashboard';

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<?php if ($cycle && !$ordering_state['can_order'] && in_array($ordering_state['blocked_by'], array('balance', 'debt', 'cutoff'))): ?>
<div class="alert <?php echo in_array($ordering_state['blocked_by'], array('balance', 'debt')) ? 'alert-danger' : 'alert-warning'; ?> d-flex align-items-center">
    <i class="fas <?php echo in_array($ordering_state['blocked_by'], array('balance', 'debt')) ? 'fa-ban' : 'fa-clock'; ?> me-2"></i>
    <div><?php echo esc($ordering_state['reason']); ?></div>
</div>
<?php endif; ?>

<!-- Page Heading -->
<h1 class="mt-4 page-title-clean">
    <i class="fas fa-tachometer-alt me-2"></i>Employee Dashboard
</h1>
<ol class="breadcrumb mb-4 breadcrumb-clean">
    <li class="breadcrumb-item active">Dashboard</li>
</ol>

<!-- ===== STATUS CARDS ROW ===== -->
<div class="row">
    <!-- Current Cycle -->
    <div class="col-xl-3 col-md-6">
        <div class="card border-start border-success border-4 mb-4 dashboard-status-card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="fas fa-calendar-week fa-2x text-success"></i>
                    </div>
                    <div class="ms-3">
                        <div class="small text-muted">Current Cycle</div>
                        <?php if ($cycle): ?>
                            <div class="fw-bold"><?php echo esc($cycle['cycle_code']); ?></div>
                            <?php echo cycle_status_badge($cycle['status']); ?>
                        <?php else: ?>
                            <div class="fw-bold text-muted">No Active Cycle</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Cutoff Date -->
    <div class="col-xl-3 col-md-6">
        <div class="card border-start border-warning border-4 mb-4 dashboard-status-card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="fas fa-clock fa-2x text-warning"></i>
                    </div>
                    <div class="ms-3">
                        <div class="small text-muted">Cutoff Date</div>
                        <?php if ($cycle): ?>
                            <div class="fw-bold"><?php echo format_date($cycle['cutoff_date']); ?></div>
                            <small class="text-muted"><?php echo format_date($cycle['cutoff_date'], 'l'); ?></small>
                        <?php else: ?>
                            <div class="fw-bold text-muted">—</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Balance Status -->
    <div class="col-xl-3 col-md-6">
        <div class="card border-start border-info border-4 mb-4 dashboard-status-card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="fas fa-wallet fa-2x text-info"></i>
                    </div>
                    <div class="ms-3">
                        <div class="small text-muted">Balance Status</div>
                        <?php if ($has_unpaid): ?>
                            <div class="fw-bold text-danger"><?php echo format_peso($balance['balance']); ?></div>
                            <small class="text-danger">Unpaid balance</small>
                        <?php else: ?>
                            <div class="fw-bold text-success">No Unpaid</div>
                            <small class="text-muted">You can pre-order</small>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- My Order Status -->
    <div class="col-xl-3 col-md-6">
        <div class="card border-start border-primary border-4 mb-4 dashboard-status-card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="fas fa-shopping-cart fa-2x text-primary"></i>
                    </div>
                    <div class="ms-3">
                        <div class="small text-muted">This Week's Order</div>
                        <?php if ($current_order): ?>
                            <div class="fw-bold"><?php echo (int)$current_order['item_count']; ?> Item(s)</div>
                            <?php echo status_badge($current_order['status']); ?>
                        <?php elseif ($cycle && $cycle['status'] === 'open'): ?>
                            <div class="fw-bold text-muted">Not Yet Ordered</div>
                        <?php else: ?>
                            <div class="fw-bold text-muted">—</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===== ACTIVE ORDER / ACTION SECTION ===== -->
<div class="row">
    <div class="col-xl-8">
        <?php if ($current_order && !empty($order_items)): ?>
        <!-- Active Order Items Table -->
        <div class="card mb-4 dashboard-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-shopping-basket me-1"></i>
                    Your Active Pre-Order — <strong><?php echo esc($cycle['cycle_code']); ?></strong>
                </div>
                <?php echo status_badge($current_order['status']); ?>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Category</th>
                                <th>Item</th>
                                <th class="text-end">Quantity</th>
                                <th>Unit</th>
                                <?php if ((float)$current_order['total_amount'] > 0): ?>
                                <th class="text-end">Price</th>
                                <th class="text-end">Total</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $n = 0; foreach ($order_items as $oi): $n++; ?>
                            <tr>
                                <td><?php echo $n; ?></td>
                                <td><?php echo category_badge($oi['category_name'] ? $oi['category_name'] : 'Other'); ?></td>
                                <td><?php echo esc($oi['item_name']); ?></td>
                                <td class="text-end"><?php echo number_format((float)$oi['quantity'], 1); ?></td>
                                <td><?php echo esc($oi['unit_abbr']); ?></td>
                                <?php if ((float)$current_order['total_amount'] > 0): ?>
                                <td class="text-end"><?php echo $oi['unit_price'] ? format_peso($oi['unit_price']) : '<em class="text-muted">—</em>'; ?></td>
                                <td class="text-end fw-bold"><?php echo $oi['line_total'] ? format_peso($oi['line_total']) : '<em class="text-muted">—</em>'; ?></td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if ((float)$current_order['total_amount'] > 0): ?>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="5"></td>
                                <td class="text-end fw-bold">Total:</td>
                                <td class="text-end fw-bold fs-5 text-primary"><?php echo format_peso($current_order['total_amount']); ?></td>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
                <div class="mt-3 text-muted small">
                    <i class="fas fa-info-circle me-1"></i>
                    Prices will be assigned by Admin after the ordering cutoff.
                </div>
            </div>
        </div>
        <?php elseif ($cycle && $cycle['status'] === 'open' && $ordering_state['can_order']): ?>
        <!-- No order yet, cycle is open -->
        <div class="card mb-4 dashboard-card dashboard-empty-state">
            <div class="card-body text-center py-5">
                <i class="fas fa-shopping-basket fa-3x text-muted mb-3"></i>
                <h5>You haven't placed an order for this cycle yet.</h5>
                <p class="text-muted">Cycle <strong><?php echo esc($cycle['cycle_code']); ?></strong> is open. Place your pre-order before the cutoff.</p>
                <a href="preorder_form.php" class="btn btn-primary btn-clean-primary">
                    <i class="fas fa-plus me-1"></i> Create Pre-Order
                </a>
            </div>
        </div>
        <?php elseif ($cycle && $cycle['status'] === 'open'): ?>
        <div class="card mb-4 dashboard-card dashboard-empty-state border-danger">
            <div class="card-body text-center py-5">
                <i class="fas fa-ban fa-3x text-danger mb-3"></i>
                <h5>Ordering Blocked</h5>
                <p class="text-muted"><?php echo esc($ordering_state['reason']); ?></p>
            </div>
        </div>
        <?php else: ?>
        <!-- No active cycle -->
        <div class="card mb-4 dashboard-card dashboard-empty-state">
            <div class="card-body text-center py-5">
                <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                <h5>No Active Ordering Cycle</h5>
                <p class="text-muted">There is no open pre-order cycle at the moment. Please wait for the admin to open a new cycle.</p>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Quick Info Panel -->
    <div class="col-xl-4">
        <!-- Pre-Order Action -->
        <?php if ($cycle && $cycle['status'] === 'open' && $ordering_state['can_order']): ?>
        <div class="card mb-4 border-primary dashboard-card dashboard-action-card">
            <div class="card-body text-center py-4">
                <i class="fas fa-cart-plus fa-3x text-primary mb-3"></i>
                <h5>Pre-Ordering is Open!</h5>
                <p class="text-muted small mb-3">Cutoff: <?php echo format_date($cycle['cutoff_date'], 'l, M d, Y'); ?></p>
                <a href="preorder_form.php" class="btn btn-primary btn-clean-primary">
                    <i class="fas fa-plus me-1"></i> <?php echo $current_order ? 'Edit Pre-Order' : 'Create Pre-Order'; ?>
                </a>
            </div>
        </div>
        <?php elseif ($cycle && $cycle['status'] === 'open'): ?>
        <div class="card mb-4 border-danger dashboard-card dashboard-action-card">
            <div class="card-body text-center py-4">
                <i class="fas fa-lock fa-3x text-danger mb-3"></i>
                <h5>Ordering Blocked</h5>
                <p class="text-muted small mb-0"><?php echo esc($ordering_state['reason']); ?></p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Recent Orders -->
        <div class="card mb-4 dashboard-card recent-orders-card">
            <div class="card-header">
                <i class="fas fa-history me-1"></i> Recent Orders
            </div>
            <?php if (empty($recent_orders)): ?>
            <div class="card-body text-center text-muted py-4">
                <i class="fas fa-inbox fa-2x mb-2"></i>
                <p class="mb-0 small">No order history yet.</p>
            </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0 recent-orders-table">
                    <thead>
                        <tr>
                            <th>Cycle</th>
                            <th>Period</th>
                            <th class="text-end">Amount</th>
                            <th>Status</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_orders as $ro): ?>
                        <tr>
                            <td class="fw-semibold"><?php echo esc($ro['cycle_code']); ?></td>
                            <td class="text-muted small"><?php echo format_date($ro['start_date']); ?> - <?php echo format_date($ro['end_date']); ?></td>
                            <td class="text-end">
                                <?php if ((float)$ro['total_amount'] > 0): ?>
                                    <span class="fw-semibold"><?php echo format_peso($ro['total_amount']); ?></span>
                                <?php else: ?>
                                    <span class="small text-muted"><em>No price yet</em></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo status_badge($ro['status']); ?></td>
                            <td class="text-center">
                                <a href="order_detail.php?id=<?php echo (int)$ro['id']; ?>" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            <div class="card-footer text-center">
                <a href="my_orders.php" class="small">
                    View All Orders <i class="fas fa-arrow-right ms-1"></i>
                </a>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
