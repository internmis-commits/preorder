<?php
/**
 * Summary Per Employee — Accounting view
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_accounting();

$page_title   = 'Summary Per Employee';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'acct_summary_employee';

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
$rows  = $selected_cycle_id ? get_summary_per_employee($conn, $selected_cycle_id) : array();

$grand_total_items = 0;
$grand_total_amount = 0;
foreach ($rows as $r) {
    $grand_total_items  += (int)$r['item_count'];
    $grand_total_amount += (float)$r['total_amount'];
}

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<h1 class="mt-4">
    <i class="fas fa-user-tag me-2"></i>Summary Per Employee
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Per Employee</li>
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

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-table me-1"></i> Employee Order Summary — <?php echo esc($cycle['cycle_code']); ?></div>
        <span class="badge bg-primary"><?php echo count($rows); ?> Employees</span>
    </div>
    <div class="card-body">
        <?php if (empty($rows)): ?>
        <p class="text-muted mb-0">No orders found for this cycle.</p>
        <?php else: ?>
        <table id="empSummaryTable" class="table table-hover table-bordered">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Employee ID</th>
                    <th>Employee Name</th>
                    <th class="text-center">Items</th>
                    <th class="text-end">Total Amount</th>
                    <th>Order Status</th>
                    <th>Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $idx => $r): ?>
                <tr<?php echo (!empty($r['has_unpaid']) && (int)$r['has_unpaid'] === 1) ? ' class="table-danger"' : ''; ?>>
                    <td><?php echo $idx + 1; ?></td>
                    <td><?php echo esc($r['emp_number']); ?></td>
                    <td class="fw-bold"><?php echo esc($r['full_name']); ?></td>
                    <td class="text-center"><?php echo (int)$r['item_count']; ?></td>
                    <td class="text-end"><?php echo format_peso($r['total_amount']); ?></td>
                    <td><?php echo status_badge($r['status']); ?></td>
                    <td>
                        <?php if (!empty($r['has_unpaid']) && (int)$r['has_unpaid'] === 1): ?>
                        <span class="badge bg-danger"><?php echo format_peso($r['outstanding_balance']); ?> Unpaid</span>
                        <?php else: ?>
                        <span class="badge bg-success">Clear</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light">
                <tr>
                    <td colspan="3" class="text-end fw-bold">Grand Total (All <?php echo count($rows); ?> Employees):</td>
                    <td class="text-center fw-bold"><?php echo $grand_total_items; ?></td>
                    <td class="text-end fw-bold fs-5 text-primary"><?php echo format_peso($grand_total_amount); ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var table = document.getElementById('empSummaryTable');
    if (table && typeof simpleDatatables !== 'undefined') {
        new simpleDatatables.DataTable(table, { perPage: 15, searchable: true, sortable: true });
    }
});
</script>
<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
