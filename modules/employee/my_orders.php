<?php
/**
 * My Orders — Employee order history list
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_employee();

require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';

$employee_id = get_current_employee_id();
$orders = array();
if ($employee_id) {
    $orders = get_employee_orders($conn, $employee_id);
}

$page_title   = 'My Orders';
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
    <i class="fas fa-list-alt me-2"></i>My Orders
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">My Orders</li>
</ol>

<!-- Orders Table -->
<div class="card mb-4">
    <div class="card-header">
        <i class="fas fa-table me-1"></i> Order History
    </div>
    <div class="card-body">
        <?php if (empty($orders)): ?>
        <div class="text-center py-5">
            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
            <h5 class="text-muted">No Orders Yet</h5>
            <p class="text-muted">You haven't placed any pre-orders yet.</p>
            <a href="preorder_form.php" class="btn btn-primary">
                <i class="fas fa-plus me-1"></i> Create Pre-Order
            </a>
        </div>
        <?php else: ?>
        <table id="ordersTable" class="table table-hover table-bordered" data-datatable>
            <thead class="table-light">
                <tr>
                    <th>Order Code</th>
                    <th>Cycle</th>
                    <th>Date Range</th>
                    <th>Items</th>
                    <th class="text-end">Total Amount</th>
                    <th>Status</th>
                    <th class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $o): ?>
                <tr>
                    <td><strong><?php echo esc($o['order_code']); ?></strong></td>
                    <td><?php echo esc($o['cycle_code']); ?></td>
                    <td><?php echo format_date($o['start_date']); ?> – <?php echo format_date($o['end_date']); ?></td>
                    <td><?php echo (int)$o['item_count']; ?> item(s)</td>
                    <td class="text-end">
                        <?php if ((float)$o['total_amount'] > 0): ?>
                            <?php echo format_peso($o['total_amount']); ?>
                        <?php else: ?>
                            <em class="text-muted">Awaiting price</em>
                        <?php endif; ?>
                    </td>
                    <td><?php echo status_badge($o['status']); ?></td>
                    <td class="text-center">
                        <a href="order_detail.php?id=<?php echo (int)$o['id']; ?>" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-eye"></i> View
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
