<?php
/**
 * Record Delivery — Input actual quantities and finalize delivery
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';
require_accounting();

$preorder_id = isset($_GET['preorder_id']) ? (int)$_GET['preorder_id'] : 0;
$current_user = get_current_user_name();
$current_user_id = get_current_user_id();
$current_role = get_current_user_type();
$active_page = 'accounting_deliveries';
$content_container_classes = 'container-fluid px-3 px-lg-3';

// --- Fetch preorder and items ---
$preorder = $preorder_id ? get_preorder_detail($conn, $preorder_id) : null;
if (!$preorder) {
    set_flash('error', 'Preorder not found.');
    header('Location: list.php');
    exit;
}

$items = get_preorder_items($conn, $preorder_id);
if (empty($items)) {
    set_flash('error', 'This preorder has no items.');
    header('Location: list.php');
    exit;
}

$cycle_price_map = array();
$cycle_prices = get_cycle_prices($conn, (int)$preorder['cycle_id']);
foreach ($cycle_prices as $price_row) {
    $cycle_price_map[(int)$price_row['item_id']] = isset($price_row['srp']) && $price_row['srp'] !== null
        ? (float)$price_row['srp']
        : (float)$price_row['price'];
}

// Get delivery status
$delivery_status = get_preorder_delivery_status($conn, $preorder_id);

// --- POST: Record delivery and/or finalize ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = isset($_POST['_csrf_token']) ? $_POST['_csrf_token'] : '';
    if (!validate_csrf_token($csrf_token)) {
        set_flash('error', 'Invalid request token.');
        header('Location: record.php?preorder_id=' . $preorder_id);
        exit;
    }

    $action = isset($_POST['action']) ? trim($_POST['action']) : '';
    $delivery_notes = isset($_POST['delivery_notes']) ? trim($_POST['delivery_notes']) : '';

    // --- Record actual quantities ---
    if ($action === 'record_actuals') {
        $actuals = array();
        foreach ($items as $item) {
            $item_id = (int)$item['id'];
            $actual_qty = isset($_POST['actual_quantity_' . $item_id]) ? (float)$_POST['actual_quantity_' . $item_id] : (float)$item['quantity'];
            $actual_price = isset($_POST['srp_price_' . $item_id]) ? (float)$_POST['srp_price_' . $item_id] : (float)$item['unit_price'];
            $actuals[$item_id] = array('quantity' => $actual_qty, 'unit_price' => $actual_price);
        }

        $result = record_delivery_receipt($conn, $preorder_id, $actuals, $delivery_notes);
        if ($result['success']) {
            set_flash('success', $result['message']);
        } else {
            set_flash('error', $result['message']);
        }
        header('Location: record.php?preorder_id=' . $preorder_id);
        exit;
    }

    // --- Finalize delivery ---
    if ($action === 'finalize') {
        $result = finalize_delivery($conn, $preorder_id, $current_user_id);
        if ($result['success']) {
            set_flash('success', $result['message'] . ' Debt record created.');
        } else {
            set_flash('error', $result['message']);
        }
        header('Location: record.php?preorder_id=' . $preorder_id);
        exit;
    }
}

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<div class="record-delivery-page">
    <h1 class="mt-4 page-title-clean">
        <i class="fas fa-clipboard-list me-2"></i>Record Delivery
    </h1>
    <ol class="breadcrumb breadcrumb-clean mb-3">
        <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="list.php">Deliveries</a></li>
        <li class="breadcrumb-item active">Record</li>
    </ol>

    <?php echo render_flash_messages(); ?>

    <!-- Header Card -->
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card record-delivery-card h-100">
                <div class="card-body record-delivery-summary-body">
                <p class="mb-1"><strong>Order Code:</strong> <?php echo esc($preorder['order_code']); ?></p>
                <p class="mb-1"><strong>Employee:</strong> <?php echo esc($preorder['employee_name']); ?></p>
                <p class="mb-0"><strong>Cycle:</strong> <?php echo esc($preorder['cycle_code']); ?></p>
            </div>
        </div>
    </div>
        <div class="col-lg-6">
            <div class="card record-delivery-card h-100">
                <div class="card-body record-delivery-summary-body">
                <p class="mb-1"><strong>Status:</strong> <span class="badge bg-<?php echo ($preorder['status'] === 'delivered') ? 'success' : 'warning'; ?>">
                    <?php echo ucfirst($preorder['status']); ?>
                </span></p>
                <p class="mb-1"><strong>Items:</strong> <?php echo count($items); ?></p>
                <p class="mb-0"><strong>Original Total:</strong> <?php echo format_peso($preorder['total_amount']); ?></p>
            </div>
        </div>
    </div>
</div>

<!-- Delivery Status Alert -->
<?php if ($preorder['status'] === 'delivered' && $delivery_status['all_items_final']): ?>
<div class="alert alert-success" role="alert">
    <i class="fas fa-check-circle me-2"></i>
    <strong>Delivery Finalized</strong> — All items have been marked as final and debt record created.
</div>
<?php elseif ($preorder['status'] === 'delivered' && $delivery_status['actual_total'] > 0): ?>
<div class="alert alert-info" role="alert">
    <i class="fas fa-info-circle me-2"></i>
    <strong>Delivery Recorded</strong> — Actual quantities entered. Review and finalize when ready.
</div>
<?php endif; ?>

<!-- Item Input Form -->
<div class="card mb-3 record-delivery-card record-delivery-table-card">
    <div class="card-header bg-light record-delivery-card-header">
        <strong><i class="fas fa-boxes me-2"></i>Item Quantities</strong>
    </div>
    <div class="card-body record-delivery-card-body">
        <form method="post">
            <input type="hidden" name="_csrf_token" value="<?php echo generate_csrf_token(); ?>">

            <div class="table-responsive record-delivery-table-wrap">
                <table class="table table-sm table-bordered align-middle mb-0 record-delivery-table" id="deliveryItemsTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 30%;">Item Name</th>
                            <th style="width: 10%; text-align: center;">Unit</th>
                            <th style="width: 16%; text-align: right;">SRP Price (&#8369;)</th>
                            <th style="width: 14%; text-align: right;">Ordered Qty</th>
                            <th style="width: 14%; text-align: right;">Actual Qty</th>
                            <th style="width: 16%; text-align: right;">Actual Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                        <?php 
                            $actual_qty = (float)$item['actual_quantity'] ? (float)$item['actual_quantity'] : (float)$item['quantity'];
                            $default_srp = (float)$item['unit_price'] > 0
                                ? (float)$item['unit_price']
                                : (isset($cycle_price_map[(int)$item['item_id']]) ? (float)$cycle_price_map[(int)$item['item_id']] : 0);
                            $unit_price = $default_srp;
                            $line_total = (float)$item['actual_line_total'] ? (float)$item['actual_line_total'] : ($unit_price * $actual_qty);
                        ?>
                        <tr class="delivery-item-row record-delivery-row">
                            <td><?php echo esc($item['item_name']); ?></td>
                            <td class="text-center"><?php echo esc($item['unit_abbr']); ?></td>
                            <td class="text-end">
                                <input type="number"
                                       name="srp_price_<?php echo (int)$item['id']; ?>"
                                       min="0" step="0.01"
                                       value="<?php echo number_format($unit_price, 2, '.', ''); ?>"
                                       class="form-control form-control-sm text-end delivery-srp-input srp-price-input record-delivery-input"
                                       data-role="srp-price"
                                       <?php echo ($preorder['status'] === 'delivered' && $delivery_status['all_items_final']) ? 'disabled' : ''; ?>>
                            </td>
                            <td class="text-end ordered-qty-cell">
                                <span class="ordered-qty-text"><?php echo number_format($item['quantity'], 2); ?></span>
                            </td>
                            <td class="text-end">
                                <input type="number" 
                                       name="actual_quantity_<?php echo (int)$item['id']; ?>" 
                                       min="0" step="0.01"
                                       value="<?php echo number_format($actual_qty, 2); ?>"
                                       class="form-control form-control-sm text-end delivery-actual-input actual-qty-input record-delivery-input"
                                       data-role="actual-qty"
                                       <?php echo ($preorder['status'] === 'delivered' && $delivery_status['all_items_final']) ? 'disabled' : ''; ?>>
                            </td>
                            <td class="text-end actual-total-cell">
                                <span class="record-delivery-total" data-role="actual-total"><?php echo format_peso($line_total); ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light">
                            <td colspan="5" class="text-end"><strong>Total:</strong></td>
                            <td class="text-end">
                                <strong id="grandActualTotal"><?php echo format_peso($delivery_status['actual_total']); ?></strong>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Delivery Notes -->
            <div class="mb-3 record-delivery-notes-wrap">
                <label for="delivery_notes" class="form-label">Delivery Notes</label>
                <textarea name="delivery_notes" id="delivery_notes" class="form-control record-delivery-notes" rows="3" 
                    <?php echo ($preorder['status'] === 'delivered' && $delivery_status['all_items_final']) ? 'disabled' : ''; ?>><?php echo esc($preorder['notes']); ?></textarea>
            </div>

            <!-- Action Buttons -->
            <div class="row g-2 align-items-center record-delivery-actions">
                <div class="col-md">
                    <button type="submit" name="action" value="record_actuals" class="btn btn-primary" id="btnRecordActuals"
                        <?php echo ($preorder['status'] === 'delivered' && $delivery_status['all_items_final']) ? 'disabled' : ''; ?>>
                        <i class="fas fa-save me-1"></i>Record Actual Quantities
                    </button>
                </div>
                <div class="col-md-auto text-md-end">
                    <?php if ($preorder['status'] === 'delivered' && !$delivery_status['all_items_final']): ?>
                    <button type="submit" name="action" value="finalize" class="btn btn-success">
                        <i class="fas fa-check me-1"></i>Finalize Delivery
                    </button>
                    <?php endif; ?>
                    <a href="list.php" class="btn btn-outline-secondary">Back</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php if (!($preorder['status'] === 'delivered' && $delivery_status['all_items_final'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var table = document.getElementById('deliveryItemsTable');
    var grandTotalEl = document.getElementById('grandActualTotal');
    var form = table ? table.closest('form') : null;
    var qtyInputs = document.querySelectorAll('.actual-qty-input');
    var srpInputs = document.querySelectorAll('.srp-price-input');

    function toNumber(value) {
        var parsed = parseFloat(value);
        return isNaN(parsed) ? 0 : parsed;
    }

    function formatPeso(value) {
        return '\u20b1 ' + value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function recalcRow(row) {
        var qtyInput = row.querySelector('[data-role="actual-qty"]');
        var srpInput = row.querySelector('[data-role="srp-price"]');
        var totalEl = row.querySelector('[data-role="actual-total"]');
        var actualQty = toNumber(qtyInput.value);
        var srpPrice = toNumber(srpInput.value);
        var rowTotal = actualQty * srpPrice;

        totalEl.textContent = formatPeso(rowTotal);
        return rowTotal;
    }

    function recalcAll() {
        if (!table) {
            return;
        }
        var rows = table.querySelectorAll('tbody tr.delivery-item-row');
        var grandTotal = 0;

        for (var i = 0; i < rows.length; i++) {
            grandTotal += recalcRow(rows[i]);
        }

        if (grandTotalEl) {
            grandTotalEl.textContent = formatPeso(grandTotal);
        }
    }

    for (var i = 0; i < qtyInputs.length; i++) {
        qtyInputs[i].addEventListener('input', recalcAll);
    }

    for (var j = 0; j < srpInputs.length; j++) {
        srpInputs[j].addEventListener('input', recalcAll);
    }

    if (form) {
        form.addEventListener('submit', function() {
            recalcAll();
        });
    }

    recalcAll();
});
</script>
<?php endif; ?>

<!-- Debt Created Info -->
<?php if ($preorder['status'] === 'delivered' && $delivery_status['all_items_final']): ?>
<div class="card record-delivery-card">
    <div class="card-header bg-light">
        <strong><i class="fas fa-file-invoice me-2"></i>Debt Record</strong>
    </div>
    <div class="card-body">
        <p class="mb-1"><strong>Employee:</strong> <?php echo esc($preorder['employee_name']); ?></p>
        <p class="mb-1"><strong>Amount:</strong> <?php echo format_peso($delivery_status['actual_total']); ?></p>
        <p class="mb-0"><strong>Status:</strong> <span class="badge bg-warning">Unpaid</span></p>
    </div>
</div>
<?php endif; ?>

</div>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
