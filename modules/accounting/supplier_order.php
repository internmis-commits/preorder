<?php
/**
 * Supplier Order — Generate consolidated order for suppliers
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_accounting();

$page_title   = 'Supplier Orders';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'acct_supplier_order';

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

// Check for existing supplier orders
$existing_orders = $selected_cycle_id ? get_supplier_orders_for_cycle($conn, $selected_cycle_id) : array();

// Get grouped items for display/generation
$grouped = $selected_cycle_id ? get_supplier_grouped_items($conn, $selected_cycle_id) : array();
$priced_count = $selected_cycle_id ? count_priced_orders($conn, $selected_cycle_id) : 0;
$total_orders = $selected_cycle_id ? count_cycle_orders($conn, $selected_cycle_id) : 0;

// Grand total across all suppliers
$grand_total = 0;
foreach ($grouped as $supplier => $items) {
    foreach ($items as $item) {
        $grand_total += (float)$item['est_total'];
    }
}

// Supplier colors for visual distinction
$supplier_colors = array('danger', 'info', 'success', 'primary', 'warning', 'secondary');

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<h1 class="mt-4">
    <i class="fas fa-truck me-2"></i>Supplier Orders
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Supplier Orders</li>
</ol>

<?php if ($selected_cycle_id > 0): ?>
<div class="mb-3 text-end">
    <a href="reports/supplier_order_summary.php?cycle_id=<?php echo (int)$selected_cycle_id; ?>" class="btn btn-outline-primary btn-sm">
        <i class="fas fa-chart-bar me-1"></i> View Supplier Order Summary
    </a>
</div>
<?php endif; ?>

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

<!-- Generate New Order Button -->
<?php if (empty($existing_orders) && !empty($grouped)): ?>
<div class="mb-3">
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#generateOrderModal">
        <i class="fas fa-plus me-1"></i> Generate Supplier Order for <?php echo esc($cycle['cycle_code']); ?>
    </button>
</div>
<?php elseif (!empty($existing_orders)): ?>
<div class="alert alert-success">
    <i class="fas fa-check-circle me-1"></i> <?php echo count($existing_orders); ?> supplier order(s) already generated for this cycle.
</div>
<?php endif; ?>

<!-- Supplier Orders by Supplier -->
<?php if (empty($grouped)): ?>
<div class="alert alert-warning"><i class="fas fa-exclamation-triangle me-1"></i> No items found for this cycle.</div>
<?php else: ?>
<div class="card mb-4">
    <div class="card-header">
        <i class="fas fa-store me-1"></i> Consolidated Order by Supplier — <?php echo esc($cycle['cycle_code']); ?>
    </div>
    <div class="card-body">
        <?php $color_idx = 0; foreach ($grouped as $supplier => $items):
            $color = $supplier_colors[$color_idx % count($supplier_colors)];
            $subtotal = 0;
            foreach ($items as $item) { $subtotal += (float)$item['est_total']; }
            $color_idx++;
        ?>
        <h6 class="fw-bold text-<?php echo $color; ?> mb-2">
            <i class="fas fa-store me-1"></i> <?php echo esc($supplier); ?>
        </h6>
        <table class="table table-sm table-bordered mb-4">
            <thead class="table-light">
                <tr>
                    <th>Item</th>
                    <th class="text-end">Total Qty</th>
                    <th>Unit</th>
                    <th class="text-end">Est. Cost/Unit</th>
                    <th class="text-end">Est. Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <tr>
                    <td><?php echo esc($item['item_name']); ?></td>
                    <td class="text-end"><?php echo number_format((float)$item['total_qty'], 1); ?></td>
                    <td><?php echo esc($item['unit_abbr']); ?></td>
                    <td class="text-end"><?php echo (float)$item['unit_price'] > 0 ? format_peso($item['unit_price']) : '<span class="text-muted">—</span>'; ?></td>
                    <td class="text-end fw-bold"><?php echo (float)$item['est_total'] > 0 ? format_peso($item['est_total']) : '<span class="text-muted">—</span>'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light">
                <tr>
                    <td colspan="4" class="text-end fw-bold">Subtotal:</td>
                    <td class="text-end fw-bold text-primary"><?php echo format_peso($subtotal); ?></td>
                </tr>
            </tfoot>
        </table>
        <?php endforeach; ?>
    </div>
    <div class="card-footer d-flex justify-content-between align-items-center">
        <div class="fw-bold fs-5">
            Grand Total: <span class="text-primary"><?php echo format_peso($grand_total); ?></span>
        </div>
        <div>
            <?php if (!empty($existing_orders)):
                $all_draft = true;
                foreach ($existing_orders as $so) { if ($so['status'] !== 'draft') { $all_draft = false; break; } }
                if ($all_draft): ?>
            <form method="post" action="process_supplier_order.php" class="d-inline">
                <?php echo csrf_token_field(); ?>
                <input type="hidden" name="action" value="submit_all">
                <input type="hidden" name="cycle_id" value="<?php echo $selected_cycle_id; ?>">
                <button type="submit" class="btn btn-success"><i class="fas fa-paper-plane me-1"></i> Submit to Suppliers</button>
            </form>
            <?php endif; endif; ?>
        </div>
    </div>
</div>

<?php
// --- Receive Supplier Orders (shown for each submitted order) ---
if (!empty($existing_orders)):
    $submitted_orders = array();
    foreach ($existing_orders as $so) {
        if ($so['status'] === SO_SUBMITTED) { $submitted_orders[] = $so; }
    }
    if (!empty($submitted_orders)):
?>
<div class="card mb-4 border-success">
    <div class="card-header bg-success text-white">
        <i class="fas fa-truck-ramp-box me-1"></i> Receive Supplier Orders
    </div>
    <div class="card-body">
        <p class="text-muted small mb-3">Mark each supplier order as received once the goods have arrived.</p>
        <?php foreach ($submitted_orders as $so): ?>
        <div class="d-flex justify-content-between align-items-center border rounded p-3 mb-2">
            <div>
                <strong class="me-2"><?php echo esc($so['supplier_name']); ?></strong>
                <span class="badge bg-secondary me-2"><?php echo esc($so['order_code']); ?></span>
                <span class="text-muted small">Total: <?php echo format_peso($so['total_amount']); ?></span>
            </div>
            <form method="post" action="process_supplier_order.php" class="d-inline"
                  onsubmit="return confirm('Mark order <?php echo esc($so['order_code']); ?> as received?');">
                <?php echo csrf_token_field(); ?>
                <input type="hidden" name="action" value="receive">
                <input type="hidden" name="supplier_order_id" value="<?php echo (int)$so['id']; ?>">
                <input type="hidden" name="cycle_id" value="<?php echo $selected_cycle_id; ?>">
                <button type="submit" class="btn btn-success btn-sm">
                    <i class="fas fa-box-open me-1"></i> Mark as Received
                </button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; endif; ?>
<?php endif; ?>

<!-- Generate Order Modal -->
<div class="modal fade" id="generateOrderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-truck me-1"></i> Generate Supplier Order</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="process_supplier_order.php">
                <?php echo csrf_token_field(); ?>
                <input type="hidden" name="action" value="generate">
                <input type="hidden" name="cycle_id" value="<?php echo $selected_cycle_id; ?>">
                <div class="modal-body">
                    <p>This will consolidate all <strong>priced orders</strong> for <strong><?php echo esc($cycle['cycle_code']); ?></strong> and group them by supplier.</p>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-1"></i>
                        <strong><?php echo $total_orders; ?> orders</strong> found.
                        <?php echo $priced_count; ?> priced, <?php echo count($grouped); ?> supplier(s).
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-cog me-1"></i> Generate Now</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
