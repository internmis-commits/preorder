<?php
/**
 * Supplier Pre-Order PDF-Style Report
 * Per supplier, per cycle printable report.
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';
require_accounting();

$page_title = 'Supplier Pre-Order Report';
$current_role = get_current_user_type();
$current_user = get_current_user_name();
$active_page = 'acct_report_supplier_pdf';

$company_name = 'Burlington Industries Philippines, Inc.';
$prepared_by = 'Accounting Department';

$all_cycles = get_all_cycles($conn);

$selected_cycle_id = isset($_GET['cycle_id']) ? (int)$_GET['cycle_id'] : 0;
$selected_supplier_id = isset($_GET['supplier_id']) ? (int)$_GET['supplier_id'] : 0;

if ($selected_cycle_id <= 0) {
    $latest = get_latest_cycle($conn);
    if ($latest) {
        $selected_cycle_id = (int)$latest['id'];
    }
}

// Build cycle-scoped supplier list: only suppliers with items ordered in this cycle
$suppliers = array();
if ($selected_cycle_id > 0) {
    $sup_sql = "SELECT DISTINCT s.id, s.supplier_name
                FROM po_preorder_items poi
                JOIN po_preorders po ON po.id = poi.preorder_id
                JOIN po_items i ON i.id = poi.item_id
                JOIN " . POS_DB . ".supplier s ON s.id = i.supplier_id
                WHERE po.cycle_id = ?
                ORDER BY s.supplier_name";
    $sup_stmt = db_prepare_execute($conn, $sup_sql, 'i', array($selected_cycle_id));
    if ($sup_stmt !== false) {
        $suppliers = db_fetch_all($sup_stmt);
        mysqli_stmt_close($sup_stmt);
    }
}

// Fall back to all suppliers only if the cycle query returned nothing
if (empty($suppliers)) {
    $suppliers = get_all_suppliers($conn);
}

// Default to first supplier that actually has orders in this cycle
$valid_ids = array_map(function($s) { return (int)$s['id']; }, $suppliers);
if ($selected_supplier_id <= 0 || !in_array($selected_supplier_id, $valid_ids, true)) {
    $selected_supplier_id = !empty($suppliers) ? (int)$suppliers[0]['id'] : 0;
}

$selected_cycle = $selected_cycle_id > 0 ? get_cycle_by_id($conn, $selected_cycle_id) : null;
$selected_supplier_name = '';
foreach ($suppliers as $sup) {
    if ((int)$sup['id'] === $selected_supplier_id) {
        $selected_supplier_name = $sup['supplier_name'];
        break;
    }
}

$rows = array();
$total_supplier_cost = 0;
$total_estimated_sales = 0;

if ($selected_cycle_id > 0 && $selected_supplier_id > 0) {
    $sql = "SELECT i.id AS item_id, i.item_name,
                   COALESCE(u.unit_abbr, 'unit') AS unit_abbr,
                   SUM(COALESCE(poi.actual_quantity, poi.quantity)) AS total_preorder_qty,
                   SUM(CASE WHEN poi.actual_quantity IS NOT NULL THEN poi.actual_quantity ELSE 0 END) AS total_qty_supplied,
                   COALESCE(pp.supplier_price, pp.price, 0) AS cost_per_unit,
                   COALESCE(pp.markup, 0) AS markup_per_unit
            FROM po_preorder_items poi
            JOIN po_preorders po ON po.id = poi.preorder_id
            JOIN po_items i ON i.id = poi.item_id
            LEFT JOIN po_units u ON u.id = i.unit_id
            LEFT JOIN po_prices pp ON pp.item_id = i.id
                AND pp.cycle_id = ?
                AND pp.id = (
                    SELECT MAX(px.id)
                    FROM po_prices px
                    WHERE px.item_id = i.id AND px.cycle_id = ?
                )
            WHERE po.cycle_id = ?
              AND i.supplier_id = ?
            GROUP BY i.id, i.item_name, u.unit_abbr, pp.id, pp.supplier_price, pp.price
            ORDER BY i.item_name";

    $stmt = db_prepare_execute(
        $conn,
        $sql,
        'iiii',
        array($selected_cycle_id, $selected_cycle_id, $selected_cycle_id, $selected_supplier_id)
    );

    if ($stmt !== false) {
        $rows = db_fetch_all($stmt);
        mysqli_stmt_close($stmt);
    }

    foreach ($rows as &$row) {
        $qty = (float)$row['total_preorder_qty'];
        $cost = (float)$row['cost_per_unit'];
        $markup = (float)$row['markup_per_unit'];
        $supplier_total = $qty * $cost;
        $srp = $cost + $markup;
        $estimated_sales = $qty * $srp;

        $row['supplier_total_cost'] = $supplier_total;
        $row['srp_per_unit'] = $srp;
        $row['estimated_sales'] = $estimated_sales;

        $total_supplier_cost += $supplier_total;
        $total_estimated_sales += $estimated_sales;
    }
    unset($row);
}

$estimated_margin = $total_estimated_sales - $total_supplier_cost;

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<h1 class="mt-4 no-print"><i class="fas fa-file-pdf me-2"></i>Supplier Pre-Order Report</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Supplier PDF-Style Report</li>
</ol>

<?php echo render_flash_messages(); ?>

<div class="card mb-4 no-print">
    <div class="card-header"><i class="fas fa-filter me-1"></i>Filters</div>
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-bold">Cycle</label>
                <select name="cycle_id" class="form-select form-select-sm">
                    <?php foreach ($all_cycles as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>"<?php echo ((int)$c['id'] === $selected_cycle_id) ? ' selected' : ''; ?>>
                        <?php echo esc($c['cycle_code']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold">Supplier</label>
                <select name="supplier_id" class="form-select form-select-sm">
                    <?php foreach ($suppliers as $sup): ?>
                    <option value="<?php echo (int)$sup['id']; ?>"<?php echo ((int)$sup['id'] === $selected_supplier_id) ? ' selected' : ''; ?>>
                        <?php echo esc($sup['supplier_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Only suppliers with orders in the selected cycle are shown.</div>
            </div>
            <div class="col-md-4">
                <div class="d-flex flex-wrap gap-1 align-items-center">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-sync me-1"></i>Generate</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ================================================================
     VERSION 1 — SUPPLIER COPY (cost fields hidden)
     ================================================================ -->
<div class="d-flex align-items-center gap-2 mb-2 no-print">
    <span class="badge bg-primary">Version 1</span>
    <strong>Supplier Copy</strong>
    <span class="text-muted small">— cost fields are intentionally left blank for the supplier</span>
    <button type="button" class="btn btn-outline-secondary btn-sm ms-2" onclick="printVersion('supplier');">
        <i class="fas fa-print me-1"></i>Auto Print
    </button>
    <button type="button" class="btn btn-secondary btn-sm" onclick="downloadPDF('supplier');">
        <i class="fas fa-file-download me-1"></i>Auto Download PDF
    </button>
</div>

<div class="card mb-5 report-card report-v1" id="report-supplier">
    <div class="card-body">
        <div class="header mb-3">
            <img src="<?php echo BASE_URL; ?>/assets/image/logo.png" alt="Burlington Logo">
            <div>
                <h4 class="mb-1"><?php echo esc($company_name); ?></h4>
                <div class="small text-muted">Cycle: <?php echo $selected_cycle ? esc(format_date($selected_cycle['start_date'], 'M d, Y') . ' - ' . format_date($selected_cycle['end_date'], 'M d, Y')) : 'N/A'; ?></div>
                <div class="small text-muted">Supplier: <?php echo esc($selected_supplier_name ? $selected_supplier_name : 'N/A'); ?></div>
                <div class="small text-muted">Date Generated: <?php echo esc(date('M d, Y')); ?></div>
                <div class="small text-muted">Prepared By: <?php echo esc($prepared_by); ?></div>
            </div>
        </div>
        <hr class="my-3">

        <h6 class="fw-bold">Pre-Order Summary</h6>
        <div class="table-responsive mb-4">
            <table class="table table-bordered table-sm">
                <thead class="table-light">
                    <tr>
                        <th>Item</th>
                        <th class="text-end">Total Pre-Order Qty</th>
                        <th>Unit</th>
                        <th class="text-end">Cost per Unit</th>
                        <th class="text-end">Total Cost</th>
                        <th class="text-end">Total Qty Supplied</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                    <tr><td colspan="6" class="text-center text-muted">No records for selected cycle/supplier.</td></tr>
                    <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo esc($row['item_name']); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['total_preorder_qty'], 2); ?></td>
                        <td><?php echo esc($row['unit_abbr']); ?></td>
                        <td class="text-end"></td>
                        <td class="text-end"></td>
                        <td class="text-end"></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <h6 class="fw-bold">Signatures</h6>
        <div class="row mt-4">
            <div class="col-md-6 mb-4">
                Supplier Representative: _________________________
            </div>
            <div class="col-md-6 mb-4">
                Accounting Officer: _________________________
            </div>
            <div class="col-md-6">
                Date: _________________________
            </div>
        </div>
    </div>
</div>

<!-- ================================================================
     VERSION 2 — INTERNAL COPY (ACCOUNTING, full data)
     ================================================================ -->
<div class="d-flex align-items-center gap-2 mb-2 no-print">
    <span class="badge bg-warning text-dark">Version 2</span>
    <strong>Internal Copy — Accounting</strong>
    <span class="text-muted small">— full data including cost, markup, and margin</span>
    <button type="button" class="btn btn-outline-warning btn-sm ms-2" onclick="printVersion('internal');">
        <i class="fas fa-print me-1"></i>Auto Print
    </button>
    <button type="button" class="btn btn-warning btn-sm" onclick="downloadPDF('internal');">
        <i class="fas fa-file-download me-1"></i>Auto Download PDF
    </button>
</div>

<div class="card mb-4 report-card report-v2" id="report-internal">
    <div class="card-body">
        <div class="header mb-3">
            <img src="<?php echo BASE_URL; ?>/assets/image/logo.png" alt="Burlington Logo">
            <div>
                <h4 class="mb-1"><?php echo esc($company_name); ?></h4>
                <div class="small text-muted">Cycle: <?php echo $selected_cycle ? esc(format_date($selected_cycle['start_date'], 'M d, Y') . ' - ' . format_date($selected_cycle['end_date'], 'M d, Y')) : 'N/A'; ?></div>
                <div class="small text-muted">Supplier: <?php echo esc($selected_supplier_name ? $selected_supplier_name : 'N/A'); ?></div>
                <div class="small text-muted">Date Generated: <?php echo esc(date('M d, Y')); ?></div>
                <div class="small text-muted">Prepared By: <?php echo esc($prepared_by); ?></div>
            </div>
        </div>
        <hr class="my-3">

        <h6 class="fw-bold">Pre-Order Summary</h6>
        <div class="table-responsive mb-4">
            <table class="table table-bordered table-sm">
                <thead class="table-light">
                    <tr>
                        <th>Item</th>
                        <th class="text-end">Total Pre-Order Qty</th>
                        <th>Unit</th>
                        <th class="text-end">Cost per Unit</th>
                        <th class="text-end">Total Cost</th>
                        <th class="text-end">Total Qty Supplied</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                    <tr><td colspan="6" class="text-center text-muted">No records for selected cycle/supplier.</td></tr>
                    <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo esc($row['item_name']); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['total_preorder_qty'], 2); ?></td>
                        <td><?php echo esc($row['unit_abbr']); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['cost_per_unit'], 2); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['supplier_total_cost'], 2); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['total_qty_supplied'], 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <h6 class="fw-bold">Computation (Internal)</h6>
        <div class="table-responsive mb-3">
            <table class="table table-bordered table-sm">
                <thead class="table-light">
                    <tr>
                        <th>Item</th>
                        <th class="text-end">Cost per Unit</th>
                        <th class="text-end">Markup per Unit</th>
                        <th class="text-end">SRP per Unit</th>
                        <th class="text-end">Total Orders</th>
                        <th class="text-end">Estimated Sales</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                    <tr><td colspan="6" class="text-center text-muted">No internal computation available.</td></tr>
                    <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo esc($row['item_name']); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['cost_per_unit'], 2); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['markup_per_unit'], 2); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['srp_per_unit'], 2); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['total_preorder_qty'], 2); ?></td>
                        <td class="text-end"><?php echo number_format((float)$row['estimated_sales'], 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="row mb-3">
            <div class="col-md-6"></div>
            <div class="col-md-6">
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="fw-bold">Total Supplier Cost:</td>
                        <td class="text-end"><?php echo format_peso($total_supplier_cost); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Estimated Sales:</td>
                        <td class="text-end"><?php echo format_peso($total_estimated_sales); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Estimated Margin:</td>
                        <td class="text-end"><?php echo format_peso($estimated_margin); ?></td>
                    </tr>
                </table>
            </div>
        </div>
<br>
        <h6 class="fw-bold">Signatures</h6>
        <div class="row mt-4">
            <div class="col-md-6 mb-4">
                Accounting Officer: _________________________
            </div>
            <div class="col-md-6 mb-4">
                Date: _________________________
            </div>
        </div>
    </div>
</div>

<style>
/* Report cards only — Arial 13px */
.report-card, .report-card * {
    font-family: Arial, sans-serif !important;
    font-size: 13px !important;
}

/* Report header: logo left, text right */
.header {
    display: flex;
    align-items: center;
    gap: 14px;
}
.header img {
    height: 60px;
    width: auto;
    object-fit: contain;
    flex-shrink: 0;
}

/* Suppress browser-injected URL/path in print header and footer */
@page { margin: 0.4in 1cm 0.3in 1cm; }

@media print {
    .sb-topnav, #layoutSidenav_nav, .breadcrumb, .no-print,
    footer, .preorder-app-footer {
        display: none !important;
    }
    #layoutSidenav_content {
        margin-left: 0 !important;
        padding: 0 !important;
    }
    .report-card {
        border: none !important;
        box-shadow: none !important;
        margin-bottom: 0 !important;
    }
    /* Supplier Copy print: show only report-v1 */
    body.print-supplier .report-v2,
    body.print-supplier .no-print { display: none !important; }

    /* Internal Copy print: show only report-v2 */
    body.print-internal .report-v1,
    body.print-internal .no-print { display: none !important; }
}
</style>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
function printVersion(v) {
    document.body.classList.add('print-' + v);
    window.print();
    document.body.classList.remove('print-' + v);
}

var _pdfBusy = false;

function downloadPDF(v) {
    // --- Guard: prevent double-click corruption ---
    if (_pdfBusy) return;
    _pdfBusy = true;

    var cardId = v === 'supplier' ? 'report-supplier' : 'report-internal';
    var card = document.getElementById(cardId);
    if (!card) { _pdfBusy = false; return; }

    var filename = v === 'supplier'
        ? 'SupplierCopy_PreOrderReport.pdf'
        : 'InternalCopy_PreOrderReport.pdf';

    // --- Loading overlay to mask layout changes during capture ---
    var overlay = document.createElement('div');
    overlay.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(255,255,255,0.95);z-index:99998;display:flex;align-items:center;justify-content:center;font-family:Arial,sans-serif;font-size:16px;color:#333;';
    overlay.innerHTML = '<div><i class="fas fa-spinner fa-spin me-2"></i>Generating PDF, please wait...</div>';
    document.body.appendChild(overlay);

    // --- 1. Simulate @media print: hide nav, sidebar, breadcrumb, footer, .no-print ---
    var hideSelectors = '.sb-topnav, #layoutSidenav_nav, .breadcrumb, .no-print, footer, .preorder-app-footer';
    var hiddenEls = [];
    document.querySelectorAll(hideSelectors).forEach(function(el) {
        hiddenEls.push({ el: el, prev: el.style.display });
        el.style.display = 'none';
    });

    // --- 2. Remove layout container sidebar margin (matches @media print) ---
    var layoutContent = document.getElementById('layoutSidenav_content');
    var prevLayout = null;
    if (layoutContent) {
        prevLayout = { ml: layoutContent.style.marginLeft, p: layoutContent.style.padding };
        layoutContent.style.marginLeft = '0';
        layoutContent.style.padding = '0';
    }

    // --- 3. Hide the OTHER version card so it doesn't affect layout ---
    var otherId = v === 'supplier' ? 'report-internal' : 'report-supplier';
    var otherCard = document.getElementById(otherId);
    var prevOtherDisplay = otherCard ? otherCard.style.display : '';
    if (otherCard) otherCard.style.display = 'none';

    // --- 4. Strip card chrome + constrain width to A4 content area ---
    // A4 portrait = 210mm; minus margins (10mm each side) = 190mm content width
    var prevCard = {
        border:       card.style.border,
        boxShadow:    card.style.boxShadow,
        borderRadius: card.style.borderRadius,
        marginBottom: card.style.marginBottom,
        width:        card.style.width,
        maxWidth:     card.style.maxWidth
    };
    card.style.border       = 'none';
    card.style.boxShadow    = 'none';
    card.style.borderRadius = '0';
    card.style.marginBottom = '0';
    card.style.width        = '190mm';
    card.style.maxWidth     = '190mm';

    // --- 5. Fix table-responsive overflow for capture ---
    var responsiveDivs = card.querySelectorAll('.table-responsive');
    var prevOverflow = [];
    responsiveDivs.forEach(function(el) {
        prevOverflow.push(el.style.overflow);
        el.style.overflow = 'visible';
    });

    // --- 6. Capture at A4 portrait dimensions ---
    var opt = {
        margin:      [10, 10, 8, 10],
        filename:    filename,
        image:       { type: 'jpeg', quality: 0.98 },
        html2canvas: { scale: 2, useCORS: true, scrollX: 0, scrollY: -window.scrollY },
        jsPDF:       { unit: 'mm', format: 'a4', orientation: 'portrait' }
    };

    // --- Central restore function (used by both success and error paths) ---
    function restoreAll() {
        responsiveDivs.forEach(function(el, i) { el.style.overflow = prevOverflow[i]; });
        card.style.border       = prevCard.border;
        card.style.boxShadow    = prevCard.boxShadow;
        card.style.borderRadius = prevCard.borderRadius;
        card.style.marginBottom = prevCard.marginBottom;
        card.style.width        = prevCard.width;
        card.style.maxWidth     = prevCard.maxWidth;
        if (otherCard) otherCard.style.display = prevOtherDisplay;
        if (layoutContent && prevLayout) {
            layoutContent.style.marginLeft = prevLayout.ml;
            layoutContent.style.padding    = prevLayout.p;
        }
        hiddenEls.forEach(function(item) { item.el.style.display = item.prev; });
        if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
        _pdfBusy = false;
    }

    html2pdf().set(opt).from(card).save()
        .then(restoreAll)
        .catch(function(err) {
            console.error('PDF generation failed:', err);
            restoreAll();
            alert('PDF generation failed. Please try again.');
        });
}
</script>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
