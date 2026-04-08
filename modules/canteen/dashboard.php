<?php
/**
 * Canteen Dashboard — Overview of deliveries and fulfillment
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_canteen();

$page_title   = 'Canteen Dashboard';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'canteen_dashboard';

// --- Data ---
$selected_cycle_id = isset($_GET['cycle_id']) ? (int)$_GET['cycle_id'] : 0;
$cycle = $selected_cycle_id > 0 ? get_cycle_by_id($conn, $selected_cycle_id) : get_latest_fulfillment_cycle($conn);
$cycle_id = $cycle ? (int)$cycle['id'] : 0;
$cycle_options = get_all_cycles($conn, 12);
$stats = $cycle_id ? get_canteen_stats($conn, $cycle_id) : array('total_orders'=>0,'pending_release'=>0,'released_count'=>0,'total_items'=>0);
$progress = $cycle_id ? get_fulfillment_progress($conn, $cycle_id) : array();
$diagnostics = $cycle_id ? get_cycle_fulfillment_diagnostics($conn, $cycle_id) : array('total_orders'=>0,'pending_pricing_orders'=>0,'priced_orders'=>0,'submitted_orders'=>0,'delivered_orders'=>0,'fulfilled_orders'=>0,'closed_orders'=>0,'non_closed_orders'=>0,'actionable_orders'=>0,'fulfillment_rows'=>0,'released_rows'=>0);

$pct_done = ($stats['total_orders'] > 0) ? round(($stats['released_count'] / $stats['total_orders']) * 100, 1) : 0;

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<h1 class="mt-4">
    <i class="fas fa-utensils me-2"></i>Canteen Dashboard
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item active">Dashboard</li>
</ol>

<?php echo render_flash_messages(); ?>

<?php if (!$cycle): ?>
<div class="alert alert-info"><i class="fas fa-info-circle me-1"></i> No cycles found in the system.</div>
<?php else: ?>

<div class="card mb-4">
    <div class="card-body py-2">
        <form method="get" class="row align-items-center">
            <div class="col-md-4">
                <select name="cycle_id" class="form-select form-select-sm">
                    <?php foreach ($cycle_options as $option): ?>
                    <option value="<?php echo (int)$option['id']; ?>"<?php echo ($cycle_id === (int)$option['id']) ? ' selected' : ''; ?>>
                        <?php echo esc($option['cycle_code']); ?> (<?php echo esc($option['status']); ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-8 text-end">
                <button type="submit" class="btn btn-outline-primary btn-sm"><i class="fas fa-filter me-1"></i> Change Cycle</button>
            </div>
        </form>
    </div>
</div>

<?php if ($diagnostics['actionable_orders'] <= 0 && $diagnostics['total_orders'] > 0): ?>
<div class="alert alert-info">
    <div class="fw-bold mb-1">No fulfillment-ready orders in this cycle.</div>
    <div class="small">
        Pending pricing: <?php echo $diagnostics['pending_pricing_orders']; ?> |
        Priced: <?php echo $diagnostics['priced_orders']; ?> |
        Submitted: <?php echo $diagnostics['submitted_orders']; ?> |
        Delivered: <?php echo $diagnostics['delivered_orders']; ?> |
        Fulfilled: <?php echo $diagnostics['fulfilled_orders']; ?>
    </div>
    <?php if ($cycle['status'] === CYCLE_COMPLETED && $diagnostics['non_closed_orders'] > 0): ?>
    <div class="small mt-2">This cycle is completed while some pre-orders are still open, so canteen release/payment actions are blocked until an admin corrects the cycle state.</div>
    <?php else: ?>
    <div class="small mt-2">Canteen can only work with submitted, delivered, or fulfilled orders.</div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Status Cards -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card bg-primary text-white h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-truck fa-2x opacity-50"></i></div>
                    <div>
                        <div class="small text-white-50">Current Cycle</div>
                        <div class="fs-4 fw-bold"><?php echo esc($cycle['cycle_code']); ?></div>
                        <div class="small text-white-50"><?php echo format_date($cycle['start_date'], 'M d') . ' – ' . format_date($cycle['end_date'], 'M d, Y'); ?></div>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between small">
                <span>Status: <?php echo esc(ucfirst($cycle['status'])); ?></span>
                <i class="fas fa-calendar"></i>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card bg-warning text-dark h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-clock fa-2x opacity-50"></i></div>
                    <div>
                        <div class="small">Awaiting Release</div>
                        <div class="fs-4 fw-bold"><?php echo $stats['pending_release']; ?></div>
                        <div class="small">employee orders</div>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between small">
                <a href="fulfillment.php?cycle_id=<?php echo (int)$cycle_id; ?>" class="text-dark text-decoration-none">Go to Fulfillment</a>
                <i class="fas fa-arrow-right"></i>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card bg-success text-white h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-check-circle fa-2x opacity-50"></i></div>
                    <div>
                        <div class="small text-white-50">Released</div>
                        <div class="fs-4 fw-bold"><?php echo $stats['released_count']; ?></div>
                        <div class="small text-white-50">of <?php echo $stats['total_orders']; ?> total</div>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between small">
                <span><?php echo $pct_done; ?>% completed</span>
                <i class="fas fa-chart-pie"></i>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card bg-info text-white h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-box fa-2x opacity-50"></i></div>
                    <div>
                        <div class="small text-white-50">Total Items to Distribute</div>
                        <div class="fs-4 fw-bold"><?php echo $stats['total_items']; ?></div>
                        <div class="small text-white-50">line items across all orders</div>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between small">
                <span><?php echo $stats['total_orders']; ?> orders</span>
                <i class="fas fa-list"></i>
            </div>
        </div>
    </div>
</div>

<!-- Progress Section -->
<div class="row mb-4">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">
                <i class="fas fa-tasks me-1"></i> Fulfillment Progress — <?php echo esc($cycle['cycle_code']); ?>
            </div>
            <div class="card-body">
                <!-- Overall Progress -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="fw-bold">Overall Release Progress</span>
                        <span class="fw-bold"><?php echo $stats['released_count']; ?> / <?php echo $stats['total_orders']; ?> (<?php echo $pct_done; ?>%)</span>
                    </div>
                    <div class="progress" style="height: 25px;">
                        <div class="progress-bar bg-success" style="width: <?php echo $pct_done; ?>%"><?php echo $pct_done; ?>%</div>
                    </div>
                </div>

                <!-- By Section -->
                <?php if (!empty($progress)): ?>
                <h6 class="fw-bold text-muted mb-3">By Section</h6>
                <?php foreach ($progress as $sec):
                    $sec_name = !empty($sec['section_name']) ? $sec['section_name'] : 'Unassigned';
                    $sec_total = (int)$sec['total_orders'];
                    $sec_released = (int)$sec['released_orders'];
                    $sec_pct = $sec_total > 0 ? round(($sec_released / $sec_total) * 100, 1) : 0;
                    $sec_bar = $sec_released > 0 ? 'bg-primary' : 'bg-secondary';
                ?>
                <div class="mb-3">
                    <div class="d-flex justify-content-between mb-1">
                        <span><?php echo esc($sec_name); ?></span>
                        <span><?php echo $sec_released; ?> / <?php echo $sec_total; ?></span>
                    </div>
                    <div class="progress" style="height: 15px;">
                        <div class="progress-bar <?php echo $sec_bar; ?>" style="width: <?php echo $sec_pct; ?>%"><?php echo $sec_pct > 5 ? $sec_pct . '%' : ''; ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php else: ?>
                <p class="text-muted">No section data available.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <!-- Quick Actions -->
        <div class="card mb-3">
            <div class="card-header">
                <i class="fas fa-bolt me-1"></i> Quick Actions
            </div>
            <div class="card-body">
                <div class="d-grid gap-2">
                    <a href="fulfillment.php?cycle_id=<?php echo (int)$cycle_id; ?>" class="btn btn-primary">
                        <i class="fas fa-clipboard-list me-1"></i> Open Fulfillment Queue
                    </a>
                </div>
            </div>
        </div>

        <!-- Delivery Info -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-info-circle me-1"></i> Cycle Info
            </div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="text-muted">Cycle:</td>
                        <td class="fw-bold"><?php echo esc($cycle['cycle_code']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Period:</td>
                        <td class="fw-bold"><?php echo format_date($cycle['start_date'], 'M d') . ' – ' . format_date($cycle['end_date'], 'M d, Y'); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Total Orders:</td>
                        <td class="fw-bold"><?php echo $stats['total_orders']; ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Status:</td>
                        <td><?php echo cycle_status_badge($cycle['status']); ?></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
