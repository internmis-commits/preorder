<?php
/**
 * Admin Monitoring Dashboard
 * User-based claimed/unclaimed and paid/unpaid monitoring.
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

$page_title = 'Monitoring';
$current_role = get_current_user_type();
$current_user = get_current_user_name();
$active_page = 'admin_monitoring';

$filter_cycle = isset($_GET['cycle_id']) ? (int)$_GET['cycle_id'] : 0;
$filter_claim = isset($_GET['claim']) ? trim($_GET['claim']) : '';
$filter_payment = isset($_GET['payment']) ? trim($_GET['payment']) : '';
$filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 20;

$filters = array(
    'cycle_id' => $filter_cycle,
    'claim' => $filter_claim,
    'payment' => $filter_payment,
    'search' => $filter_search
);

$cycles = get_monitoring_cycles($conn);
$summary = get_monitoring_user_summary($conn, $filters, $page, $per_page);

$rows = $summary['rows'];
$total_rows = $summary['total_rows'];
$total_pages = $summary['total_pages'];
$page = $summary['page'];

$total_orders = 0;
$total_claimed = 0;
$total_unclaimed = 0;
$total_paid = 0;
$total_unpaid = 0;

foreach ($rows as $r) {
    $total_orders += (int)$r['total_orders'];
    $total_claimed += (int)$r['claimed_count'];
    $total_unclaimed += (int)$r['unclaimed_count'];
    $total_paid += (int)$r['paid_count'];
    $total_unpaid += (int)$r['unpaid_count'];
}

function monitoring_query($overrides = array()) {
    $params = array(
        'cycle_id' => isset($_GET['cycle_id']) ? $_GET['cycle_id'] : '',
        'claim' => isset($_GET['claim']) ? $_GET['claim'] : '',
        'payment' => isset($_GET['payment']) ? $_GET['payment'] : '',
        'search' => isset($_GET['search']) ? $_GET['search'] : '',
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

<h1 class="mt-4"><i class="fas fa-chart-line me-2"></i>Monitoring</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Monitoring</li>
</ol>

<?php echo render_flash_messages(); ?>

<div class="card mb-4">
    <div class="card-header"><i class="fas fa-filter me-1"></i>Filters</div>
    <div class="card-body">
        <div class="mb-3 text-end">
            <a class="btn btn-outline-dark btn-sm" href="audit_log.php">
                <i class="fas fa-clipboard-check me-1"></i>Audit Log
            </a>
        </div>
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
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
            <div class="col-md-2">
                <label class="form-label small fw-bold">Claim</label>
                <select class="form-select form-select-sm" name="claim">
                    <option value="">All</option>
                    <option value="claimed"<?php echo ($filter_claim === 'claimed') ? ' selected' : ''; ?>>Claimed</option>
                    <option value="unclaimed"<?php echo ($filter_claim === 'unclaimed') ? ' selected' : ''; ?>>Unclaimed</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Payment</label>
                <select class="form-select form-select-sm" name="payment">
                    <option value="">All</option>
                    <option value="paid"<?php echo ($filter_payment === 'paid') ? ' selected' : ''; ?>>Paid</option>
                    <option value="unpaid"<?php echo ($filter_payment === 'unpaid') ? ' selected' : ''; ?>>Unpaid</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Search User</label>
                <input type="text" class="form-control form-control-sm" name="search" value="<?php echo esc($filter_search); ?>" placeholder="Employee name or ID">
            </div>
            <div class="col-md-2 text-end">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Apply</button>
                <a class="btn btn-outline-secondary btn-sm" href="dashboard.php">Reset</a>
            </div>
        </form>
    </div>
</div>

<style>
.monitoring-stat-card .card-body {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
}

.monitoring-card-icon {
    font-size: 18px;
    line-height: 1;
    opacity: 0.9;
    margin-left: 10px;
    flex-shrink: 0;
}
</style>

<div class="row">
    <div class="col-xl-2 col-md-4">
        <div class="card bg-primary text-white mb-4 monitoring-stat-card">
            <div class="card-body">
                <div>
                    <div class="small">Users</div>
                    <div class="fs-4 fw-bold"><?php echo count($rows); ?></div>
                </div>
                <i class="fas fa-users monitoring-card-icon" aria-hidden="true"></i>
            </div>
        </div>
    </div>
    <div class="col-xl-2 col-md-4">
        <div class="card bg-info text-white mb-4 monitoring-stat-card">
            <div class="card-body">
                <div>
                    <div class="small">Total Orders</div>
                    <div class="fs-4 fw-bold"><?php echo $total_orders; ?></div>
                </div>
                <i class="fas fa-box monitoring-card-icon" aria-hidden="true"></i>
            </div>
        </div>
    </div>
    <div class="col-xl-2 col-md-4">
        <div class="card bg-success text-white mb-4 monitoring-stat-card">
            <div class="card-body">
                <div>
                    <div class="small">Claimed</div>
                    <div class="fs-4 fw-bold"><?php echo $total_claimed; ?></div>
                </div>
                <i class="fas fa-check-circle monitoring-card-icon" aria-hidden="true"></i>
            </div>
        </div>
    </div>
    <div class="col-xl-2 col-md-4">
        <div class="card bg-secondary text-white mb-4 monitoring-stat-card">
            <div class="card-body">
                <div>
                    <div class="small">Unclaimed</div>
                    <div class="fs-4 fw-bold"><?php echo $total_unclaimed; ?></div>
                </div>
                <i class="fas fa-clock monitoring-card-icon" aria-hidden="true"></i>
            </div>
        </div>
    </div>
    <div class="col-xl-2 col-md-4">
        <div class="card bg-dark text-white mb-4 monitoring-stat-card">
            <div class="card-body">
                <div>
                    <div class="small">Paid</div>
                    <div class="fs-4 fw-bold"><?php echo $total_paid; ?></div>
                </div>
                <i class="fas fa-credit-card monitoring-card-icon" aria-hidden="true"></i>
            </div>
        </div>
    </div>
    <div class="col-xl-2 col-md-4">
        <div class="card bg-danger text-white mb-4 monitoring-stat-card">
            <div class="card-body">
                <div>
                    <div class="small">Unpaid</div>
                    <div class="fs-4 fw-bold"><?php echo $total_unpaid; ?></div>
                </div>
                <i class="fas fa-exclamation-circle monitoring-card-icon" aria-hidden="true"></i>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-table me-1"></i>User Monitoring Overview</div>
        <span class="badge bg-secondary"><?php echo (int)$total_rows; ?> users</span>
    </div>
    <div class="card-body">
        <?php if (empty($rows)): ?>
        <p class="text-muted mb-0">No monitoring data found for the selected filters.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>User</th>
                        <th class="text-center">Total Orders</th>
                        <th class="text-center">Claimed</th>
                        <th class="text-center">Unclaimed</th>
                        <th class="text-center">Paid</th>
                        <th class="text-center">Unpaid</th>
                        <th>Last Update</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?php echo esc($r['full_name']); ?></div>
                            <div class="small text-muted"><?php echo esc($r['emp_number']); ?></div>
                        </td>
                        <td class="text-center"><?php echo (int)$r['total_orders']; ?></td>
                        <td class="text-center"><span class="badge bg-success"><?php echo (int)$r['claimed_count']; ?></span></td>
                        <td class="text-center"><span class="badge bg-secondary"><?php echo (int)$r['unclaimed_count']; ?></span></td>
                        <td class="text-center"><span class="badge bg-dark"><?php echo (int)$r['paid_count']; ?></span></td>
                        <td class="text-center"><span class="badge bg-danger"><?php echo (int)$r['unpaid_count']; ?></span></td>
                        <td><?php echo $r['last_update'] ? format_date($r['last_update'], 'M d, Y') : '<span class="text-muted">-</span>'; ?></td>
                        <td class="text-center">
                            <a class="btn btn-sm btn-outline-primary" href="user.php?user_id=<?php echo (int)$r['employee_id']; ?>" onclick="event.stopPropagation();">
                                View Details
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="Monitoring pagination" class="mt-3">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item<?php echo ($page <= 1) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="dashboard.php?<?php echo monitoring_query(array('page' => $page - 1)); ?>">Previous</a>
                </li>
                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <li class="page-item<?php echo ($p === $page) ? ' active' : ''; ?>">
                    <a class="page-link" href="dashboard.php?<?php echo monitoring_query(array('page' => $p)); ?>"><?php echo $p; ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item<?php echo ($page >= $total_pages) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="dashboard.php?<?php echo monitoring_query(array('page' => $page + 1)); ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var rows = document.querySelectorAll('.monitoring-row');
    for (var i = 0; i < rows.length; i++) {
        rows[i].addEventListener('click', function () {
            var href = this.getAttribute('data-href');
            if (href) {
                window.location.href = href;
            }
        });
    }
});
</script>
<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
