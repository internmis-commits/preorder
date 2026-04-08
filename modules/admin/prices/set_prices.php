<?php
/**
 * Set Prices — Batch pricing page for current cycle
 * Admin sets prices for all ordered items
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_accounting();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// --- Get active or pricing-stage cycle ---
$cycle = get_active_cycle($conn);

// If no open cycle, check for one in received or priced stage (pricing happens after goods arrive)
if (!$cycle) {
    $stmt = db_prepare_execute($conn,
        "SELECT * FROM po_cycles WHERE status IN (?, ?, ?) ORDER BY FIELD(status, 'received', 'priced', 'pricing') LIMIT 1",
        'sss', array(CYCLE_RECEIVED, CYCLE_PRICED, CYCLE_PRICING));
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
$active_page   = 'acct_prices';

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
    <li class="breadcrumb-item"><a href="<?php echo BASE_URL . '/modules/accounting/dashboard.php'; ?>">Dashboard</a></li>
    <li class="breadcrumb-item active">Set Prices<?php echo $cycle ? ' — ' . esc($cycle['cycle_code']) : ''; ?></li>
</ol>

<!-- Link to price history -->
<div class="mb-3">
    <a href="price_history.php" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-history me-1"></i> View Price History
    </a>
</div>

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
        Last recorded supplier prices and markups are pre-filled when available.
        Review the rows below, update only what changed, then click <strong>"Save All Prices"</strong>.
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
            <?php echo csrf_token_field(); ?>
            <input type="hidden" name="cycle_id" value="<?php echo (int)$cycle['id']; ?>" />
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label for="global_markup" class="form-label fw-bold">Global Markup (&#8369;)</label>
                    <input type="number" class="form-control form-control-sm" id="global_markup" name="global_markup"
                           min="0" step="0.01" value="0.00" />
                    <div class="form-text">Used when an item-specific markup is left blank.</div>
                </div>
                <div class="col-md-8 d-flex align-items-end">
                    <div class="small text-muted">
                        Selling price is computed as <strong>SRP = Supplier Price + Markup</strong>.
                        The legacy price column is kept in sync with SRP for backward compatibility.
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Item</th>
                            <th>Category</th>
                            <th class="text-end">Total Demand</th>
                            <th>Unit</th>
                            <th class="text-end" style="width:160px">Supplier Price (&#8369;)</th>
                            <th class="text-end" style="width:140px">Markup (&#8369;)</th>
                            <th class="text-end" style="width:160px">SRP (&#8369;)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $row_num = 0; foreach ($pricing_items as $pi): $row_num++; ?>
                        <?php
                            $has_current_price = !empty($pi['price_id']);
                            $has_last_price = !empty($pi['last_price_id']) && (float)$pi['last_supplier_price'] > 0;
                            $display_supplier_price = $has_current_price
                                ? (float)$pi['current_supplier_price']
                                : ($has_last_price ? (float)$pi['last_supplier_price'] : 0);
                            $display_markup = $has_current_price
                                ? (float)$pi['current_markup']
                                : (($has_last_price && (float)$pi['last_markup'] > 0) ? (float)$pi['last_markup'] : 0);
                            $display_srp = $has_current_price
                                ? (float)$pi['current_srp']
                                : (($display_supplier_price > 0) ? ($display_supplier_price + $display_markup) : 0);
                            $status_label = 'Pending';
                            $status_class = 'bg-warning text-dark';
                            if ($has_current_price) {
                                $status_label = 'Saved';
                                $status_class = 'bg-success';
                            } elseif ($has_last_price) {
                                $status_label = 'Pre-filled';
                                $status_class = 'bg-info text-white';
                            }
                            $uses_custom_markup = $has_current_price
                                ? ((float)$pi['current_markup'] > 0)
                                : (($has_last_price && (float)$pi['last_markup'] > 0));
                        ?>
                        <tr>
                            <td><?php echo $row_num; ?></td>
                            <td class="fw-bold"><?php echo esc($pi['item_name']); ?></td>
                            <td><?php echo category_badge($pi['category_name'] ? $pi['category_name'] : 'Other'); ?></td>
                            <td class="text-end"><?php echo number_format((float)$pi['total_demand'], 1); ?></td>
                            <td><?php echo esc($pi['unit_abbr']); ?></td>
                            <td>
                                <input type="number" class="form-control form-control-sm text-end"
                                       name="supplier_prices[<?php echo (int)$pi['item_id']; ?>]"
                                       data-role="supplier-price"
                                       data-item-id="<?php echo (int)$pi['item_id']; ?>"
                                       step="0.01" min="0" placeholder="0.00"
                                       value="<?php echo $display_supplier_price > 0 ? number_format($display_supplier_price, 2, '.', '') : ''; ?>" />
                                <input type="hidden" name="prices[<?php echo (int)$pi['item_id']; ?>]"
                                       value="<?php echo $display_srp > 0 ? number_format($display_srp, 2, '.', '') : ''; ?>" />
                            </td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <input type="number" class="form-control form-control-sm text-end"
                                           name="markups[<?php echo (int)$pi['item_id']; ?>]"
                                           data-role="markup"
                                           data-item-id="<?php echo (int)$pi['item_id']; ?>"
                                           data-custom="<?php echo $uses_custom_markup ? '1' : '0'; ?>"
                                           step="0.01" min="0" placeholder="Use global"
                                           value="<?php echo $display_markup > 0 ? number_format($display_markup, 2, '.', '') : ''; ?>" />
                                    <button type="button" class="btn btn-outline-secondary" data-role="reset-markup"
                                            data-item-id="<?php echo (int)$pi['item_id']; ?>"
                                            title="Reset to Global Markup" style="display:<?php echo $uses_custom_markup ? '' : 'none'; ?>;">
                                        <i class="fas fa-undo"></i>
                                    </button>
                                </div>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm text-end bg-light"
                                       data-role="srp-preview"
                                       data-item-id="<?php echo (int)$pi['item_id']; ?>"
                                       value="<?php echo $display_srp > 0 ? number_format($display_srp, 2, '.', '') : ''; ?>"
                                       readonly />
                            </td>
                            <td>
                                <span class="badge <?php echo $status_class; ?>"><?php echo $status_label; ?></span>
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

<?php if ($cycle && !empty($pricing_items)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var globalMarkupInput = document.getElementById('global_markup');

    function toNumber(value) {
        var parsed = parseFloat(value);
        return isNaN(parsed) ? 0 : parsed;
    }

    /** Show/hide the per-row reset button based on custom flag */
    function syncResetButton(itemId) {
        var markupInput = document.querySelector('[data-role="markup"][data-item-id="' + itemId + '"]');
        var resetBtn = document.querySelector('[data-role="reset-markup"][data-item-id="' + itemId + '"]');
        if (!markupInput || !resetBtn) return;
        resetBtn.style.display = (markupInput.getAttribute('data-custom') === '1') ? '' : 'none';
    }

    function updateRow(itemId) {
        var supplierInput = document.querySelector('[data-role="supplier-price"][data-item-id="' + itemId + '"]');
        var markupInput = document.querySelector('[data-role="markup"][data-item-id="' + itemId + '"]');
        var previewInput = document.querySelector('[data-role="srp-preview"][data-item-id="' + itemId + '"]');
        var legacyInput = document.querySelector('input[name="prices[' + itemId + ']"]');

        if (!supplierInput || !markupInput || !previewInput || !legacyInput) return;

        var supplierPrice = toNumber(supplierInput.value);
        var markupValue = toNumber(markupInput.value);
        var srp = supplierPrice + markupValue;

        previewInput.value = srp > 0 ? srp.toFixed(2) : '';
        legacyInput.value = srp > 0 ? srp.toFixed(2) : '';
    }

    /** Apply global markup to all non-custom rows and recalculate */
    function applyGlobalMarkup() {
        var globalVal = toNumber(globalMarkupInput.value);
        var markupInputs = document.querySelectorAll('[data-role="markup"]');
        for (var i = 0; i < markupInputs.length; i++) {
            var inp = markupInputs[i];
            if (inp.getAttribute('data-custom') !== '1') {
                inp.value = globalVal > 0 ? globalVal.toFixed(2) : '0.00';
            }
            updateRow(inp.getAttribute('data-item-id'));
        }
    }

    function refreshAllRows() {
        var supplierInputs = document.querySelectorAll('[data-role="supplier-price"]');
        for (var i = 0; i < supplierInputs.length; i++) {
            var itemId = supplierInputs[i].getAttribute('data-item-id');
            syncResetButton(itemId);
            updateRow(itemId);
        }
    }

    // Global markup change: auto-fill non-custom rows
    if (globalMarkupInput) {
        globalMarkupInput.addEventListener('input', applyGlobalMarkup);
    }

    // Supplier price row input
    var supplierInputs = document.querySelectorAll('[data-role="supplier-price"]');
    for (var i = 0; i < supplierInputs.length; i++) {
        supplierInputs[i].addEventListener('input', function () {
            updateRow(this.getAttribute('data-item-id'));
        });
    }

    // Markup row manual edit: mark as custom override
    var markupInputs = document.querySelectorAll('[data-role="markup"]');
    for (var i = 0; i < markupInputs.length; i++) {
        markupInputs[i].addEventListener('input', function () {
            this.setAttribute('data-custom', '1');
            var itemId = this.getAttribute('data-item-id');
            syncResetButton(itemId);
            updateRow(itemId);
        });
    }

    // Per-row "Reset to Global" buttons
    var resetBtns = document.querySelectorAll('[data-role="reset-markup"]');
    for (var i = 0; i < resetBtns.length; i++) {
        resetBtns[i].addEventListener('click', function () {
            var itemId = this.getAttribute('data-item-id');
            var inp = document.querySelector('[data-role="markup"][data-item-id="' + itemId + '"]');
            if (!inp) return;
            inp.setAttribute('data-custom', '0');
            var globalVal = toNumber(globalMarkupInput.value);
            inp.value = globalVal > 0 ? globalVal.toFixed(2) : '0.00';
            syncResetButton(itemId);
            updateRow(itemId);
        });
    }

    refreshAllRows();
});
</script>
<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
