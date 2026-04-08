<?php
/**
 * Admin Audit Log
 * Admin-only view of system-wide audit events.
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

$page_title = 'Audit Log';
$current_role = get_current_user_type();
$current_user = get_current_user_name();
$active_page = 'admin_audit_log';

$filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$filter_module = isset($_GET['module']) ? trim($_GET['module']) : '';
$filter_date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$filter_date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 50;

$users = get_audit_users($conn);
$modules = get_audit_modules($conn);

$filters = array(
    'search' => $filter_search,
    'user_id' => $filter_user_id,
    'module' => $filter_module,
    'date_from' => $filter_date_from,
    'date_to' => $filter_date_to
);

$result = get_audit_logs($conn, $filters, $page, $per_page);
$rows = $result['rows'];
$total_rows = $result['total_rows'];
$total_pages = $result['total_pages'];
$page = $result['page'];

function audit_query($overrides = array()) {
    $params = array(
        'search' => isset($_GET['search']) ? $_GET['search'] : '',
        'user_id' => isset($_GET['user_id']) ? $_GET['user_id'] : '',
        'module' => isset($_GET['module']) ? $_GET['module'] : '',
        'date_from' => isset($_GET['date_from']) ? $_GET['date_from'] : '',
        'date_to' => isset($_GET['date_to']) ? $_GET['date_to'] : '',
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

<h1 class="mt-4"><i class="fas fa-clipboard-check me-2"></i>Audit Log</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item"><a href="dashboard.php">Monitoring</a></li>
    <li class="breadcrumb-item active">Audit Log</li>
</ol>

<?php echo render_flash_messages(); ?>

<div class="card mb-4">
    <div class="card-header"><i class="fas fa-filter me-1"></i>Filters</div>
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-bold">Search</label>
                <input type="text" class="form-control form-control-sm" name="search" value="<?php echo esc($filter_search); ?>" placeholder="Action, description, record">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">User</label>
                <select class="form-select form-select-sm" name="user_id">
                    <option value="0">All Users</option>
                    <?php foreach ($users as $u): ?>
                    <option value="<?php echo (int)$u['user_id']; ?>"<?php echo ($filter_user_id === (int)$u['user_id']) ? ' selected' : ''; ?>>
                        <?php echo esc($u['full_name'] ? $u['full_name'] : $u['username']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Module</label>
                <select class="form-select form-select-sm" name="module">
                    <option value="">All Modules</option>
                    <?php foreach ($modules as $m): ?>
                    <option value="<?php echo esc($m['module']); ?>"<?php echo ($filter_module === $m['module']) ? ' selected' : ''; ?>>
                        <?php echo esc($m['module']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Date From</label>
                <input type="date" class="form-control form-control-sm" name="date_from" value="<?php echo esc($filter_date_from); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Date To</label>
                <input type="date" class="form-control form-control-sm" name="date_to" value="<?php echo esc($filter_date_to); ?>">
            </div>
            <div class="col-md-1 text-end">
                <button type="submit" class="btn btn-primary btn-sm">Go</button>
                <a class="btn btn-outline-secondary btn-sm mt-1" href="audit_log.php">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-table me-1"></i>Audit Records</div>
        <span class="badge bg-secondary"><?php echo (int)$total_rows; ?> logs</span>
    </div>
    <div class="card-body">
        <?php if (!monitoring_has_audit_table($conn)): ?>
        <div class="alert alert-warning mb-0">
            <strong>Audit table not found.</strong> Run migration <code>006_add_audit_logs_table.sql</code> to enable audit log storage.
        </div>
        <?php elseif (empty($rows)): ?>
        <p class="text-muted mb-0">No audit records found for the selected filters.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover table-bordered table-sm align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Date & Time</th>
                        <th>User</th>
                        <th>Role</th>
                        <th>Action</th>
                        <th>Module</th>
                        <th>Description</th>
                        <th>Affected Record</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo format_date($r['timestamp'], 'M d, Y h:i A'); ?></td>
                        <td>
                            <?php if (!empty($r['full_name'])): ?>
                                <div class="fw-bold"><?php echo esc($r['full_name']); ?></div>
                                <div class="small text-muted"><?php echo esc($r['username']); ?></div>
                            <?php else: ?>
                                <span class="text-muted">System/Unknown</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc($r['role']); ?></td>
                        <td><?php echo esc($r['action']); ?></td>
                        <td><?php echo esc($r['module']); ?></td>
                        <td><?php echo nl2br(esc($r['description'])); ?></td>
                        <td><?php echo esc($r['affected_record'], '-'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="Audit pagination" class="mt-3">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item<?php echo ($page <= 1) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="audit_log.php?<?php echo audit_query(array('page' => $page - 1)); ?>">Previous</a>
                </li>
                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <li class="page-item<?php echo ($p === $page) ? ' active' : ''; ?>">
                    <a class="page-link" href="audit_log.php?<?php echo audit_query(array('page' => $p)); ?>"><?php echo $p; ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item<?php echo ($page >= $total_pages) ? ' disabled' : ''; ?>">
                    <a class="page-link" href="audit_log.php?<?php echo audit_query(array('page' => $page + 1)); ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
