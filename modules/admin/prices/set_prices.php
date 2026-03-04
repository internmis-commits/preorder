<?php
/**
 * Set Prices — Batch pricing page for current cycle
 * Admin sets prices for all ordered items
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// --- Get active or pricing-stage cycle ---
$cycle = get_active_cycle($conn);

// If no open cycle, check for one in pricing stage
if (!$cycle) {
    $stmt = db_prepare_execute($conn,
        "SELECT * FROM po_cycles WHERE status = 'pricing' ORDER BY start_date DESC LIMIT 1",
        '', array());
    if ($stmt !== false) {
        $cycle = db_fetch_one($stmt);
        mysqli_stmt_close($stmt);
    }
}

$pricing_items = array();
if ($cycle) {
    $pricing_items = get_pricing_items($conn, (int)$cycle['id']);
}

$page_title   = 'Set Prices';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'admin_prices';

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-tags me-2"></i>Set Prices
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Set Prices<?php echo $cycle ? ' — ' . esc($cycle['cycle_code']) : ''; ?></li>
</ol>

<?php if (!$cycle): ?>
<!-- No Active Cycle -->
<div class="card mb-4">
    <div class="card-body text-center py-5">
        <i class="fas fa-calendar-times fa-3x text-muted mb-3 d-block"></i>
        <h5 class="text-muted">No Active Cycle</h5>
        <p class="text-muted">Create an ordering cycle first, then prices can be set after employees place orders.</p>
        <a href="../cycles/list.php" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> Go to Cycles
        </a>
    </div>
</div>

<?php elseif (empty($pricing_items)): ?>
<!-- Cycle exists but no orders to price -->
<div class="alert alert-info d-flex align-items-center mb-4" role="alert">
    <i class="fas fa-info-circle fa-lg me-3"></i>
    <div>
        Cycle <strong><?php echo esc($cycle['cycle_code']); ?></strong>
        (<?php echo cycle_status_badge($cycle['status']); ?>)
        &mdash; <?php echo format_date($cycle['start_date'], 'M j'); ?> to <?php echo format_date($cycle['end_date'], 'M j, Y'); ?>
    </div>
</div>
<div class="card mb-4">
    <div class="card-body text-center py-5">
        <i class="fas fa-inbox fa-3x text-muted mb-3 d-block"></i>
        <h5 class="text-muted">No Items to Price</h5>
        <p class="text-muted">Employees haven't placed any orders yet for this cycle.<br>Prices will appear here once orders come in.</p>
    </div>
</div>

<?php else: ?>
<!-- Pricing Form -->
<div class="alert alert-warning d-flex align-items-center mb-4" role="alert">
    <i class="fas fa-exclamation-triangle fa-lg me-3"></i>
    <div>
        <strong><?php echo count($pricing_items); ?> items</strong> need pricing for cycle
        <strong><?php echo esc($cycle['cycle_code']); ?></strong>.
        Set all prices below, then click <strong>"Save All Prices"</strong>.
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div>
            <i class="fas fa-money-bill-wave me-1"></i> Price Assignment — <?php echo esc($cycle['cycle_code']); ?>
        </div>
        <?php echo cycle_status_badge($cycle['status']); ?>
    </div>
    <div class="card-body">
        <form method="post" action="process_prices.php">
            <input type="hidden" name="cycle_id" value="<?php echo (int)$cycle['id']; ?>" />
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Item</th>
                            <th>Category</th>
                            <th class="text-end">Total Demand</th>
                            <th>Unit</th>
                            <th class="text-end" style="width:160px">Price (&#8369;)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $row_num = 0; foreach ($pricing_items as $pi): $row_num++; ?>
                        <tr>
                            <td><?php echo $row_num; ?></td>
                            <td class="fw-bold"><?php echo esc($pi['item_name']); ?></td>
                            <td><?php echo category_badge($pi['category_name'] ? $pi['category_name'] : 'Other'); ?></td>
                            <td class="text-end"><?php echo number_format((float)$pi['total_demand'], 1); ?></td>
                            <td><?php echo esc($pi['unit_abbr']); ?></td>
                            <td>
                                <input type="number" class="form-control form-control-sm text-end"
                                       name="prices[<?php echo (int)$pi['item_id']; ?>]"
                                       step="0.01" min="0" placeholder="0.00"
                                       value="<?php echo $pi['current_price'] ? number_format((float)$pi['current_price'], 2, '.', '') : ''; ?>" />
                            </td>
                            <td>
                                <?php if ($pi['current_price']): ?>
                                    <span class="badge bg-success">Set</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Pending</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="mt-3 text-end">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save me-1"></i> Save All Prices
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
