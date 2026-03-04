<?php
/**
 * Weekly Cycles — List and manage ordering cycles
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// --- Fetch data ---
$cycles = get_all_cycles($conn);

// Pre-compute next cycle dates — all derived from the next Monday
$next_monday   = date('Y-m-d', strtotime('next monday'));
$monday_ts     = strtotime($next_monday);
$next_friday   = date('Y-m-d', strtotime('+4 days', $monday_ts));  // Monday + 4 days
$next_wed      = date('Y-m-d', strtotime('+2 days', $monday_ts));  // Monday + 2 days
$next_thu      = date('Y-m-d', strtotime('+3 days', $monday_ts));  // Monday + 3 days
$next_sat      = date('Y-m-d', strtotime('+5 days', $monday_ts));  // Monday + 5 days
$next_code     = generate_cycle_code($next_monday);

// Check if there's an open cycle (disable create if so)
$active_cycle  = get_active_cycle($conn);

$page_title   = 'Weekly Cycles';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'admin_cycles';

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-calendar-week me-2"></i>Weekly Cycles
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Weekly Cycles</li>
</ol>

<!-- Create Cycle Button -->
<div class="mb-3">
    <?php if ($active_cycle): ?>
    <button class="btn btn-primary" disabled title="Close the current cycle first">
        <i class="fas fa-plus me-1"></i> Create New Cycle
    </button>
    <span class="text-muted ms-2 small">Close <strong><?php echo esc($active_cycle['cycle_code']); ?></strong> first to create a new one.</span>
    <?php else: ?>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createCycleModal">
        <i class="fas fa-plus me-1"></i> Create New Cycle
    </button>
    <?php endif; ?>
</div>

<!-- Cycles Table -->
<div class="card mb-4">
    <div class="card-header">
        <i class="fas fa-table me-1"></i> All Cycles
    </div>
    <div class="card-body">
        <table id="cyclesTable" class="table table-hover table-bordered">
            <thead class="table-light">
                <tr>
                    <th>Cycle Code</th>
                    <th>Period</th>
                    <th>Cutoff</th>
                    <th>Pricing Deadline</th>
                    <th>Delivery</th>
                    <th class="text-center">Orders</th>
                    <th>Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($cycles as $c): ?>
                <tr>
                    <td class="fw-bold"><?php echo esc($c['cycle_code']); ?></td>
                    <td><?php echo format_date($c['start_date'], 'M j') . ' – ' . format_date($c['end_date'], 'M j'); ?></td>
                    <td><?php echo format_date($c['cutoff_date'], 'M j (D)'); ?></td>
                    <td><?php echo $c['pricing_deadline'] ? format_date($c['pricing_deadline'], 'M j (D)') : '—'; ?></td>
                    <td><?php echo $c['delivery_date'] ? format_date($c['delivery_date'], 'M j (D)') : '—'; ?></td>
                    <td class="text-center">
                        <span class="badge <?php echo (int)$c['order_count'] > 0 ? 'bg-primary' : 'bg-secondary'; ?>">
                            <?php echo (int)$c['order_count']; ?>
                        </span>
                    </td>
                    <td><?php echo cycle_status_badge($c['status']); ?></td>
                    <td class="text-center">
                        <?php if ($c['status'] === CYCLE_OPEN): ?>
                        <form method="post" action="process.php" class="d-inline"
                              onsubmit="return confirm('Close this cycle? Employees will no longer be able to order.');">
                            <input type="hidden" name="action" value="update_status" />
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                            <input type="hidden" name="new_status" value="<?php echo CYCLE_CLOSED; ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-warning me-1" title="Close Cycle">
                                <i class="fas fa-lock"></i>
                            </button>
                        </form>
                        <?php elseif ($c['status'] === CYCLE_CLOSED): ?>
                        <form method="post" action="process.php" class="d-inline">
                            <input type="hidden" name="action" value="update_status" />
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                            <input type="hidden" name="new_status" value="<?php echo CYCLE_PRICING; ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-info me-1" title="Move to Pricing">
                                <i class="fas fa-tags"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                        <a href="../orders/list.php?cycle_id=<?php echo (int)$c['id']; ?>"
                           class="btn btn-sm btn-outline-primary" title="View Orders">
                            <i class="fas fa-eye"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ===== CREATE CYCLE MODAL ===== -->
<div class="modal fade" id="createCycleModal" tabindex="-1" aria-labelledby="createCycleModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="process.php">
                <input type="hidden" name="action" value="create" />
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="createCycleModalLabel">
                        <i class="fas fa-plus-circle me-1"></i> Create New Cycle
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Cycle Code</label>
                        <input type="text" class="form-control" value="<?php echo esc($next_code); ?>" readonly />
                        <small class="text-muted">Auto-generated from start date</small>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Start Date (Monday)</label>
                            <input type="date" class="form-control" name="start_date" value="<?php echo $next_monday; ?>" required />
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">End Date (Friday)</label>
                            <input type="date" class="form-control" name="end_date" value="<?php echo $next_friday; ?>" required />
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Cutoff Date (Wednesday)</label>
                        <input type="date" class="form-control" name="cutoff_date" value="<?php echo $next_wed; ?>" required />
                        <small class="text-muted">Employees cannot order after this date</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Pricing Deadline (Thursday)</label>
                        <input type="date" class="form-control" name="pricing_deadline" value="<?php echo $next_thu; ?>" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Expected Delivery (Saturday)</label>
                        <input type="date" class="form-control" name="delivery_date" value="<?php echo $next_sat; ?>" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Notes (optional)</label>
                        <textarea class="form-control" name="notes" rows="2" placeholder="Any notes for this cycle..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> Create Cycle
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var table = document.getElementById('cyclesTable');
    if (table && typeof simpleDatatables !== 'undefined') {
        new simpleDatatables.DataTable(table, { perPage: 10, searchable: true, sortable: true });
    }
});
</script>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
