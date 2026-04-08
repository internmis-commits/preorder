<?php
/**
 * Order Detail — View a single pre-order with line items
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_employee();

require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';

$employee_id = get_current_employee_id();

// --- Get order by ID ---
$order_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$order = null;
$order_items = array();

if ($order_id > 0) {
    $order = get_preorder_detail($conn, $order_id);
    // Verify ownership
    if ($order && (int)$order['employee_id'] !== $employee_id) {
        $order = null; // not their order
    }
    if ($order) {
        $order_items = get_preorder_items($conn, $order_id);
    }
}

$page_title   = 'Order Detail';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'employee_orders';

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-file-alt me-2"></i>Order Detail
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item"><a href="my_orders.php">My Orders</a></li>
    <li class="breadcrumb-item active"><?php echo $order ? esc($order['order_code']) : 'Not Found'; ?></li>
</ol>

<?php if (!$order): ?>
<div class="card mb-4">
    <div class="card-body text-center py-5">
        <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
        <h5>Order Not Found</h5>
        <p class="text-muted">The order you're looking for doesn't exist or you don't have access to it.</p>
        <a href="my_orders.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to My Orders
        </a>
    </div>
</div>
<?php else: ?>

<?php
    $has_pricing = ((float)$order['total_amount'] > 0);
    $can_edit = ($order['status'] === 'pending_pricing');
?>

<div class="row">
    <!-- Order Info -->
    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-info-circle me-1"></i> Order Information
            </div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="text-muted">Order Code</td>
                        <td class="fw-bold"><?php echo esc($order['order_code']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Cycle</td>
                        <td><?php echo esc($order['cycle_code']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Date Range</td>
                        <td><?php echo format_date($order['start_date']); ?> – <?php echo format_date($order['end_date']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Date Ordered</td>
                        <td><?php echo format_datetime($order['date_created']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Status</td>
                        <td><?php echo status_badge($order['status']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Total Amount</td>
                        <td class="fw-bold fs-5 text-primary">
                            <?php echo $has_pricing ? format_peso($order['total_amount']) : '<em class="text-muted fs-6">Awaiting price</em>'; ?>
                        </td>
                    </tr>
                </table>
            </div>
            <?php if ($can_edit): ?>
            <div class="card-footer text-center">
                <a href="preorder_form.php" class="btn btn-warning btn-sm">
                    <i class="fas fa-edit me-1"></i> Edit Order
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Order Items -->
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-list me-1"></i> Order Items
                <span class="badge bg-primary ms-2"><?php echo count($order_items); ?></span>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Category</th>
                                <th>Item</th>
                                <th class="text-end">Qty</th>
                                <th>Unit</th>
                                <?php if ($has_pricing): ?>
                                <th class="text-end">Price/Unit</th>
                                <th class="text-end">Line Total</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $n = 0; foreach ($order_items as $oi): $n++; ?>
                            <tr>
                                <td><?php echo $n; ?></td>
                                <td><?php echo category_badge($oi['category_name'] ? $oi['category_name'] : 'Other'); ?></td>
                                <td><?php echo esc($oi['item_name']); ?></td>
                                <td class="text-end"><?php echo number_format((float)$oi['quantity'], 1); ?></td>
                                <td><?php echo esc($oi['unit_abbr']); ?></td>
                                <?php if ($has_pricing): ?>
                                <td class="text-end"><?php echo $oi['unit_price'] ? format_peso($oi['unit_price']) : '—'; ?></td>
                                <td class="text-end fw-bold"><?php echo $oi['line_total'] ? format_peso($oi['line_total']) : '—'; ?></td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if ($has_pricing): ?>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="5"></td>
                                <td class="text-end fw-bold">Total:</td>
                                <td class="text-end fw-bold fs-5 text-primary"><?php echo format_peso($order['total_amount']); ?></td>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>

                <?php if (!$has_pricing): ?>
                <div class="mt-3 text-muted small">
                    <i class="fas fa-info-circle me-1"></i>
                    Prices will be assigned by Accounting after the ordering cutoff.
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Back Button -->
        <a href="my_orders.php" class="btn btn-outline-secondary mb-4">
            <i class="fas fa-arrow-left me-1"></i> Back to My Orders
        </a>
    </div>
</div>

<?php endif; // end $order check ?>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
