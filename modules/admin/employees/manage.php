<?php
/**
 * Employee Account Manager — Create/Edit/Deactivate pre-order Employee accounts
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// --- Fetch data ---
$pos_employees  = get_all_employees($conn);
$sections       = get_active_sections($conn);

// Fetch all Employee-type po_users
$po_employees   = array();
$stmt_pe = db_prepare_execute($conn,
    "SELECT u.*, s.section_name
     FROM po_users u
     LEFT JOIN po_sections s ON s.id = u.section_id
     WHERE u.user_type = 'Employee'
     ORDER BY u.full_name",
    '', array());
if ($stmt_pe !== false) {
    $po_employees = db_fetch_all($stmt_pe);
    mysqli_stmt_close($stmt_pe);
}

// Build a lookup of employee_ids already linked to po_users (to disable them in create form)
$linked_emp_ids = array();
foreach ($po_employees as $pe) {
    if (!empty($pe['employee_id'])) {
        $linked_emp_ids[] = (int)$pe['employee_id'];
    }
}

// If editing, load the target account
$edit_user = null;
if (isset($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    $edit_user = get_po_user_by_id($conn, $edit_id);
    if (!$edit_user || $edit_user['user_type'] !== 'Employee') {
        set_flash('error', 'Employee account not found.');
        header('Location: manage.php');
        exit;
    }
}

$page_title   = 'Manage Employee Accounts';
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
    <i class="fas fa-user-cog me-2"></i>Manage Employee Accounts
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item"><a href="list.php">Employees</a></li>
    <li class="breadcrumb-item active">Manage Accounts</li>
</ol>

<div class="row">

    <!-- ══════════════════════════════════════════════════
         LEFT COLUMN — Create / Edit form
    ══════════════════════════════════════════════════ -->
    <div class="col-lg-5 mb-4">
        <div class="card">
            <div class="card-header">
                <?php if ($edit_user): ?>
                    <i class="fas fa-user-edit me-1"></i> Edit Account: <strong><?php echo esc($edit_user['username']); ?></strong>
                <?php else: ?>
                    <i class="fas fa-user-plus me-1"></i> Create New Employee Account
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="post" action="process_employee.php" autocomplete="off">
                    <?php echo csrf_token_field(); ?>
                    <?php if ($edit_user): ?>
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="user_id" value="<?php echo (int)$edit_user['id']; ?>">
                    <?php else: ?>
                        <input type="hidden" name="action" value="create">
                    <?php endif; ?>

                    <!-- POS Employee link (read-only on edit) -->
                    <div class="mb-3">
                        <label for="employee_id" class="form-label">Link to POS Employee <span class="text-danger">*</span></label>
                        <?php if ($edit_user): ?>
                            <input type="hidden" name="employee_id" value="<?php echo (int)$edit_user['employee_id']; ?>">
                            <input type="text" class="form-control" value="<?php echo esc($edit_user['full_name']); ?> (<?php echo esc($edit_user['emp_number']); ?>)" disabled>
                            <div class="form-text text-muted">Employee link cannot be changed after account creation.</div>
                        <?php else: ?>
                            <select name="employee_id" id="employee_id" class="form-select" required>
                                <option value="">-- Select Employee --</option>
                                <?php foreach ($pos_employees as $emp): ?>
                                    <?php
                                    $already_linked = in_array((int)$emp['id'], $linked_emp_ids);
                                    $old_val = isset($_POST['employee_id']) ? (int)$_POST['employee_id'] : 0;
                                    ?>
                                    <option value="<?php echo (int)$emp['id']; ?>"
                                        <?php echo $already_linked ? 'disabled' : ''; ?>
                                        <?php echo ($old_val === (int)$emp['id']) ? 'selected' : ''; ?>>
                                        <?php echo esc($emp['full_name']); ?>
                                        (<?php echo esc($emp['employee_id']); ?>)
                                        <?php echo $already_linked ? ' — already linked' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <!-- Username -->
                    <div class="mb-3">
                        <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                        <input type="text" name="username" id="username" class="form-control" maxlength="50"
                               value="<?php echo $edit_user ? esc($edit_user['username']) : (isset($_POST['username']) ? esc($_POST['username']) : ''); ?>"
                               required autocomplete="new-password"
                               pattern="[A-Za-z0-9_.@\-]+" title="Letters, numbers, underscores, hyphens, dots, and @ only">
                        <div class="form-text text-muted">Letters, numbers, dots, underscores, hyphens only. Max 50 chars.</div>
                    </div>

                    <!-- Password -->
                    <div class="mb-3">
                        <label for="password" class="form-label">
                            Password <?php echo $edit_user ? '<span class="text-muted">(leave blank to keep current)</span>' : '<span class="text-danger">*</span>'; ?>
                        </label>
                        <div class="input-group">
                            <input type="password" name="password" id="password" class="form-control"
                                   <?php echo !$edit_user ? 'required' : ''; ?>
                                   autocomplete="new-password" minlength="8"
                                   placeholder="<?php echo $edit_user ? 'Leave blank to keep current' : 'Minimum 8 characters'; ?>">
                            <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                <i class="fas fa-eye" id="toggleIcon"></i>
                            </button>
                        </div>
                        <?php if (!$edit_user): ?>
                        <div class="form-text text-muted">Minimum 8 characters.</div>
                        <?php endif; ?>
                    </div>

                    <!-- Section -->
                    <div class="mb-3">
                        <label for="section_id" class="form-label">Section</label>
                        <select name="section_id" id="section_id" class="form-select">
                            <option value="">-- No Section --</option>
                            <?php foreach ($sections as $sec): ?>
                                <?php
                                $cur_sec = $edit_user ? (int)$edit_user['section_id'] : (isset($_POST['section_id']) ? (int)$_POST['section_id'] : 0);
                                ?>
                                <option value="<?php echo (int)$sec['id']; ?>"
                                    <?php echo ($cur_sec === (int)$sec['id']) ? 'selected' : ''; ?>>
                                    <?php echo esc($sec['section_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            <?php echo $edit_user ? 'Update Account' : 'Create Account'; ?>
                        </button>
                        <?php if ($edit_user): ?>
                        <a href="manage.php" class="btn btn-secondary">
                            <i class="fas fa-times me-1"></i> Cancel
                        </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════
         RIGHT COLUMN — Existing Employee accounts table
    ══════════════════════════════════════════════════ -->
    <div class="col-lg-7 mb-4">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div><i class="fas fa-table me-1"></i> Pre-Order Employee Accounts</div>
                <span class="badge bg-primary"><?php echo count($po_employees); ?> accounts</span>
            </div>
            <div class="card-body">
                <?php if (empty($po_employees)): ?>
                    <div class="alert alert-info mb-0">No employee accounts created yet. Use the form to create one.</div>
                <?php else: ?>
                <table id="accountsTable" class="table table-sm table-hover table-bordered">
                    <thead class="table-light">
                        <tr>
                            <th>Username</th>
                            <th>Full Name</th>
                            <th>Section</th>
                            <th>Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($po_employees as $acct): ?>
                        <tr>
                            <td class="font-monospace"><?php echo esc($acct['username']); ?></td>
                            <td class="fw-bold"><?php echo esc($acct['full_name']); ?></td>
                            <td><?php echo esc($acct['section_name'] ? $acct['section_name'] : '—'); ?></td>
                            <td>
                                <?php if ($acct['status'] == 1): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <a href="manage.php?edit_id=<?php echo (int)$acct['id']; ?>"
                                   class="btn btn-sm btn-outline-primary me-1" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <?php if ($acct['status'] == 1): ?>
                                <form method="post" action="process_employee.php" class="d-inline"
                                      onsubmit="return confirm('Deactivate account for <?php echo esc(addslashes($acct['username'])); ?>?');">
                                    <?php echo csrf_token_field(); ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="user_id" value="<?php echo (int)$acct['id']; ?>">
                                    <input type="hidden" name="new_status" value="0">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Deactivate">
                                        <i class="fas fa-user-slash"></i>
                                    </button>
                                </form>
                                <?php else: ?>
                                <form method="post" action="process_employee.php" class="d-inline"
                                      onsubmit="return confirm('Reactivate account for <?php echo esc(addslashes($acct['username'])); ?>?');">
                                    <?php echo csrf_token_field(); ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="user_id" value="<?php echo (int)$acct['id']; ?>">
                                    <input type="hidden" name="new_status" value="1">
                                    <button type="submit" class="btn btn-sm btn-outline-success" title="Reactivate">
                                        <i class="fas fa-user-check"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div><!-- /.row -->

<script>
// Toggle password visibility
document.addEventListener('DOMContentLoaded', function() {
    var toggleBtn  = document.getElementById('togglePassword');
    var passwordEl = document.getElementById('password');
    var toggleIcon = document.getElementById('toggleIcon');
    if (toggleBtn && passwordEl) {
        toggleBtn.addEventListener('click', function() {
            var isText = passwordEl.type === 'text';
            passwordEl.type = isText ? 'password' : 'text';
            toggleIcon.className = isText ? 'fas fa-eye' : 'fas fa-eye-slash';
        });
    }

    var table = document.getElementById('accountsTable');
    if (table && typeof simpleDatatables !== 'undefined') {
        new simpleDatatables.DataTable(table, { perPage: 15, searchable: true, sortable: true });
    }
});
</script>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
