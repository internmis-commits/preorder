<?php
/**
 * Employee Pre-Order Form
 * Dynamic item add/remove, category filtering
 * NO PRICES shown. Only item + quantity.
 * Supports: Create new order OR Edit existing order for current cycle.
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_employee();

require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';

// --- Check for active cycle ---
$cycle = get_active_cycle($conn);

$employee_id = get_current_employee_id();
$user_id     = get_current_user_id();
$ordering_state = ($cycle && $employee_id)
    ? can_employee_order($conn, $employee_id, (int)$cycle['id'])
    : array('can_order' => false, 'blocked_by' => '', 'reason' => 'There is no open ordering cycle at this time.', 'balance_amount' => 0, 'unpaid_total' => 0, 'cycle' => null, 'cutoff_passed' => false);
$can_order = ($cycle && !empty($ordering_state['can_order']));
$balance_row = $employee_id ? get_employee_balance($conn, $employee_id) : null;

// --- Categories & Items from DB ---
$categories = get_active_categories($conn);
$items      = get_active_items($conn);

// Build items JSON for JavaScript
$items_json = array();
foreach ($items as $it) {
    $items_json[] = array(
        'id'          => (int)$it['id'],
        'name'        => $it['item_name'],
        'category_id' => (int)$it['category_id'],
        'unit_abbr'   => isset($it['unit_abbr']) ? $it['unit_abbr'] : 'pcs'
    );
}

// --- Check for existing order (edit mode) ---
$existing_order = null;
$existing_items = array();
$is_edit = false;
if ($cycle && $employee_id) {
    $existing_order = get_employee_preorder($conn, $employee_id, (int)$cycle['id']);
    if ($existing_order) {
        if ($existing_order['status'] === 'pending_pricing') {
            $is_edit = true;
            $existing_items = get_preorder_items($conn, (int)$existing_order['id']);
        } else {
            $can_order = false;
            $ordering_state['can_order'] = false;
            $ordering_state['blocked_by'] = 'status';
            $ordering_state['reason'] = 'Your current pre-order can no longer be edited because it is already in ' . $existing_order['status'] . ' status.';
        }
    }
}

// Page config
$page_title   = $is_edit ? 'Edit Pre-Order' : 'New Pre-Order';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'employee_preorder';

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-cart-plus me-2"></i><?php echo $is_edit ? 'Edit Pre-Order' : 'New Pre-Order'; ?>
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active"><?php echo $is_edit ? 'Edit Pre-Order' : 'New Pre-Order'; ?></li>
</ol>

<?php if (!$can_order): ?>
<!-- No open cycle -->
<div class="card mb-4">
    <div class="card-body text-center py-5">
        <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
        <h5><?php echo in_array($ordering_state['blocked_by'], array('balance', 'debt', 'status')) ? 'Ordering Temporarily Blocked' : 'Pre-Ordering is Closed'; ?></h5>
        <p class="text-muted">
            <?php if ($ordering_state['blocked_by'] === 'balance' && $balance_row): ?>
            You have an unpaid balance of <strong><?php echo format_peso($balance_row['balance']); ?></strong>.
            Please settle your account before placing a new pre-order.
            <?php elseif ($ordering_state['blocked_by'] === 'debt'): ?>
            <?php echo esc($ordering_state['reason']); ?>
            <?php elseif ($ordering_state['blocked_by'] === 'cutoff' && $cycle): ?>
            Ordering for cycle <strong><?php echo esc($cycle['cycle_code']); ?></strong> is closed because the cutoff of
            <strong><?php echo format_date($cycle['cutoff_date'], 'l, M d, Y h:i A'); ?></strong> has passed.
            <?php elseif ($ordering_state['blocked_by'] === 'status'): ?>
            <?php echo esc($ordering_state['reason']); ?>
            <?php else: ?>
            There is no open ordering cycle at this time. Please wait for a new cycle to be opened by the admin.
            <?php endif; ?>
        </p>
        <a href="dashboard.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
        </a>
    </div>
</div>
<?php else: ?>

<!-- Cycle Info Banner -->
<div class="alert alert-info d-flex align-items-center mb-4" role="alert">
    <i class="fas fa-calendar-check fa-lg me-3"></i>
    <div>
        <strong>Cycle:</strong> <?php echo esc($cycle['cycle_code']); ?>
        (<?php echo format_date($cycle['start_date']); ?> – <?php echo format_date($cycle['end_date']); ?>) &nbsp;|&nbsp;
        <strong>Cutoff:</strong> <?php echo format_date($cycle['cutoff_date'], 'l, M d, Y'); ?> &nbsp;|&nbsp;
        <?php echo cycle_status_badge($cycle['status']); ?>
        <?php if ($is_edit): ?>
        &nbsp;|&nbsp; <span class="badge bg-info">Editing <?php echo esc($existing_order['order_code']); ?></span>
        <?php endif; ?>
    </div>
</div>

<form method="post" action="process_order.php" id="preorderForm">
    <?php echo csrf_token_field(); ?>
    <input type="hidden" name="action" value="<?php echo $is_edit ? 'update' : 'create'; ?>" />
    <input type="hidden" name="cycle_id" value="<?php echo (int)$cycle['id']; ?>" />
    <?php if ($is_edit): ?>
    <input type="hidden" name="preorder_id" value="<?php echo (int)$existing_order['id']; ?>" />
    <?php endif; ?>
    <!-- Hidden container for order items (populated by JS) -->
    <div id="hiddenItemFields"></div>

    <div class="row">
        <!-- ===== LEFT: ADD ITEM FORM ===== -->
        <div class="col-xl-4 col-lg-5">
            <div class="card mb-4 border-primary">
                <div class="card-header bg-primary text-white">
                    <i class="fas fa-plus-circle me-1"></i> Add Item to Order
                </div>
                <div class="card-body">
                    <!-- Category -->
                    <div class="mb-3">
                        <label for="categorySearch" class="form-label fw-bold">Category</label>
                        <div class="position-relative">
                            <div class="input-group">
                                <input type="text" class="form-control" id="categorySearch"
                                       placeholder="Type or select a category" autocomplete="off" />
                                <button type="button" class="btn btn-outline-secondary" id="btnToggleCategory"
                                        title="Show category options" aria-label="Show category options">
                                    <i class="fas fa-chevron-down"></i>
                                </button>
                            </div>
                            <div class="list-group position-absolute top-100 start-0 w-100 shadow-sm d-none"
                                 id="categorySuggestions"
                                 style="z-index: 1050; max-height: 220px; overflow-y: auto;"></div>
                        </div>
                        <select class="form-select d-none" id="selectCategory">
                            <option value="">— All Categories —</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo (int)$cat['id']; ?>"><?php echo esc($cat['category_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Item -->
                    <div class="mb-3">
                        <label for="itemSearch" class="form-label fw-bold">Item</label>
                        <div class="position-relative">
                            <div class="input-group">
                                <input type="text" class="form-control" id="itemSearch"
                                       placeholder="Type or select an item" autocomplete="off" />
                                <button type="button" class="btn btn-outline-secondary" id="btnToggleItem"
                                        title="Show item options" aria-label="Show item options">
                                    <i class="fas fa-chevron-down"></i>
                                </button>
                            </div>
                            <div class="list-group position-absolute top-100 start-0 w-100 shadow-sm d-none"
                                 id="itemSuggestions"
                                 style="z-index: 1050; max-height: 220px; overflow-y: auto;"></div>
                        </div>
                        <select class="form-select d-none" id="selectItem">
                            <option value="">— Select Item —</option>
                            <?php foreach ($items as $it): ?>
                            <option value="<?php echo (int)$it['id']; ?>"
                                    data-category="<?php echo (int)$it['category_id']; ?>"
                                    data-unit="<?php echo esc(isset($it['unit_abbr']) ? $it['unit_abbr'] : 'pcs'); ?>">
                                <?php echo esc($it['item_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Quantity -->
                    <div class="mb-3">
                        <label for="inputQuantity" class="form-label fw-bold">Quantity</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="inputQuantity"
                                   min="0.1" step="0.1" placeholder="e.g., 2.5" />
                            <span class="input-group-text" id="unitLabel">unit</span>
                        </div>
                    </div>
                    <!-- Add Button -->
                    <div class="d-grid">
                        <button type="button" class="btn btn-primary" id="btnAddItem">
                            <i class="fas fa-plus me-1"></i> Add to Order
                        </button>
                    </div>
                </div>
            </div>

            <!-- Notice -->
            <div class="card mb-4 bg-light">
                <div class="card-body small">
                    <i class="fas fa-info-circle text-primary me-1"></i>
                    <strong>Note:</strong> Prices are not shown during ordering.
                    Accounting will assign prices after the cutoff date.
                    You will see the computed amount once pricing is done.
                </div>
            </div>
        </div>

        <!-- ===== RIGHT: ORDER TABLE ===== -->
        <div class="col-xl-8 col-lg-7">
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <i class="fas fa-shopping-basket me-1"></i>
                        Your Order Items
                        <span class="badge bg-primary ms-2" id="itemCount"><?php echo count($existing_items); ?></span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered" id="orderTable">
                            <thead class="table-light">
                                <tr>
                                    <th width="40">#</th>
                                    <th>Item Name</th>
                                    <th width="100" class="text-end">Qty</th>
                                    <th width="80">Unit</th>
                                    <th width="60" class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody id="orderTableBody">
                                <?php if ($is_edit && !empty($existing_items)):
                                    $n = 0;
                                    foreach ($existing_items as $ei): $n++;
                                ?>
                                <tr class="order-item-row" data-item-id="<?php echo (int)$ei['item_id']; ?>" data-qty="<?php echo number_format((float)$ei['quantity'], 1, '.', ''); ?>">
                                    <td><?php echo $n; ?></td>
                                    <td><?php echo esc($ei['item_name']); ?></td>
                                    <td class="text-end"><?php echo number_format((float)$ei['quantity'], 1); ?></td>
                                    <td><?php echo esc($ei['unit_abbr']); ?></td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-danger remove-item" title="Remove">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Empty state -->
                    <div id="emptyOrderMsg" class="text-center py-4 <?php echo (!$is_edit || empty($existing_items)) ? '' : 'd-none'; ?>">
                        <i class="fas fa-shopping-cart fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No items yet. Use the form on the left to add items.</p>
                    </div>
                </div>
                <!-- Submit -->
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <div class="text-muted small">
                        <i class="fas fa-exclamation-triangle text-warning me-1"></i>
                        <?php if ($is_edit): ?>
                        Editing your existing order. Changes will replace current items.
                        <?php else: ?>
                        Once submitted, you can still edit before cutoff.
                        <?php endif; ?>
                    </div>
                    <button type="submit" class="btn btn-success btn-lg" id="btnSubmitOrder">
                        <i class="fas fa-paper-plane me-1"></i> <?php echo $is_edit ? 'Update Pre-Order' : 'Submit Pre-Order'; ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Items data for JS -->
<script>
var poItemsData = <?php echo json_encode($items_json); ?>;
</script>

<?php endif; // end $can_order ?>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
