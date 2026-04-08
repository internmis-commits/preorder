<?php
/**
 * Employee List — Admin view of all employees
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// --- Fetch all employees from POS database ---
$employees = get_all_employees($conn);

$page_title   = 'Employees';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'admin_employees';

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-users me-2"></i>Employees
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Employees</li>
</ol>

<!-- Action Buttons -->
<div class="mb-3">
    <a href="manage.php" class="btn btn-primary">
        <i class="fas fa-user-cog me-1"></i> Manage Pre-Order Accounts
    </a>
</div>

<!-- Employees Table -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-table me-1"></i> Employee Directory</div>
        <span class="badge bg-primary"><?php echo count($employees); ?> employees</span>
    </div>
    <div class="card-body">
        <table id="employeesTable" class="table table-hover table-bordered">
            <thead class="table-light">
                <tr>
                    <th>Employee ID</th>
                    <th>Full Name</th>
                    <th>Department</th>
                    <th class="text-end">POS Wallet</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($employees as $emp): ?>
                <tr>
                    <td><?php echo esc($emp['employee_id']); ?></td>
                    <td class="fw-bold"><?php echo esc($emp['full_name']); ?></td>
                    <td><?php echo esc($emp['type'] ? $emp['type'] : '-'); ?></td>
                    <td class="text-end"><?php echo format_peso($emp['emp_load']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var table = document.getElementById('employeesTable');
    if (table && typeof simpleDatatables !== 'undefined') {
        new simpleDatatables.DataTable(table, { perPage: 25, searchable: true, sortable: true });
    }
});
</script>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
