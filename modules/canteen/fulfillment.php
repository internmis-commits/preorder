<?php
/**
 * Fulfillment — Release queue for employee order pickup
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_canteen();

$page_title   = 'Order Fulfillment';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'canteen_fulfillment';

// --- Data ---
$cycle = get_latest_cycle($conn);
$cycle_id = $cycle ? (int)$cycle['id'] : 0;
$stats = $cycle_id ? get_canteen_stats($conn, $cycle_id) : array('total_orders'=>0,'pending_release'=>0,'released_count'=>0,'total_items'=>0);
$pct_done = ($stats['total_orders'] > 0) ? round(($stats['released_count'] / $stats['total_orders']) * 100, 1) : 0;

// Get section filter from URL
$section_filter = isset($_GET['section']) ? $_GET['section'] : '';
$status_filter  = isset($_GET['status']) ? $_GET['status'] : '';

// Get all sections for dropdown
$all_sections = get_active_sections($conn);

// Get fulfillment queue
$queue = $cycle_id ? get_fulfillment_queue($conn, $cycle_id, $status_filter) : array();

// Filter by section in PHP if section filter set
if ($section_filter !== '' && !empty($queue)) {
    $filtered = array();
    foreach ($queue as $order) {
        if ($order['section_name'] === $section_filter) {
            $filtered[] = $order;
        }
    }
    $queue = $filtered;
}

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<h1 class="mt-4">
    <i class="fas fa-clipboard-check me-2"></i>Order Fulfillment
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Fulfillment</li>
</ol>

<?php echo render_flash_messages(); ?>

<?php if (!$cycle): ?>
<div class="alert alert-info"><i class="fas fa-info-circle me-1"></i> No cycles found in the system.</div>
<?php else: ?>

<!-- Stats Bar -->
<div class="row mb-3">
    <div class="col-md-3">
        <div class="alert alert-warning mb-0 text-center py-2">
            <div class="small">Pending Release</div>
            <div class="fs-4 fw-bold"><?php echo $stats['pending_release']; ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="alert alert-success mb-0 text-center py-2">
            <div class="small">Released</div>
            <div class="fs-4 fw-bold"><?php echo $stats['released_count']; ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="alert alert-info mb-0 text-center py-2">
            <div class="small">Total Orders</div>
            <div class="fs-4 fw-bold"><?php echo $stats['total_orders']; ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="alert alert-primary mb-0 text-center py-2">
            <div class="small">Progress</div>
            <div class="fs-4 fw-bold"><?php echo $pct_done; ?>%</div>
        </div>
    </div>
</div>

<!-- Filter & Search -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row align-items-center">
            <div class="col-md-3">
                <select name="section" class="form-select form-select-sm">
                    <option value="">All Sections</option>
                    <?php foreach ($all_sections as $sec): ?>
                    <option value="<?php echo esc($sec['section_name']); ?>"<?php echo ($section_filter === $sec['section_name']) ? ' selected' : ''; ?>>
                        <?php echo esc($sec['section_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value=""<?php echo ($status_filter === '') ? ' selected' : ''; ?>>All Statuses</option>
                    <option value="pending"<?php echo ($status_filter === 'pending') ? ' selected' : ''; ?>>Pending Release</option>
                    <option value="released"<?php echo ($status_filter === 'released') ? ' selected' : ''; ?>>Released</option>
                </select>
            </div>
            <div class="col-md-4"></div>
            <div class="col-md-2 text-end">
                <button type="submit" class="btn btn-outline-primary btn-sm"><i class="fas fa-filter me-1"></i> Filter</button>
            </div>
        </form>
    </div>
</div>

<!-- Fulfillment Queue -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-list me-1"></i> Fulfillment Queue — <?php echo esc($cycle['cycle_code']); ?></div>
        <span class="badge bg-secondary"><?php echo count($queue); ?> order(s)</span>
    </div>
    <div class="card-body p-0">

        <?php if (empty($queue)): ?>
        <div class="p-4 text-center text-muted">No orders found matching the current filter.</div>
        <?php endif; ?>

        <?php foreach ($queue as $idx => $order):
            $is_released = (isset($order['fulfill_status']) && $order['fulfill_status'] === 'released');
            $bg_class = $is_released ? ' bg-light' : '';
            $border_class = ($idx < count($queue) - 1) ? ' border-bottom' : '';
            $badge = $is_released ? '<span class="badge bg-success me-2">Released</span>' : '<span class="badge bg-warning text-dark me-2">Pending</span>';
        ?>
        <div class="<?php echo $border_class . $bg_class; ?> p-3">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div>
                    <h6 class="fw-bold mb-0">
                        <?php echo $badge; ?>
                        <?php echo esc($order['emp_number']); ?> — <?php echo esc($order['full_name']); ?>
                    </h6>
                    <small class="text-muted">
                        Section: <?php echo esc($order['section_name'], 'N/A'); ?>
                        &bull; Order: <?php echo esc($order['order_code']); ?>
                        &bull; <?php echo (int)$order['item_count']; ?> items
                        <?php if ($is_released && !empty($order['release_date'])): ?>
                        &bull; Released: <?php echo format_datetime($order['release_date']); ?>
                        <?php endif; ?>
                    </small>
                </div>
                <div>
                    <?php if (!$is_released): ?>
                    <button class="btn btn-success btn-sm"
                            data-bs-toggle="modal"
                            data-bs-target="#releaseModal"
                            data-preorder-id="<?php echo (int)$order['preorder_id']; ?>"
                            data-emp-name="<?php echo esc($order['full_name']); ?>"
                            data-emp-number="<?php echo esc($order['emp_number']); ?>"
                            data-section="<?php echo esc($order['section_name']); ?>"
                            data-order-code="<?php echo esc($order['order_code']); ?>"
                            data-item-count="<?php echo (int)$order['item_count']; ?>">
                        <i class="fas fa-check me-1"></i> Release
                    </button>
                    <?php else: ?>
                    <button class="btn btn-outline-secondary btn-sm" disabled>
                        <i class="fas fa-check-double me-1"></i> Released
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!empty($order['items'])): ?>
            <table class="table table-sm table-bordered mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Item</th>
                        <th class="text-end">Qty</th>
                        <th>Unit</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($order['items'] as $item): ?>
                    <tr>
                        <td><?php echo esc($item['item_name']); ?></td>
                        <td class="text-end"><?php echo number_format((float)$item['quantity'], 1); ?></td>
                        <td><?php echo esc($item['unit_abbr']); ?></td>
                        <td class="text-center">
                            <?php if ($is_released): ?>
                            <span class="badge bg-success">Released</span>
                            <?php else: ?>
                            <span class="badge bg-secondary">Ready</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>

    </div>
</div>

<!-- Release Confirmation Modal -->
<div class="modal fade" id="releaseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-clipboard-check me-1"></i> Confirm Release</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="process_fulfillment.php">
                <input type="hidden" name="action" value="release">
                <input type="hidden" name="preorder_id" id="release_preorder_id" value="">
                <div class="modal-body">
                    <p>Release the following order to the employee?</p>
                    <div class="alert alert-light border">
                        <strong>Employee:</strong> <span id="release_emp_name"></span> (<span id="release_emp_number"></span>)<br>
                        <strong>Section:</strong> <span id="release_section"></span><br>
                        <strong>Order:</strong> <span id="release_order_code"></span><br>
                        <strong>Items:</strong> <span id="release_item_count"></span> item(s)
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Notes (optional)</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="e.g. 'Partial release — Sitaw out of stock'"></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="confirmRelease" required>
                        <label class="form-check-label" for="confirmRelease">
                            I confirm all items have been checked and packed.
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check me-1"></i> Confirm Release</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var modal = document.getElementById('releaseModal');
    if (modal) {
        modal.addEventListener('show.bs.modal', function(event) {
            var btn = event.relatedTarget;
            document.getElementById('release_preorder_id').value = btn.getAttribute('data-preorder-id');
            document.getElementById('release_emp_name').textContent = btn.getAttribute('data-emp-name');
            document.getElementById('release_emp_number').textContent = btn.getAttribute('data-emp-number');
            document.getElementById('release_section').textContent = btn.getAttribute('data-section');
            document.getElementById('release_order_code').textContent = btn.getAttribute('data-order-code');
            document.getElementById('release_item_count').textContent = btn.getAttribute('data-item-count');
            document.getElementById('confirmRelease').checked = false;
        });
    }
});
</script>

<?php endif; ?>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
