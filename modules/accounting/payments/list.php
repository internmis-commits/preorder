<?php
/**
 * Payments — Payment recording and history
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';
require_accounting();

$page_title   = 'Payment Records';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'acct_payments';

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
$payments = $selected_cycle_id ? get_payment_list($conn, $selected_cycle_id) : array();
$stats    = $selected_cycle_id ? get_payment_stats($conn, $selected_cycle_id) : array('total_collected'=>0,'pending_collection'=>0,'payment_count'=>0,'collection_rate'=>0);
$employees_with_balance = $selected_cycle_id ? get_employees_with_balance($conn, $selected_cycle_id) : array();

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<h1 class="mt-4">
    <i class="fas fa-money-bill-wave me-2"></i>Payment Records
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>/modules/accounting/dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Payments</li>
</ol>

<?php echo render_flash_messages(); ?>

<!-- Cycle Selector + Record Button -->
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
            <div class="col-md-6 text-end">
                <?php if ($cycle && !empty($employees_with_balance)): ?>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#recordPaymentModal">
                    <i class="fas fa-plus me-1"></i> Record New Payment
                </button>
                <?php endif; ?>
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
        <div class="card border-start border-success border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-check-double fa-2x text-success"></i></div>
                    <div>
                        <div class="text-muted small">Total Collected</div>
                        <div class="fs-4 fw-bold"><?php echo format_peso($stats['total_collected']); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-danger border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-clock fa-2x text-danger"></i></div>
                    <div>
                        <div class="text-muted small">Pending Collection</div>
                        <div class="fs-4 fw-bold"><?php echo format_peso($stats['pending_collection']); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-primary border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-receipt fa-2x text-primary"></i></div>
                    <div>
                        <div class="text-muted small">Payments This Cycle</div>
                        <div class="fs-4 fw-bold"><?php echo (int)$stats['payment_count']; ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-start border-info border-4 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3"><i class="fas fa-percentage fa-2x text-info"></i></div>
                    <div>
                        <div class="text-muted small">Collection Rate</div>
                        <div class="fs-4 fw-bold"><?php echo $stats['collection_rate']; ?>%</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Payment History Table -->
<div class="card mb-4">
    <div class="card-header">
        <i class="fas fa-history me-1"></i> Recent Payments — <?php echo esc($cycle['cycle_code']); ?>
    </div>
    <div class="card-body">
        <?php if (empty($payments)): ?>
        <p class="text-muted mb-0">No payments recorded for this cycle yet.</p>
        <?php else: ?>
        <table id="paymentsTable" class="table table-striped table-hover">
            <thead>
                <tr>
                    <th>Payment #</th>
                    <th>Date</th>
                    <th>Employee</th>
                    <th>Cycle</th>
                    <th class="text-end">Amount</th>
                    <th>Method</th>
                    <th>Recorded By</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $p): ?>
                <tr>
                    <td><span class="fw-bold text-primary"><?php echo esc($p['payment_code']); ?></span></td>
                    <td><?php echo format_date($p['payment_date']); ?></td>
                    <td><?php echo esc($p['employee_name']); ?></td>
                    <td><?php echo esc($p['cycle_code']); ?></td>
                    <td class="text-end"><?php echo format_peso($p['amount']); ?></td>
                    <td><?php echo payment_method_badge($p['payment_method']); ?></td>
                    <td><?php echo esc($p['recorded_by_name'], 'System'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- Record Payment Modal -->
<?php if (!empty($employees_with_balance)): ?>
<div class="modal fade" id="recordPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-money-bill me-1"></i> Record Payment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?php echo BASE_URL; ?>/modules/accounting/process_payment.php">
                <input type="hidden" name="cycle_id" value="<?php echo $selected_cycle_id; ?>">
                <div class="modal-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Employee <span class="text-danger">*</span></label>
                            <select name="preorder_id" class="form-select" required>
                                <option value="">-- Select Employee --</option>
                                <?php foreach ($employees_with_balance as $eb): ?>
                                <option value="<?php echo (int)$eb['preorder_id']; ?>" data-empid="<?php echo (int)$eb['employee_id']; ?>">
                                    <?php echo esc($eb['emp_number']); ?> — <?php echo esc($eb['full_name']); ?> (Balance: <?php echo format_peso($eb['balance_due']); ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Cycle</label>
                            <input type="text" class="form-control" value="<?php echo esc($cycle['cycle_code']); ?>" readonly>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Amount <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">&#8369;</span>
                                <input type="number" name="amount" class="form-control" step="0.01" min="0.01" placeholder="0.00" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Payment Method <span class="text-danger">*</span></label>
                            <select name="payment_method" class="form-select" required>
                                <option selected value="Cash">Cash</option>
                                <option value="Payroll Deduction">Payroll Deduction</option>
                                <option value="GCash">GCash</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Payment Date <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Reference No.</label>
                            <input type="text" name="reference_no" class="form-control" placeholder="Optional reference number">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Notes</label>
                            <input type="text" name="notes" class="form-control" placeholder="Optional notes">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-save me-1"></i> Record Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('paymentsTable')) {
        new simpleDatatables.DataTable('#paymentsTable', {
            perPage: 25,
            labels: { placeholder: "Search payments..." }
        });
    }
});
</script>

<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
