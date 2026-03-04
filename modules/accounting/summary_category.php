<?php
/**
 * Summary Per Category — Accounting view
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_accounting();

$page_title   = 'Summary Per Category';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'acct_summary_category';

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
$rows  = $selected_cycle_id ? get_summary_per_category($conn, $selected_cycle_id) : array();

// Compute grand totals
$grand_items = 0;
$grand_qty   = 0;
$grand_total = 0;
foreach ($rows as $r) {
    $grand_items += (int)$r['item_count'];
    $grand_qty   += (float)$r['total_qty'];
    $grand_total += (float)$r['total_amount'];
}

// Category card border colours
$cat_border_colors = array(
    'meat'       => 'danger',
    'fish'       => 'info',
    'vegetables' => 'success',
    'fruits'     => 'warning',
    'dry goods'  => 'secondary',
    'canned goods' => 'primary',
    'beverages'  => 'primary',
    'others'     => 'secondary'
);
// Progress-bar colours
$cat_bar_colors = array(
    'meat'       => 'bg-danger',
    'fish'       => 'bg-info',
    'vegetables' => 'bg-success',
    'fruits'     => 'bg-warning',
);

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<h1 class="mt-4">
    <i class="fas fa-layer-group me-2"></i>Summary Per Category
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Per Category</li>
</ol>

<?php echo render_flash_messages(); ?>

<!-- Cycle Selector -->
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
        </form>
    </div>
</div>

<?php if (!$cycle): ?>
<div class="alert alert-info"><i class="fas fa-info-circle me-1"></i> No cycle selected or no cycles exist.</div>
<?php else: ?>

<!-- Category Cards (top 4) -->
<?php if (!empty($rows)): ?>
<div class="row mb-4">
    <?php foreach (array_slice($rows, 0, 4) as $r):
        $cname = strtolower($r['category_name']);
        $border = isset($cat_border_colors[$cname]) ? $cat_border_colors[$cname] : 'secondary';
    ?>
    <div class="col-xl-3 col-md-6">
        <div class="card border-start border-<?php echo $border; ?> border-4 mb-4">
            <div class="card-body">
                <div class="small text-muted"><?php echo esc($r['category_name']); ?></div>
                <div class="fs-4 fw-bold"><?php echo number_format((float)$r['total_qty'], 1); ?></div>
                <div class="text-primary fw-bold"><?php echo format_peso($r['total_amount']); ?></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Detailed Table -->
<div class="card mb-4">
    <div class="card-header">
        <i class="fas fa-table me-1"></i> Category Breakdown — <?php echo esc($cycle['cycle_code']); ?>
    </div>
    <div class="card-body">
        <?php if (empty($rows)): ?>
        <p class="text-muted mb-0">No order data for this cycle.</p>
        <?php else: ?>
        <table class="table table-hover table-bordered mb-0">
            <thead class="table-light">
                <tr>
                    <th>Category</th>
                    <th class="text-center">Items</th>
                    <th class="text-end">Total Qty</th>
                    <th class="text-end">Total Amount</th>
                    <th class="text-end">% of Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r):
                    $cname = strtolower($r['category_name']);
                    $pct = $grand_total > 0 ? round(((float)$r['total_amount'] / $grand_total) * 100) : 0;
                    $bar_class = isset($cat_bar_colors[$cname]) ? $cat_bar_colors[$cname] : 'bg-secondary';
                ?>
                <tr>
                    <td>
                        <?php echo category_badge($r['category_name']); ?>
                    </td>
                    <td class="text-center"><?php echo (int)$r['item_count']; ?></td>
                    <td class="text-end"><?php echo number_format((float)$r['total_qty'], 1); ?></td>
                    <td class="text-end fw-bold"><?php echo format_peso($r['total_amount']); ?></td>
                    <td class="text-end">
                        <div class="d-flex align-items-center justify-content-end">
                            <div class="progress flex-grow-1 me-2" style="height: 8px; max-width: 80px;">
                                <div class="progress-bar <?php echo $bar_class; ?>" style="width: <?php echo $pct; ?>%"></div>
                            </div>
                            <?php echo $pct; ?>%
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light">
                <tr>
                    <td class="fw-bold">Total</td>
                    <td class="text-center fw-bold"><?php echo $grand_items; ?></td>
                    <td class="text-end fw-bold"><?php echo number_format($grand_qty, 1); ?></td>
                    <td class="text-end fw-bold fs-5 text-primary"><?php echo format_peso($grand_total); ?></td>
                    <td class="text-end fw-bold">100%</td>
                </tr>
            </tfoot>
        </table>
        <?php endif; ?>
    </div>
</div>

<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
