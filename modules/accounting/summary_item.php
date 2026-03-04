<?php
/**
 * Summary Per Item — For generating supplier orders
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_accounting();

$page_title   = 'Summary Per Item';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'acct_summary_item';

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
$rows  = $selected_cycle_id ? get_summary_per_item($conn, $selected_cycle_id) : array();

$grand_qty   = 0;
$grand_total = 0;
foreach ($rows as $r) {
    $grand_qty   += (float)$r['total_qty'];
    $grand_total += (float)$r['est_total'];
}

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<h1 class="mt-4">
    <i class="fas fa-box me-2"></i>Summary Per Item
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Per Item</li>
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

<?php
    $all_priced = true;
    foreach ($rows as $r) { if ((float)$r['unit_price'] <= 0) { $all_priced = false; break; } }
?>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-table me-1"></i> Item Demand Summary — <?php echo esc($cycle['cycle_code']); ?></div>
        <?php if ($all_priced && !empty($rows)): ?>
        <span class="badge bg-info text-white">Supplier Order Ready</span>
        <?php elseif (!empty($rows)): ?>
        <span class="badge bg-warning text-dark">Some items unpriced</span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (empty($rows)): ?>
        <p class="text-muted mb-0">No items ordered in this cycle.</p>
        <?php else: ?>
        <table id="itemSummaryTable" class="table table-hover table-bordered">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Item</th>
                    <th>Category</th>
                    <th class="text-end">Total Qty</th>
                    <th>Unit</th>
                    <th class="text-end">Price/Unit</th>
                    <th class="text-end">Est. Total Cost</th>
                    <th class="text-center">Ordered By</th>
                    <th>Supplier</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $idx => $r): ?>
                <tr>
                    <td><?php echo $idx + 1; ?></td>
                    <td class="fw-bold"><?php echo esc($r['item_name']); ?></td>
                    <td><?php echo category_badge($r['category_name']); ?></td>
                    <td class="text-end"><?php echo number_format((float)$r['total_qty'], 1); ?></td>
                    <td><?php echo esc($r['unit_abbr']); ?></td>
                    <td class="text-end"><?php echo (float)$r['unit_price'] > 0 ? format_peso($r['unit_price']) : '<span class="text-muted">—</span>'; ?></td>
                    <td class="text-end fw-bold"><?php echo (float)$r['est_total'] > 0 ? format_peso($r['est_total']) : '<span class="text-muted">—</span>'; ?></td>
                    <td class="text-center"><?php echo (int)$r['ordered_by_count']; ?></td>
                    <td><?php echo esc($r['supplier_name']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light">
                <tr>
                    <td colspan="3" class="text-end fw-bold">Grand Total:</td>
                    <td class="text-end fw-bold"><?php echo number_format($grand_qty, 1); ?></td>
                    <td></td>
                    <td></td>
                    <td class="text-end fw-bold fs-5 text-primary"><?php echo format_peso($grand_total); ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
        <?php endif; ?>
    </div>
    <?php if (!empty($rows)): ?>
    <div class="card-footer text-end">
        <a href="supplier_order.php?cycle_id=<?php echo $selected_cycle_id; ?>" class="btn btn-primary">
            <i class="fas fa-truck me-1"></i> Generate Supplier Order
        </a>
    </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var table = document.getElementById('itemSummaryTable');
    if (table && typeof simpleDatatables !== 'undefined') {
        new simpleDatatables.DataTable(table, { perPage: 15, searchable: true, sortable: true });
    }
});
</script>
<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
