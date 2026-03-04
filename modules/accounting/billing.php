<?php
/**
 * Billing — Employee billing & unpaid balances
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_accounting();

$page_title   = 'Employee Billing';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'acct_billing';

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
$rows  = $selected_cycle_id ? get_billing_data($conn, $selected_cycle_id) : array();

// Compute summary
$total_billed_emp = count($rows);
$fully_paid  = 0;
$unpaid      = 0;
$partial     = 0;
$grand_total = 0;
$grand_paid  = 0;
$grand_outstanding = 0;
foreach ($rows as $r) {
    $order_total = (float)$r['total_amount'];
    $paid        = (float)$r['total_paid'];
    $balance     = (float)$r['balance_due'];
    $grand_total += $order_total;
    $grand_paid  += $paid;
    $grand_outstanding += ($balance > 0 ? $balance : 0);
    if ($balance <= 0.005) {
        $fully_paid++;
    } elseif ($paid > 0.005) {
        $partial++;
    } else {
        $unpaid++;
    }
}

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<h1 class="mt-4">
    <i class="fas fa-file-invoice-dollar me-2"></i>Employee Billing
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Billing</li>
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

<!-- Summary Cards -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-primary border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-users fa-2x text-primary"></i></div>
                    <div>
                        <div class="text-muted small">Total Billed Employees</div>
                        <div class="fs-4 fw-bold"><?php echo $total_billed_emp; ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-success border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-check-circle fa-2x text-success"></i></div>
                    <div>
                        <div class="text-muted small">Fully Paid</div>
                        <div class="fs-4 fw-bold"><?php echo $fully_paid; ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-danger border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-exclamation-circle fa-2x text-danger"></i></div>
                    <div>
                        <div class="text-muted small">Unpaid / Partial</div>
                        <div class="fs-4 fw-bold"><?php echo $unpaid + $partial; ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-warning border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-peso-sign fa-2x text-warning"></i></div>
                    <div>
                        <div class="text-muted small">Total Outstanding</div>
                        <div class="fs-4 fw-bold"><?php echo format_peso($grand_outstanding); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Billing Table -->
<div class="card mb-4">
    <div class="card-header">
        <i class="fas fa-file-invoice me-1"></i> Employee Billing — <?php echo esc($cycle['cycle_code']); ?>
    </div>
    <div class="card-body">
        <?php if (empty($rows)): ?>
        <p class="text-muted mb-0">No orders found for this cycle.</p>
        <?php else: ?>
        <table id="billingTable" class="table table-striped table-hover">
            <thead>
                <tr>
                    <th>Employee ID</th>
                    <th>Name</th>
                    <th>Section</th>
                    <th class="text-end">Order Total</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Balance</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r):
                    $order_total = (float)$r['total_amount'];
                    $paid    = (float)$r['total_paid'];
                    $balance = (float)$r['balance_due'];
                    $is_paid = $balance <= 0.005;
                    $is_partial = !$is_paid && $paid > 0.005;
                    $row_class = $is_paid ? '' : ($is_partial ? 'table-warning' : 'table-danger');
                ?>
                <tr class="<?php echo $row_class; ?>">
                    <td><?php echo esc($r['emp_number']); ?></td>
                    <td><?php echo esc($r['full_name']); ?></td>
                    <td><?php echo esc($r['section_name'], '—'); ?></td>
                    <td class="text-end"><?php echo format_peso($order_total); ?></td>
                    <td class="text-end text-success"><?php echo format_peso($paid); ?></td>
                    <td class="text-end<?php echo !$is_paid ? ' fw-bold text-danger' : ''; ?>"><?php echo format_peso($balance > 0 ? $balance : 0); ?></td>
                    <td class="text-center">
                        <?php if ($is_paid): ?>
                        <span class="badge bg-success">Paid</span>
                        <?php elseif ($is_partial): ?>
                        <span class="badge bg-warning text-dark">Partial</span>
                        <?php else: ?>
                        <span class="badge bg-danger">Unpaid</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?php if (!$is_paid): ?>
                        <a href="payments/list.php?cycle_id=<?php echo $selected_cycle_id; ?>" class="btn btn-outline-success btn-sm" title="Record Payment"><i class="fas fa-money-bill"></i></a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-secondary fw-bold">
                    <td colspan="3">TOTAL (<?php echo $total_billed_emp; ?> employees)</td>
                    <td class="text-end"><?php echo format_peso($grand_total); ?></td>
                    <td class="text-end text-success"><?php echo format_peso($grand_paid); ?></td>
                    <td class="text-end text-danger"><?php echo format_peso($grand_outstanding); ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('billingTable')) {
        new simpleDatatables.DataTable('#billingTable', {
            perPage: 25,
            labels: { placeholder: "Search billing..." }
        });
    }
});
</script>

<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
