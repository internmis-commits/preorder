<?php
/**
 * All Orders — Admin view of all pre-orders
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// --- Filters from GET ---
$filter_cycle  = isset($_GET['cycle_id']) ? (int)$_GET['cycle_id'] : 0;
$filter_status = isset($_GET['status'])   ? $_GET['status'] : '';

// --- Fetch data ---
$all_cycles = get_all_cycles($conn);
$orders     = get_cycle_preorders($conn, $filter_cycle, $filter_status);

$page_title   = 'All Orders';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'admin_orders';

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-clipboard-list me-2"></i>All Orders
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">All Orders</li>
</ol>

<!-- Filters -->
<div class="card mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-bold">Cycle</label>
                <select class="form-select form-select-sm" name="cycle_id">
                    <option value="0">All Cycles</option>
                    <?php foreach ($all_cycles as $cy): ?>
                    <option value="<?php echo (int)$cy['id']; ?>"
                        <?php if ($filter_cycle == (int)$cy['id']) echo 'selected'; ?>>
                        <?php echo esc($cy['cycle_code']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Status</label>
                <select class="form-select form-select-sm" name="status">
                    <option value="">All Statuses</option>
                    <?php
                    $status_options = array(
                        'pending_pricing' => 'Pending Pricing',
                        'priced'          => 'Priced',
                        'submitted'       => 'Submitted',
                        'delivered'       => 'Delivered',
                        'fulfilled'       => 'Fulfilled',
                        'unpaid'          => 'Unpaid',
                        'closed'          => 'Closed'
                    );
                    foreach ($status_options as $key => $label): ?>
                    <option value="<?php echo $key; ?>"
                        <?php if ($filter_status === $key) echo 'selected'; ?>>
                        <?php echo $label; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-filter me-1"></i> Filter
                </button>
                <a href="list.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Orders Table -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-table me-1"></i> Pre-Orders</div>
        <span class="badge bg-secondary"><?php echo count($orders); ?> orders</span>
    </div>
    <div class="card-body">
        <?php if (empty($orders)): ?>
        <div class="text-center py-4 text-muted">
            <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
            <p>No orders found<?php echo ($filter_cycle || $filter_status) ? ' matching your filters' : ''; ?>.</p>
            <?php if (empty($all_cycles)): ?>
            <p><a href="../cycles/list.php" class="btn btn-sm btn-primary">Create a cycle first</a></p>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <table id="allOrdersTable" class="table table-hover table-bordered">
            <thead class="table-light">
                <tr>
                    <th>Order Code</th>
                    <th>Employee</th>
                    <th>Cycle</th>
                    <th class="text-center">Items</th>
                    <th class="text-end">Total</th>
                    <th>Status</th>
                    <th>Date Ordered</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $o): ?>
                <tr>
                    <td><strong><?php echo esc($o['order_code']); ?></strong></td>
                    <td><?php echo esc($o['employee_name']); ?></td>
                    <td><?php echo esc($o['cycle_code']); ?></td>
                    <td class="text-center"><?php echo (int)$o['item_count']; ?></td>
                    <td class="text-end">
                        <?php echo $o['total_amount'] > 0 ? format_peso($o['total_amount']) : '<em class="text-muted">Unpriced</em>'; ?>
                    </td>
                    <td><?php echo status_badge($o['status']); ?></td>
                    <td><?php echo format_date($o['date_created']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($orders)): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var table = document.getElementById('allOrdersTable');
    if (table && typeof simpleDatatables !== 'undefined') {
        new simpleDatatables.DataTable(table, { perPage: 10, searchable: true, sortable: true });
    }
});
</script>
<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
