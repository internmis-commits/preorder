<?php
/**
 * Admin Monitoring User Detail
 * Cycle -> Item -> Claim/Payment status drilldown.
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

$page_title = 'User Monitoring Detail';
$current_role = get_current_user_type();
$current_user = get_current_user_name();
$active_page = 'admin_monitoring';

$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
if ($user_id <= 0) {
    set_flash('error', 'Invalid user selected.');
    header('Location: dashboard.php');
    exit;
}

$filter_cycle = isset($_GET['cycle_id']) ? (int)$_GET['cycle_id'] : 0;
$filter_claim = isset($_GET['claim']) ? trim($_GET['claim']) : '';
$filter_payment = isset($_GET['payment']) ? trim($_GET['payment']) : '';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 50;

$header = get_monitoring_user_header($conn, $user_id);
if (!$header) {
    set_flash('error', 'User record not found.');
    header('Location: dashboard.php');
    exit;
}

$filters = array(
    'cycle_id' => $filter_cycle,
    'claim' => $filter_claim,
    'payment' => $filter_payment,
    'search' => ''
);

$cycles = get_monitoring_cycles($conn);
$detail = get_monitoring_user_detail_rows($conn, $user_id, $filters, $page, $per_page);
$rows = $detail['rows'];
$total_rows = $detail['total_rows'];
$total_pages = $detail['total_pages'];
$page = $detail['page'];

$grouped = array();
foreach ($rows as $row) {
    $cycle_key = (int)$row['cycle_id'];
    if (!isset($grouped[$cycle_key])) {
        $grouped[$cycle_key] = array(
            'cycle_id' => (int)$row['cycle_id'],
            'cycle_code' => $row['cycle_code'],
            'start_date' => $row['start_date'],
            'end_date' => $row['end_date'],
            'items' => array()
        );
    }
    $grouped[$cycle_key]['items'][] = $row;
}

function detail_query($overrides = array()) {
    $params = array(
        'user_id' => isset($_GET['user_id']) ? $_GET['user_id'] : '',
        'cycle_id' => isset($_GET['cycle_id']) ? $_GET['cycle_id'] : '',
        'claim' => isset($_GET['claim']) ? $_GET['claim'] : '',
        'payment' => isset($_GET['payment']) ? $_GET['payment'] : '',
        'page' => isset($_GET['page']) ? $_GET['page'] : ''
    );

    foreach ($overrides as $k => $v) {
        $params[$k] = $v;
    }

    foreach ($params as $k => $v) {
        if ($v === '' || $v === null) {
            unset($params[$k]);
        }
    }

    return http_build_query($params);
}

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<h1 class="mt-4"><i class="fas fa-user-clock me-2"></i>User Monitoring Detail</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item"><a href="dashboard.php">Monitoring</a></li>
    <li class="breadcrumb-item active"><?php echo esc($header['full_name']); ?></li>
</ol>

<?php echo render_flash_messages(); ?>

<div class="card mb-4">
    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <div class="fw-bold fs-5"><?php echo esc($header['full_name']); ?></div>
            <div class="text-muted small">Employee ID: <?php echo esc($header['emp_number']); ?></div>
        </div>
        <a class="btn btn-outline-secondary btn-sm" href="dashboard.php">Back to Monitoring</a>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><i class="fas fa-filter me-1"></i>Filters</div>
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <input type="hidden" name="user_id" value="<?php echo (int)$user_id; ?>">
            <div class="col-md-4">
                <label class="form-label small fw-bold">Cycle</label>
                <select class="form-select form-select-sm" name="cycle_id">
                    <option value="0">All Cycles</option>
                    <?php foreach ($cycles as $cy): ?>
                    <option value="<?php echo (int)$cy['id']; ?>"<?php echo ($filter_cycle === (int)$cy['id']) ? ' selected' : ''; ?>>
                        <?php echo esc($cy['cycle_code']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Claim</label>
                <select class="form-select form-select-sm" name="claim">
                    <option value="">All</option>
                    <option value="claimed"<?php echo ($filter_claim === 'claimed') ? ' selected' : ''; ?>>Claimed</option>
                    <option value="unclaimed"<?php echo ($filter_claim === 'unclaimed') ? ' selected' : ''; ?>>Unclaimed</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Payment</label>
                <select class="form-select form-select-sm" name="payment">
                    <option value="">All</option>
                    <option value="paid"<?php echo ($filter_payment === 'paid') ? ' selected' : ''; ?>>Paid</option>
                    <option value="unpaid"<?php echo ($filter_payment === 'unpaid') ? ' selected' : ''; ?>>Unpaid</option>
                </select>
            </div>
            <div class="col-md-2 text-end">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a class="btn btn-outline-secondary btn-sm" href="user.php?user_id=<?php echo (int)$user_id; ?>">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-layer-group me-1"></i>Cycle -> Item -> Status</div>
        <span class="badge bg-secondary"><?php echo (int)$total_rows; ?> item rows</span>
    </div>
    <div class="card-body">
        <?php if (empty($grouped)): ?>
        <p class="text-muted mb-0">No order history found for this user with selected filters.</p>
        <?php else: ?>
            <?php foreach ($grouped as $cycle): ?>
            <div class="border rounded mb-3">
                <div class="bg-light px-3 py-2 border-bottom">
                    <strong><?php echo esc($cycle['cycle_code']); ?></strong>
                    <span class="text-muted small ms-2">
                        <?php echo format_date($cycle['start_date'], 'M d, Y'); ?> - <?php echo format_date($cycle['end_date'], 'M d, Y'); ?>
                    </span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th class="text-end">Quantity</th>
                                <th>Claimed</th>
                                <th>Paid</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cycle['items'] as $item): ?>
                            <tr>
                                <td>
                                    <div class="fw-bold"><?php echo esc($item['item_name']); ?></div>
                                    <div class="small text-muted">Order: <?php echo esc($item['order_code']); ?></div>
                                </td>
                                <td class="text-end"><?php echo number_format((float)$item['quantity'], 2); ?></td>
                                <td>
                                    <?php if ((int)$item['claimed_flag'] === 1): ?>
                                    <span class="badge bg-success">Claimed</span>
                                    <?php else: ?>
                                    <span class="badge bg-secondary">Unclaimed</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int)$item['payment_flag'] === 1): ?>
                                    <span class="badge bg-dark">Paid</span>
                                    <?php else: ?>
                                    <span class="badge bg-danger">Unpaid</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $item['status_date'] ? format_date($item['status_date'], 'M d, Y') : '-'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if ($total_pages > 1): ?>
            <nav aria-label="Detail pagination" class="mt-3">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item<?php echo ($page <= 1) ? ' disabled' : ''; ?>">
                        <a class="page-link" href="user.php?<?php echo detail_query(array('page' => $page - 1)); ?>">Previous</a>
                    </li>
                    <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                    <li class="page-item<?php echo ($p === $page) ? ' active' : ''; ?>">
                        <a class="page-link" href="user.php?<?php echo detail_query(array('page' => $p)); ?>"><?php echo $p; ?></a>
                    </li>
                    <?php endfor; ?>
                    <li class="page-item<?php echo ($page >= $total_pages) ? ' disabled' : ''; ?>">
                        <a class="page-link" href="user.php?<?php echo detail_query(array('page' => $page + 1)); ?>">Next</a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
