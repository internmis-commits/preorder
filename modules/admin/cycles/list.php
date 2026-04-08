<?php
/**
 * Weekly Cycles — List and manage ordering cycles
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin_or_accounting();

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
$active_page   = 'acct_cycles';
$can_force_edit = ($current_role === ROLE_ADMIN);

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
    <li class="breadcrumb-item"><a href="../../accounting/dashboard.php">Dashboard</a></li>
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
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#cycleModal" data-mode="create">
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
                        <?php if ($c['status'] === CYCLE_OPEN || $can_force_edit): ?>
                        <button type="button"
                            class="btn btn-sm btn-outline-secondary me-1 js-edit-cycle"
                                title="Edit Cycle"
                                data-bs-toggle="modal"
                                data-bs-target="#cycleModal"
                                data-mode="edit"
                                data-cycle-id="<?php echo (int)$c['id']; ?>"
                                data-cycle-code="<?php echo htmlspecialchars((string)$c['cycle_code'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-start-date="<?php echo htmlspecialchars(substr((string)$c['start_date'], 0, 10), ENT_QUOTES, 'UTF-8'); ?>"
                                data-end-date="<?php echo htmlspecialchars(substr((string)$c['end_date'], 0, 10), ENT_QUOTES, 'UTF-8'); ?>"
                                data-cutoff-date="<?php echo htmlspecialchars(substr((string)$c['cutoff_date'], 0, 10), ENT_QUOTES, 'UTF-8'); ?>"
                                data-pricing-deadline="<?php echo htmlspecialchars(substr((string)$c['pricing_deadline'], 0, 10), ENT_QUOTES, 'UTF-8'); ?>"
                                data-delivery-date="<?php echo htmlspecialchars(substr((string)$c['delivery_date'], 0, 10), ENT_QUOTES, 'UTF-8'); ?>"
                                data-notes="<?php echo htmlspecialchars((string)$c['notes'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-status="<?php echo htmlspecialchars((string)$c['status'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-order-count="<?php echo (int)$c['order_count']; ?>">
                            <i class="fas fa-pen me-1"></i>Edit
                        </button>
                        <?php endif; ?>
                        <?php if ($c['status'] === CYCLE_OPEN): ?>
                        <form method="post" action="process.php" class="d-inline"
                              onsubmit="return confirm('Close this cycle? Employees will no longer be able to order.');">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="action" value="update_status" />
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                            <input type="hidden" name="new_status" value="<?php echo CYCLE_CLOSED; ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-warning me-1" title="Close Cycle — stop employee ordering">
                                <i class="fas fa-lock me-1"></i>Close Cycle
                            </button>
                        </form>
                        <?php elseif ($c['status'] === CYCLE_CLOSED): ?>
                                                <form method="post" action="process.php" class="d-inline"
                                                            onsubmit="return confirm('Re-open this cycle? Submitted orders will become editable again.');">
                                                        <?php echo csrf_token_field(); ?>
                                                        <input type="hidden" name="action" value="update_status" />
                                                        <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                                                        <input type="hidden" name="new_status" value="<?php echo CYCLE_OPEN; ?>" />
                                                        <button type="submit" class="btn btn-sm btn-outline-secondary me-1" title="Back to Open">
                                                                <i class="fas fa-undo"></i>
                                                        </button>
                                                </form>
                        <a href="../../accounting/supplier_order.php?cycle_id=<?php echo (int)$c['id']; ?>"
                           class="btn btn-sm btn-outline-info me-1"
                           title="Open Supplier Order Page">
                            <i class="fas fa-file-invoice me-1"></i>Generate Supplier Order
                        </a>
                        <?php elseif ($c['status'] === CYCLE_SUPPLIER_ORDERED): ?>
                                                <form method="post" action="process.php" class="d-inline"
                                                            onsubmit="return confirm('Move this cycle back to Closed?');">
                                                        <?php echo csrf_token_field(); ?>
                                                        <input type="hidden" name="action" value="update_status" />
                                                        <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                                                        <input type="hidden" name="new_status" value="<?php echo CYCLE_CLOSED; ?>" />
                                                        <button type="submit" class="btn btn-sm btn-outline-secondary me-1" title="Back to Closed">
                                                                <i class="fas fa-undo"></i>
                                                        </button>
                                                </form>
                        <form method="post" action="process.php" class="d-inline"
                              onsubmit="return confirm('Mark as Received? Confirm that items have been delivered by the supplier.');">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="action" value="update_status" />
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                            <input type="hidden" name="new_status" value="<?php echo CYCLE_RECEIVED; ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-success me-1" title="Mark as Received from Supplier">
                                <i class="fas fa-truck-ramp-box me-1"></i>Mark as Received
                            </button>
                        </form>
                        <?php elseif ($c['status'] === CYCLE_RECEIVED): ?>
                        <form method="post" action="process.php" class="d-inline"
                              onsubmit="return confirm('Move this cycle back to Supplier Ordered?');">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="action" value="update_status" />
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                            <input type="hidden" name="new_status" value="<?php echo CYCLE_SUPPLIER_ORDERED; ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-secondary me-1" title="Back to Supplier Ordered">
                                <i class="fas fa-undo"></i>
                            </button>
                        </form>
                        <a href="../prices/set_prices.php" class="btn btn-sm btn-outline-warning me-1" title="Set supplier prices and SRP">
                            <i class="fas fa-tags me-1"></i>Update Prices
                        </a>
                        <form method="post" action="process.php" class="d-inline"
                              onsubmit="return confirm('Mark as Priced? Ensure all items have supplier prices and SRP set.');">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="action" value="update_status" />
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                            <input type="hidden" name="new_status" value="<?php echo CYCLE_PRICED; ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-success me-1" title="Confirm pricing is done">
                                <i class="fas fa-check-double me-1"></i>Mark as Priced
                            </button>
                        </form>
                        <?php elseif ($c['status'] === CYCLE_PRICED): ?>
                        <form method="post" action="process.php" class="d-inline"
                              onsubmit="return confirm('Move this cycle back to Received?');">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="action" value="update_status" />
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                            <input type="hidden" name="new_status" value="<?php echo CYCLE_RECEIVED; ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-secondary me-1" title="Back to Received">
                                <i class="fas fa-undo"></i>
                            </button>
                        </form>
                        <a href="../../accounting/deliveries/list.php" class="btn btn-sm btn-outline-primary me-1" title="Encode actual delivered quantities">
                            <i class="fas fa-clipboard-list me-1"></i>Encode Actuals
                        </a>
                        <form method="post" action="process.php" class="d-inline"
                              onsubmit="return confirm('Finalize actual quantities? Ensure all actual delivered values have been encoded.');">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="action" value="update_status" />
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                            <input type="hidden" name="new_status" value="<?php echo CYCLE_ACTUALS_ENCODED; ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-info me-1" title="Confirm actuals are encoded">
                                <i class="fas fa-check-square me-1"></i>Finalize Actuals
                            </button>
                        </form>
                        <?php elseif ($c['status'] === CYCLE_ACTUALS_ENCODED): ?>
                                                <form method="post" action="process.php" class="d-inline"
                                                            onsubmit="return confirm('Move this cycle back to Priced?');">
                                                        <?php echo csrf_token_field(); ?>
                                                        <input type="hidden" name="action" value="update_status" />
                                                        <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                                                        <input type="hidden" name="new_status" value="<?php echo CYCLE_PRICED; ?>" />
                                                        <button type="submit" class="btn btn-sm btn-outline-secondary me-1" title="Back to Priced">
                                                                <i class="fas fa-undo"></i>
                                                        </button>
                                                </form>
                        <form method="post" action="process.php" class="d-inline"
                              onsubmit="return confirm('Complete this cycle? This marks it as fully done.');">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="action" value="update_status" />
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                            <input type="hidden" name="new_status" value="<?php echo CYCLE_COMPLETED; ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-secondary me-1" title="Complete Cycle">
                                <i class="fas fa-flag-checkered me-1"></i>Mark as Completed
                            </button>
                        </form>
                        <?php elseif ($c['status'] === CYCLE_DELIVERED): ?>
                        <!-- Legacy: cycle in old 'delivered' status — allow transition to received or completed -->
                        <form method="post" action="process.php" class="d-inline"
                              onsubmit="return confirm('Complete this cycle? This marks it as fully done.');">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="action" value="update_status" />
                            <input type="hidden" name="cycle_id" value="<?php echo (int)$c['id']; ?>" />
                            <input type="hidden" name="new_status" value="<?php echo CYCLE_COMPLETED; ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-secondary me-1" title="Complete Cycle">
                                <i class="fas fa-flag-checkered me-1"></i>Mark as Completed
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

<!-- ===== CREATE / EDIT CYCLE MODAL ===== -->
<div class="modal fade" id="cycleModal" tabindex="-1" aria-labelledby="cycleModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="process.php" id="cycleForm">
                <?php echo csrf_token_field(); ?>
                <input type="hidden" name="action" value="create" id="cycle_action" />
                <input type="hidden" name="cycle_id" value="" id="cycle_id" />
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="cycleModalLabel">
                        <i class="fas fa-calendar-week me-1"></i> <span id="cycleModalLabelText">Create New Cycle</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning d-none" id="cycleOrderSafetyNotice" role="alert">
                        This cycle already has orders. For safety, Cycle Code, Start Date, End Date, and Cutoff Date cannot be changed.
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="cycle_code_input">Cycle Code</label>
                        <input type="text" class="form-control" id="cycle_code_input" name="cycle_code" value="<?php echo esc($next_code); ?>" maxlength="50" required />
                        <small class="text-muted">Use a unique cycle code.</small>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold" id="label_start_date" for="cycle_start_date">START DATE (MONDAY)</label>
                            <input type="date" class="form-control" id="cycle_start_date" name="start_date" value="<?php echo $next_monday; ?>" required />
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold" id="label_end_date" for="cycle_end_date">END DATE (FRIDAY)</label>
                            <input type="date" class="form-control" id="cycle_end_date" name="end_date" value="<?php echo $next_friday; ?>" required />
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold" id="label_cutoff_date" for="cycle_cutoff_date">CUTOFF DATE (WEDNESDAY)</label>
                        <input type="date" class="form-control" id="cycle_cutoff_date" name="cutoff_date" value="<?php echo $next_wed; ?>" required />
                        <small class="text-muted">Employees cannot order after this date</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold" id="label_pricing_deadline" for="cycle_pricing_deadline">PRICING DEADLINE (THURSDAY)</label>
                        <input type="date" class="form-control" id="cycle_pricing_deadline" name="pricing_deadline" value="<?php echo $next_thu; ?>" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold" id="label_delivery_date" for="cycle_delivery_date">DELIVERY DATE (SATURDAY)</label>
                        <input type="date" class="form-control" id="cycle_delivery_date" name="delivery_date" value="<?php echo $next_sat; ?>" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="cycle_notes">Notes (optional)</label>
                        <textarea class="form-control" id="cycle_notes" name="notes" rows="2" placeholder="Any notes for this cycle..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="cycleSubmitBtn">
                        <i class="fas fa-save me-1"></i> <span id="cycleSubmitText">Create Cycle</span>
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

    var defaults = {
        cycleCode: <?php echo json_encode((string)$next_code); ?>,
        startDate: <?php echo json_encode((string)$next_monday); ?>,
        endDate: <?php echo json_encode((string)$next_friday); ?>,
        cutoffDate: <?php echo json_encode((string)$next_wed); ?>,
        pricingDeadline: <?php echo json_encode((string)$next_thu); ?>,
        deliveryDate: <?php echo json_encode((string)$next_sat); ?>
    };

    var weekdays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    var dateFieldMap = {
        start_date: { input: document.getElementById('cycle_start_date'), label: document.getElementById('label_start_date'), base: 'START DATE' },
        end_date: { input: document.getElementById('cycle_end_date'), label: document.getElementById('label_end_date'), base: 'END DATE' },
        cutoff_date: { input: document.getElementById('cycle_cutoff_date'), label: document.getElementById('label_cutoff_date'), base: 'CUTOFF DATE' },
        pricing_deadline: { input: document.getElementById('cycle_pricing_deadline'), label: document.getElementById('label_pricing_deadline'), base: 'PRICING DEADLINE' },
        delivery_date: { input: document.getElementById('cycle_delivery_date'), label: document.getElementById('label_delivery_date'), base: 'DELIVERY DATE' }
    };

    function parseIsoDate(value) {
        if (!value || value.length !== 10) {
            return null;
        }
        var parts = value.split('-');
        if (parts.length !== 3) {
            return null;
        }
        var year = parseInt(parts[0], 10);
        var month = parseInt(parts[1], 10) - 1;
        var day = parseInt(parts[2], 10);
        var d = new Date(year, month, day);
        if (isNaN(d.getTime())) {
            return null;
        }
        return d;
    }

    function weekdayText(isoDate) {
        var d = parseIsoDate(isoDate);
        if (!d) {
            return '—';
        }
        return weekdays[d.getDay()].toUpperCase();
    }

    function refreshWeekdayLabels() {
        for (var key in dateFieldMap) {
            if (!dateFieldMap.hasOwnProperty(key)) {
                continue;
            }
            var item = dateFieldMap[key];
            item.label.textContent = item.base + ' (' + weekdayText(item.input.value) + ')';
        }
    }

    function setCreateMode() {
        var safetyNotice = document.getElementById('cycleOrderSafetyNotice');
        document.getElementById('cycle_action').value = 'create';
        document.getElementById('cycle_id').value = '';
        document.getElementById('cycleModalLabelText').textContent = 'Create New Cycle';
        document.getElementById('cycleSubmitText').textContent = 'Create Cycle';

        document.getElementById('cycle_code_input').value = defaults.cycleCode;
        document.getElementById('cycle_code_input').readOnly = true;
        safetyNotice.classList.add('d-none');
        dateFieldMap.start_date.input.value = defaults.startDate;
        dateFieldMap.end_date.input.value = defaults.endDate;
        dateFieldMap.cutoff_date.input.value = defaults.cutoffDate;
        dateFieldMap.pricing_deadline.input.value = defaults.pricingDeadline;
        dateFieldMap.delivery_date.input.value = defaults.deliveryDate;
        dateFieldMap.start_date.input.readOnly = false;
        dateFieldMap.end_date.input.readOnly = false;
        dateFieldMap.cutoff_date.input.readOnly = false;
        dateFieldMap.pricing_deadline.input.readOnly = false;
        dateFieldMap.delivery_date.input.readOnly = false;
        document.getElementById('cycle_notes').value = '';
        refreshWeekdayLabels();
    }

    function setEditMode(trigger) {
        var safetyNotice = document.getElementById('cycleOrderSafetyNotice');
        var orderCount = parseInt(trigger.getAttribute('data-order-count') || '0', 10);
        var hasOrders = (!isNaN(orderCount) && orderCount > 0);

        document.getElementById('cycle_action').value = 'update';
        document.getElementById('cycle_id').value = trigger.getAttribute('data-cycle-id') || '';
        document.getElementById('cycleModalLabelText').textContent = 'Edit Cycle';
        document.getElementById('cycleSubmitText').textContent = 'Save Changes';

        document.getElementById('cycle_code_input').value = trigger.getAttribute('data-cycle-code') || '';
        document.getElementById('cycle_code_input').readOnly = hasOrders;
        dateFieldMap.start_date.input.value = trigger.getAttribute('data-start-date') || '';
        dateFieldMap.end_date.input.value = trigger.getAttribute('data-end-date') || '';
        dateFieldMap.cutoff_date.input.value = trigger.getAttribute('data-cutoff-date') || '';
        dateFieldMap.pricing_deadline.input.value = trigger.getAttribute('data-pricing-deadline') || '';
        dateFieldMap.delivery_date.input.value = trigger.getAttribute('data-delivery-date') || '';
        dateFieldMap.start_date.input.readOnly = hasOrders;
        dateFieldMap.end_date.input.readOnly = hasOrders;
        dateFieldMap.cutoff_date.input.readOnly = hasOrders;
        dateFieldMap.pricing_deadline.input.readOnly = false;
        dateFieldMap.delivery_date.input.readOnly = false;
        document.getElementById('cycle_notes').value = trigger.getAttribute('data-notes') || '';

        if (hasOrders) {
            safetyNotice.classList.remove('d-none');
        } else {
            safetyNotice.classList.add('d-none');
        }
        refreshWeekdayLabels();
    }

    function validateCycleForm() {
        var startDate = dateFieldMap.start_date.input.value;
        var endDate = dateFieldMap.end_date.input.value;
        var cutoffDate = dateFieldMap.cutoff_date.input.value;
        var pricingDeadline = dateFieldMap.pricing_deadline.input.value;
        var deliveryDate = dateFieldMap.delivery_date.input.value;

        if (!startDate || !endDate || !cutoffDate) {
            alert('Start date, end date, and cutoff date are required.');
            return false;
        }
        if (startDate >= endDate) {
            alert('Start date must be before end date.');
            return false;
        }
        if (cutoffDate < startDate || cutoffDate > endDate) {
            alert('Cutoff date must be within the cycle period.');
            return false;
        }
        if (pricingDeadline && pricingDeadline <= cutoffDate) {
            alert('Pricing deadline must be after cutoff date.');
            return false;
        }
        if (deliveryDate && deliveryDate <= endDate) {
            alert('Delivery date must be after end date.');
            return false;
        }
        return true;
    }

    for (var key in dateFieldMap) {
        if (dateFieldMap.hasOwnProperty(key)) {
            dateFieldMap[key].input.addEventListener('change', refreshWeekdayLabels);
        }
    }

    var cycleModal = document.getElementById('cycleModal');
    if (cycleModal) {
        cycleModal.addEventListener('show.bs.modal', function(event) {
            var trigger = event.relatedTarget;
            var mode = trigger ? trigger.getAttribute('data-mode') : 'create';
            if (mode === 'edit') {
                setEditMode(trigger);
            } else {
                setCreateMode();
            }
        });
    }

    var cycleForm = document.getElementById('cycleForm');
    if (cycleForm) {
        cycleForm.addEventListener('submit', function(event) {
            if (!validateCycleForm()) {
                event.preventDefault();
            }
        });
    }

    refreshWeekdayLabels();

    // ============================================================
    // MANAGE CYCLE ITEMS — Modal Logic
    // ============================================================
    var _currentCycleId = 0;
    var _availableItems = [];
    var _selectedItemId = null;

    var elSearchInput = document.getElementById('itemSearchInput');
    var elSearchSelect = document.getElementById('itemSearchSelect');
    var elBtnAdd = document.getElementById('btnAddItem');
    var elBtnAddAll = document.getElementById('btnAddAll');
    var elItemsBody = document.getElementById('cycleItemsBody');
    var elItemsTable = document.getElementById('cycleItemsTable');
    var elItemsLoading = document.getElementById('itemsLoading');
    var elItemsEmpty = document.getElementById('itemsEmpty');
    var elItemsCount = document.getElementById('itemsCount');
    var elCycleCode = document.getElementById('itemsCycleCode');

    function ciAjax(params, callback) {
        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'process.php', true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.onload = function() {
            if (xhr.status === 200) {
                try { callback(JSON.parse(xhr.responseText)); }
                catch(e) { callback({success: false, message: 'Invalid server response'}); }
            } else {
                callback({success: false, message: 'Request failed'});
            }
        };
        xhr.onerror = function() { callback({success: false, message: 'Network error'}); };
        // add CSRF
        params += '&_csrf_token=' + encodeURIComponent(document.querySelector('input[name=\"_csrf_token\"]').value);
        xhr.send(params);
    }

    function ciLoadItems() {
        elItemsLoading.classList.remove('d-none');
        elItemsTable.classList.add('d-none');
        elItemsEmpty.classList.add('d-none');
        ciAjax('action=get_cycle_items&cycle_id=' + _currentCycleId, function(res) {
            elItemsLoading.classList.add('d-none');
            if (!res.success) { alert(res.message); return; }
            _availableItems = res.available || [];
            var items = res.items || [];
            elItemsBody.innerHTML = '';
            if (items.length === 0) {
                elItemsEmpty.classList.remove('d-none');
                elItemsTable.classList.add('d-none');
            } else {
                elItemsEmpty.classList.add('d-none');
                elItemsTable.classList.remove('d-none');
                for (var i = 0; i < items.length; i++) {
                    var it = items[i];
                    var tr = document.createElement('tr');
                    tr.innerHTML = '<td>' + (i + 1) + '</td>'
                        + '<td><code>' + escHtml(it.item_code) + '</code></td>'
                        + '<td>' + escHtml(it.item_name) + '</td>'
                        + '<td>' + escHtml(it.category_name || '') + '</td>'
                        + '<td>' + escHtml(it.unit_abbr || '') + '</td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger js-remove-ci" data-item-id="' + it.item_id + '"><i class="fas fa-trash"></i></button></td>';
                    elItemsBody.appendChild(tr);
                }
            }
            elItemsCount.textContent = items.length + ' item(s) in this cycle, ' + _availableItems.length + ' available to add';
            ciResetSearch();
        });
    }

    function ciResetSearch() {
        elSearchInput.value = '';
        elSearchSelect.classList.add('d-none');
        elSearchSelect.innerHTML = '';
        elBtnAdd.disabled = true;
        _selectedItemId = null;
    }

    function escHtml(str) {
        var d = document.createElement('div');
        d.appendChild(document.createTextNode(str));
        return d.innerHTML;
    }

    // Search-as-you-type
    elSearchInput.addEventListener('input', function() {
        var q = this.value.toLowerCase().trim();
        elSearchSelect.innerHTML = '';
        _selectedItemId = null;
        elBtnAdd.disabled = true;
        if (q.length < 1) {
            elSearchSelect.classList.add('d-none');
            return;
        }
        var matches = [];
        for (var i = 0; i < _availableItems.length; i++) {
            var it = _availableItems[i];
            var haystack = (it.item_name + ' ' + it.item_code + ' ' + (it.category_name || '')).toLowerCase();
            if (haystack.indexOf(q) !== -1) {
                matches.push(it);
            }
            if (matches.length >= 20) break;
        }
        if (matches.length === 0) {
            elSearchSelect.classList.add('d-none');
            return;
        }
        for (var j = 0; j < matches.length; j++) {
            var opt = document.createElement('option');
            opt.value = matches[j].id;
            opt.textContent = matches[j].item_name + ' (' + (matches[j].category_name || 'No Category') + ') [' + matches[j].item_code + ']';
            elSearchSelect.appendChild(opt);
        }
        elSearchSelect.classList.remove('d-none');
    });

    elSearchSelect.addEventListener('change', function() {
        var sel = this.value;
        _selectedItemId = sel ? parseInt(sel, 10) : null;
        elBtnAdd.disabled = !_selectedItemId;
    });
    elSearchSelect.addEventListener('dblclick', function() {
        if (_selectedItemId) elBtnAdd.click();
    });

    elBtnAdd.addEventListener('click', function() {
        if (!_selectedItemId) return;
        elBtnAdd.disabled = true;
        ciAjax('action=add_cycle_item&cycle_id=' + _currentCycleId + '&item_id=' + _selectedItemId, function(res) {
            if (!res.success) { alert(res.message); elBtnAdd.disabled = false; return; }
            ciLoadItems();
        });
    });

    elBtnAddAll.addEventListener('click', function() {
        if (!confirm('Add ALL active items to this cycle?')) return;
        elBtnAddAll.disabled = true;
        ciAjax('action=add_all_cycle_items&cycle_id=' + _currentCycleId, function(res) {
            elBtnAddAll.disabled = false;
            if (!res.success) { alert(res.message); return; }
            alert(res.message);
            ciLoadItems();
        });
    });

    // Remove item (delegated)
    elItemsBody.addEventListener('click', function(e) {
        var btn = e.target.closest('.js-remove-ci');
        if (!btn) return;
        var itemId = btn.getAttribute('data-item-id');
        if (!confirm('Remove this item from the cycle?')) return;
        btn.disabled = true;
        ciAjax('action=remove_cycle_item&cycle_id=' + _currentCycleId + '&item_id=' + itemId, function(res) {
            if (!res.success) { alert(res.message); btn.disabled = false; return; }
            ciLoadItems();
        });
    });

    // Open modal
    document.querySelectorAll('.js-manage-items').forEach(function(btn) {
        btn.addEventListener('click', function() {
            _currentCycleId = parseInt(this.getAttribute('data-cycle-id'), 10);
            elCycleCode.textContent = this.getAttribute('data-cycle-code');
            ciLoadItems();
            var modal = new bootstrap.Modal(document.getElementById('itemsModal'));
            modal.show();
        });
    });
});
</script>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
