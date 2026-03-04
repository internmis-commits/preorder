<?php
/**
 * Admin Dashboard
 * Overview: stat cards, current cycle, demand summary
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';

// --- Fetch real data ---
$cycle         = get_active_cycle($conn);
$cycle_id      = $cycle ? (int)$cycle['id'] : 0;
$order_count   = $cycle_id ? count_cycle_orders($conn, $cycle_id) : 0;
$unpriced_count= $cycle_id ? count_unpriced_orders($conn, $cycle_id) : 0;
$item_count    = count_active_items($conn);
$employee_count= count_total_employees($conn);
$demand        = $cycle_id ? get_demand_summary($conn, $cycle_id) : array();

$page_title   = 'Admin Dashboard';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'admin_dashboard';

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-tachometer-alt me-2"></i>Admin Dashboard
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item active">Dashboard</li>
</ol>

<!-- ===== STAT CARDS ===== -->
<div class="row">
    <div class="col-xl-3 col-md-6">
        <div class="card bg-primary text-white mb-4">
            <div class="card-body d-flex align-items-center">
                <i class="fas fa-clipboard-list fa-2x me-3"></i>
                <div>
                    <div class="fs-3 fw-bold"><?php echo $order_count; ?></div>
                    <div class="small">Orders This Cycle</div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between">
                <a class="small text-white stretched-link" href="orders/list.php">View Orders</a>
                <div class="small text-white"><i class="fas fa-angle-right"></i></div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card bg-warning text-dark mb-4">
            <div class="card-body d-flex align-items-center">
                <i class="fas fa-exclamation-triangle fa-2x me-3"></i>
                <div>
                    <div class="fs-3 fw-bold"><?php echo $unpriced_count; ?></div>
                    <div class="small">Unpriced Orders</div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between">
                <a class="small text-dark stretched-link" href="prices/set_prices.php">Set Prices</a>
                <div class="small text-dark"><i class="fas fa-angle-right"></i></div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card bg-success text-white mb-4">
            <div class="card-body d-flex align-items-center">
                <i class="fas fa-boxes-stacked fa-2x me-3"></i>
                <div>
                    <div class="fs-3 fw-bold"><?php echo $item_count; ?></div>
                    <div class="small">Active Items</div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between">
                <a class="small text-white stretched-link" href="items/list.php">Manage Items</a>
                <div class="small text-white"><i class="fas fa-angle-right"></i></div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card bg-info text-white mb-4">
            <div class="card-body d-flex align-items-center">
                <i class="fas fa-users fa-2x me-3"></i>
                <div>
                    <div class="fs-3 fw-bold"><?php echo $employee_count; ?></div>
                    <div class="small">Burlington Employees</div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between">
                <a class="small text-white stretched-link" href="employees/list.php">View Employees</a>
                <div class="small text-white"><i class="fas fa-angle-right"></i></div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- ===== CURRENT CYCLE INFO ===== -->
    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-calendar-week me-1"></i> Current Cycle
            </div>
            <div class="card-body">
                <?php if ($cycle): ?>
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="text-muted">Cycle Code</td>
                        <td class="fw-bold"><?php echo esc($cycle['cycle_code']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Period</td>
                        <td><?php echo format_date($cycle['start_date'], 'M j') . ' – ' . format_date($cycle['end_date'], 'M j, Y'); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Status</td>
                        <td><?php echo cycle_status_badge($cycle['status']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Cutoff</td>
                        <td><?php echo format_date($cycle['cutoff_date'], 'M j, Y (D)'); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Pricing Deadline</td>
                        <td><?php echo format_date($cycle['pricing_deadline'], 'M j, Y (D)'); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Expected Delivery</td>
                        <td><?php echo $cycle['delivery_date'] ? format_date($cycle['delivery_date'], 'M j, Y (D)') : '—'; ?></td>
                    </tr>
                </table>
                <?php else: ?>
                <div class="text-center text-muted py-4">
                    <i class="fas fa-calendar-plus fa-3x mb-3 d-block opacity-50"></i>
                    <p class="mb-2">No active cycle.</p>
                    <a href="cycles/list.php" class="btn btn-primary btn-sm">
                        <i class="fas fa-plus me-1"></i> Create Cycle
                    </a>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($cycle): ?>
            <div class="card-footer">
                <a href="cycles/list.php" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-cog me-1"></i> Manage Cycles
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== DEMAND SUMMARY ===== -->
    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-chart-bar me-1"></i> Demand Summary
                    <?php if ($cycle): ?> — <?php echo esc($cycle['cycle_code']); ?><?php endif; ?>
                </div>
                <span class="badge bg-primary">Top Items</span>
            </div>
            <div class="card-body">
                <?php if (!empty($demand)): ?>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Item</th>
                                <th>Category</th>
                                <th class="text-end">Total Qty</th>
                                <th>Unit</th>
                                <th class="text-end">Orders</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $n = 1; foreach ($demand as $d): ?>
                            <tr>
                                <td><?php echo $n++; ?></td>
                                <td class="fw-bold"><?php echo esc($d['item_name']); ?></td>
                                <td><?php echo category_badge(isset($d['category_name']) ? $d['category_name'] : ''); ?></td>
                                <td class="text-end"><?php echo number_format((float)$d['total_qty'], 1); ?></td>
                                <td><?php echo esc($d['unit_abbr']); ?></td>
                                <td class="text-end"><?php echo (int)$d['order_count']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="text-center text-muted py-4">
                    <i class="fas fa-chart-bar fa-3x mb-3 d-block opacity-50"></i>
                    <p class="mb-0">No orders yet for this cycle.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
