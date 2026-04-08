<?php
/**
 * Accounting Dashboard
 * Overview: totals, pending actions, quick links
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_accounting();

$page_title   = 'Accounting Dashboard';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'acct_dashboard';

// --- Data ---
$cycle = get_latest_cycle($conn);
$cycle_id = $cycle ? (int)$cycle['id'] : 0;

$total_amount    = $cycle_id ? get_cycle_total_amount($conn, $cycle_id) : 0;
$priced_orders   = $cycle_id ? count_priced_orders($conn, $cycle_id) : 0;
$unpaid_count    = count_unpaid_employees($conn);
$pending_so      = $cycle_id ? count_pending_supplier_orders($conn, $cycle_id) : 0;
$total_orders    = $cycle_id ? count_cycle_orders($conn, $cycle_id) : 0;
$top_spenders    = $cycle_id ? get_top_spenders($conn, $cycle_id, 5) : array();

$top_total = 0;
foreach ($top_spenders as $ts) { $top_total += (float)$ts['total_amount']; }

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-tachometer-alt me-2"></i>Accounting Dashboard
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item active">Dashboard</li>
</ol>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<?php if (!$cycle): ?>
<div class="alert alert-info"><i class="fas fa-info-circle me-1"></i> No cycles found. Accounting must create an ordering cycle first.</div>
<?php else: ?>

<!-- ===== STAT CARDS ===== -->
<div class="row">
    <div class="col-xl-3 col-md-6">
        <div class="card bg-primary text-white mb-4">
            <div class="card-body d-flex align-items-center">
                <i class="fas fa-file-invoice-dollar fa-2x me-3"></i>
                <div>
                    <div class="fs-3 fw-bold"><?php echo format_peso($total_amount); ?></div>
                    <div class="small">Total This Cycle</div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between">
                <a class="small text-white stretched-link" href="summary_employee.php">View Summary</a>
                <div class="small text-white"><i class="fas fa-angle-right"></i></div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card bg-success text-white mb-4">
            <div class="card-body d-flex align-items-center">
                <i class="fas fa-check-circle fa-2x me-3"></i>
                <div>
                    <div class="fs-3 fw-bold"><?php echo $priced_orders; ?></div>
                    <div class="small">Priced Orders</div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between">
                <a class="small text-white stretched-link" href="summary_item.php">Per-Item Summary</a>
                <div class="small text-white"><i class="fas fa-angle-right"></i></div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card bg-danger text-white mb-4">
            <div class="card-body d-flex align-items-center">
                <i class="fas fa-exclamation-circle fa-2x me-3"></i>
                <div>
                    <div class="fs-3 fw-bold"><?php echo $unpaid_count; ?></div>
                    <div class="small">Employees with Unpaid</div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between">
                <a class="small text-white stretched-link" href="billing.php">View Billing</a>
                <div class="small text-white"><i class="fas fa-angle-right"></i></div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card bg-warning text-dark mb-4">
            <div class="card-body d-flex align-items-center">
                <i class="fas fa-truck fa-2x me-3"></i>
                <div>
                    <div class="fs-3 fw-bold"><?php echo $pending_so; ?></div>
                    <div class="small">Pending Supplier Order</div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between">
                <a class="small text-dark stretched-link" href="supplier_order.php">Generate Order</a>
                <div class="small text-dark"><i class="fas fa-angle-right"></i></div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Current Cycle Info -->
    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-calendar-week me-1"></i> Current Cycle
            </div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr><td class="text-muted">Cycle</td><td class="fw-bold"><?php echo esc($cycle['cycle_code']); ?></td></tr>
                    <tr><td class="text-muted">Period</td><td><?php echo format_date($cycle['start_date'], 'M d') . '–' . format_date($cycle['end_date'], 'M d, Y'); ?></td></tr>
                    <tr><td class="text-muted">Status</td><td><?php echo cycle_status_badge($cycle['status']); ?></td></tr>
                    <tr><td class="text-muted">Total Orders</td><td><?php echo $total_orders; ?></td></tr>
                    <tr><td class="text-muted">Total Amount</td><td class="fw-bold text-primary"><?php echo format_peso($total_amount); ?></td></tr>
                </table>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-bolt me-1"></i> Quick Actions
            </div>
            <div class="list-group list-group-flush">
                <a href="supplier_order.php" class="list-group-item list-group-item-action">
                    <i class="fas fa-truck me-2 text-primary"></i> Generate Supplier Order
                </a>
                <a href="payments/list.php" class="list-group-item list-group-item-action">
                    <i class="fas fa-money-bill-wave me-2 text-success"></i> Record Payment
                </a>
                <a href="billing.php" class="list-group-item list-group-item-action">
                    <i class="fas fa-file-invoice-dollar me-2 text-danger"></i> View Unpaid Balances
                </a>
            </div>
        </div>
    </div>

    <!-- Top Spenders This Cycle -->
    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-chart-bar me-1"></i> Top Spenders — <?php echo esc($cycle['cycle_code']); ?>
            </div>
            <div class="card-body">
                <?php if (empty($top_spenders)): ?>
                <p class="text-muted mb-0">No priced orders yet for this cycle.</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Employee</th>
                                <th class="text-center">Items</th>
                                <th class="text-end">Total Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_spenders as $idx => $ts): ?>
                            <tr>
                                <td><?php echo $idx + 1; ?></td>
                                <td><?php echo esc($ts['full_name']); ?></td>
                                <td class="text-center"><?php echo (int)$ts['item_count']; ?></td>
                                <td class="text-end fw-bold"><?php echo format_peso($ts['total_amount']); ?></td>
                                <td><?php echo status_badge($ts['status']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="3" class="text-end fw-bold">Showing Top <?php echo count($top_spenders); ?> of <?php echo $total_orders; ?></td>
                                <td class="text-end fw-bold text-primary"><?php echo format_peso($top_total); ?></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php endif; ?>
            </div>
            <div class="card-footer text-end">
                <a href="summary_employee.php" class="btn btn-sm btn-outline-primary">
                    View Full Summary <i class="fas fa-arrow-right ms-1"></i>
                </a>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
