# MISSING MODULES — IMPLEMENTATION GUIDE
**For Developers:** Complete code specifications for Staff User Management & Audit Logs  
**Scope:** What to build, where, and how  
**Effort:** 6 hours total (3 for staff users, 3 for audit logs)

---

## MODULE 1: STAFF USER MANAGEMENT

### Module Structure

```
modules/admin/users/  ← NEW DIRECTORY
  ├─ list.php              (List all staff users)
  ├─ manage.php            (Create/edit staff users)
  ├─ process.php           (Form submission handler)
  └─ delete.php            (Soft delete users)
```

### File 1: modules/admin/users/list.php (80 lines)

**Purpose:** Display all staff users (Admin, Accounting, Canteen) + Edit/Delete buttons

```php
<?php
/**
 * Staff User List — Admin dashboard for managing staff accounts
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// Fetch all staff users (non-Employee)
$sql = "SELECT id, username, user_type, full_name, status, date_created, last_login
        FROM po_users 
        WHERE user_type IN ('PreOrderAdmin', 'Accounting', 'Canteen') 
        ORDER BY user_type ASC, full_name ASC";
$stmt = db_prepare_execute($conn, $sql, '', array());
$staff_users = $stmt ? db_fetch_all($stmt) : array();
mysqli_stmt_close($stmt);

$page_title = 'Staff User Management';
$current_role = get_current_user_type();
$current_user = get_current_user_name();
$active_page = 'admin_users';

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-user-shield me-2"></i>Staff User Management
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Staff Users</li>
</ol>

<!-- Create User Button -->
<div class="mb-3">
    <a href="manage.php" class="btn btn-primary">
        <i class="fas fa-user-plus me-1"></i> Create New Staff User
    </a>
    <span class="text-muted ms-2 small"><?php echo count($staff_users); ?> staff users</span>
</div>

<!-- Staff Users Table -->
<div class="card mb-4">
    <div class="card-header">
        <i class="fas fa-table me-1"></i> All Staff Users
    </div>
    <div class="card-body">
        <?php if (empty($staff_users)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            No staff users found. <a href="manage.php">Create the first staff user.</a>
        </div>
        <?php else: ?>
        <table id="staffUsersTable" class="table table-hover table-bordered">
            <thead class="table-light">
                <tr>
                    <th>Username</th>
                    <th>Role</th>
                    <th>Full Name</th>
                    <th>Created</th>
                    <th>Last Login</th>
                    <th>Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($staff_users as $user): ?>
                <tr>
                    <td class="fw-bold"><?php echo esc($user['username']); ?></td>
                    <td>
                        <?php 
                        $role_badge = array(
                            'PreOrderAdmin' => 'bg-danger',
                            'Accounting' => 'bg-info',
                            'Canteen' => 'bg-success'
                        );
                        $role_class = isset($role_badge[$user['user_type']]) 
                            ? $role_badge[$user['user_type']] : 'bg-secondary';
                        ?>
                        <span class="badge <?php echo $role_class; ?>">
                            <?php echo esc($user['user_type']); ?>
                        </span>
                    </td>
                    <td><?php echo esc($user['full_name']); ?></td>
                    <td><?php echo format_date($user['date_created'], 'M j, Y'); ?></td>
                    <td><?php echo $user['last_login'] 
                        ? format_date($user['last_login'], 'M j, Y g:i A') 
                        : '<span class="text-muted">Never</span>'; ?></td>
                    <td>
                        <?php if ($user['status'] == 1): ?>
                            <span class="badge bg-success">Active</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <a href="manage.php?edit_id=<?php echo $user['id']; ?>" 
                           class="btn btn-sm btn-warning" title="Edit">
                            <i class="fas fa-edit"></i>
                        </a>
                        <button class="btn btn-sm btn-danger" 
                                onclick="confirmDelete(<?php echo $user['id']; ?>, '<?php echo esc($user['username']); ?>')"
                                title="Deactivate">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- Confirm Delete Modal -->
<div class="modal fade" id="confirmDeleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">Deactivate Staff User</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="process.php">
                <?php echo csrf_token_field(); ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="user_id" id="deleteUserId" value="">
                <div class="modal-body">
                    <p>Are you sure you want to deactivate <strong id="deleteUsername"></strong>?</p>
                    <p class="text-muted small">This user will no longer be able to log in, but the account record will be preserved.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Deactivate User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function confirmDelete(userId, username) {
    document.getElementById('deleteUserId').value = userId;
    document.getElementById('deleteUsername').textContent = username;
    new bootstrap.Modal(document.getElementById('confirmDeleteModal')).show();
}

document.addEventListener('DOMContentLoaded', function() {
    var table = document.getElementById('staffUsersTable');
    if (table && typeof simpleDatatables !== 'undefined') {
        new simpleDatatables.DataTable(table, { perPage: 25, searchable: true, sortable: true });
    }
});
</script>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
```

### File 2: modules/admin/users/manage.php (120 lines)

**Purpose:** Create or edit a staff user account

```php
<?php
/**
 * Staff User Create/Edit Form
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

$VALID_ROLES = array('PreOrderAdmin', 'Accounting', 'Canteen');
$edit_user = null;

// If editing, load user data
if (isset($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    $edit_user = get_po_user_by_id($conn, $edit_id);
    
    if (!$edit_user || !in_array($edit_user['user_type'], $VALID_ROLES)) {
        set_flash('error', 'Staff user not found.');
        header('Location: list.php');
        exit;
    }
}

$page_title = $edit_user ? 'Edit Staff User' : 'Create Staff User';
$current_role = get_current_user_type();
$current_user = get_current_user_name();
$active_page = 'admin_users';

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-user-shield me-2"></i><?php echo esc($page_title); ?>
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item"><a href="list.php">Staff Users</a></li>
    <li class="breadcrumb-item active"><?php echo $edit_user ? 'Edit' : 'Create'; ?></li>
</ol>

<div class="row">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <i class="fas fa-user-plus me-1"></i>
                <?php echo esc($page_title); ?>
            </div>
            <div class="card-body">
                <form method="post" action="process.php" autocomplete="off">
                    <?php echo csrf_token_field(); ?>
                    <input type="hidden" name="action" value="<?php echo $edit_user ? 'edit' : 'create'; ?>">
                    <?php if ($edit_user): ?>
                    <input type="hidden" name="user_id" value="<?php echo $edit_user['id']; ?>">
                    <?php endif; ?>

                    <!-- Username -->
                    <div class="mb-3">
                        <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                        <?php if ($edit_user): ?>
                        <input type="text" class="form-control" id="username" 
                               value="<?php echo esc($edit_user['username']); ?>" disabled>
                        <small class="text-muted">Username cannot be changed after creation</small>
                        <?php else: ?>
                        <input type="text" class="form-control" id="username" name="username" 
                               placeholder="e.g., acct_admin" required
                               pattern="[a-zA-Z0-9_-]+" title="Only letters, numbers, dash, underscore">
                        <small class="text-muted">3-20 characters. Unique in system.</small>
                        <?php endif; ?>
                    </div>

                    <!-- Password -->
                    <div class="mb-3">
                        <label for="password" class="form-label">
                            Password 
                            <?php if (!$edit_user): ?>
                            <span class="text-danger">*</span>
                            <?php else: ?>
                            <span class="text-muted small">(Leave blank to keep current)</span>
                            <?php endif; ?>
                        </label>
                        <input type="password" class="form-control" id="password" name="password"
                               <?php if (!$edit_user): ?>required<?php endif; ?>
                               placeholder="Enter secure password">
                        <div id="passwordStrength"></div>
                    </div>

                    <!-- Confirm Password -->
                    <div class="mb-3">
                        <label for="password_confirm" class="form-label">Confirm Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="password_confirm" 
                               name="password_confirm" placeholder="Confirm password"
                               <?php if (!$edit_user): ?>required<?php endif; ?>>
                    </div>

                    <!-- Full Name -->
                    <div class="mb-3">
                        <label for="full_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="full_name" name="full_name"
                               value="<?php echo esc($edit_user['full_name'] ?? ''); ?>"
                               placeholder="E.g., Jane Smith" required>
                    </div>

                    <!-- Role/User Type -->
                    <div class="mb-3">
                        <label for="user_type" class="form-label">Role <span class="text-danger">*</span></label>
                        <select class="form-select" id="user_type" name="user_type" required>
                            <option value="">-- Select Role --</option>
                            <option value="PreOrderAdmin" <?php if ($edit_user && $edit_user['user_type'] === 'PreOrderAdmin'): ?>selected<?php endif; ?>>
                                Admin (PreOrderAdmin)
                            </option>
                            <option value="Accounting" <?php if ($edit_user && $edit_user['user_type'] === 'Accounting'): ?>selected<?php endif; ?>>
                                Accounting
                            </option>
                            <option value="Canteen" <?php if ($edit_user && $edit_user['user_type'] === 'Canteen'): ?>selected<?php endif; ?>>
                                Canteen
                            </option>
                        </select>
                        <small class="text-muted d-block mt-2">
                            <strong>Admin:</strong> Manages cycles, items, pricing, accounts<br>
                            <strong>Accounting:</strong> Records payments, deliveries, aggregates orders<br>
                            <strong>Canteen:</strong> Releases items to employees
                        </small>
                    </div>

                    <!-- Status -->
                    <div class="mb-3">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="status" name="status" value="1"
                                   <?php if (!$edit_user || $edit_user['status'] == 1): ?>checked<?php endif; ?>>
                            <label class="form-check-label" for="status">
                                Active (user can log in)
                            </label>
                        </div>
                    </div>

                    <!-- Buttons -->
                    <div class="d-grid gap-2 d-sm-flex">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            <?php echo $edit_user ? 'Update User' : 'Create User'; ?>
                        </button>
                        <a href="list.php" class="btn btn-outline-secondary">
                            <i class="fas fa-times me-1"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Info Panel -->
    <div class="col-lg-6">
        <div class="card bg-light">
            <div class="card-header">
                <i class="fas fa-info-circle me-1"></i> Role Information
            </div>
            <div class="card-body small">
                <h6>PreOrderAdmin (Admin)</h6>
                <ul class="small">
                    <li>Create and close weekly cycles</li>
                    <li>Manage item catalog</li>
                    <li>Set pricing</li>
                    <li>Create employee accounts</li>
                    <li>View all orders</li>
                </ul>

                <h6 class="mt-3">Accounting</h6>
                <ul class="small">
                    <li>View order summaries</li>
                    <li>Create supplier orders</li>
                    <li>Record supplier deliveries</li>
                    <li>Record payments</li>
                    <li>Set pricing (shared)</li>
                </ul>

                <h6 class="mt-3">Canteen</h6>
                <ul class="small">
                    <li>View fulfillment queue</li>
                    <li>Release items to employees</li>
                    <li>Record payments</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<script>
// Password strength indicator
document.getElementById('password').addEventListener('input', function() {
    var pwd = this.value;
    var strength = 0;
    if (pwd.length >= 8) strength++;
    if (/[a-z]/.test(pwd) && /[A-Z]/.test(pwd)) strength++;
    if (/[0-9]/.test(pwd)) strength++;
    if (/[!@#$%^&*]/.test(pwd)) strength++;
    
    var indicator = document.getElementById('passwordStrength');
    var text = ['Very Weak', 'Weak', 'Good', 'Strong', 'Very Strong'][strength];
    var color = ['danger', 'warning', 'info', 'success', 'success'][strength];
    
    if (pwd.length === 0) {
        indicator.innerHTML = '';
    } else {
        indicator.innerHTML = '<small class="text-' + color + '">Strength: ' + text + '</small>';
    }
});

// Validate passwords match
document.querySelector('form').addEventListener('submit', function(e) {
    var pwd = document.getElementById('password').value;
    var pwdConfirm = document.getElementById('password_confirm').value;
    
    <?php if (!$edit_user): ?>
    if (pwd !== pwdConfirm || pwd.length === 0) {
        e.preventDefault();
        alert('Passwords must match and not be empty');
        return false;
    }
    <?php else: ?>
    if (pwd.length > 0 && pwd !== pwdConfirm) {
        e.preventDefault();
        alert('Passwords must match');
        return false;
    }
    <?php endif; ?>
});
</script>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
```

### File 3: modules/admin/users/process.php (100 lines)

**Purpose:** Handle form submissions for create/edit/delete staff users

```php
<?php
/**
 * Staff User Process Handler
 * Handles: create, edit, delete (deactivate) operations
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    header('Location: list.php');
    exit;
}

// CSRF validation
if (!verify_csrf_token($_POST['_csrf_token'] ?? '')) {
    set_flash('error', 'CSRF token invalid. Please try again.');
    header('Location: list.php');
    exit;
}

$action = isset($_POST['action']) ? $_POST['action'] : null;
$VALID_ROLES = array('PreOrderAdmin', 'Accounting', 'Canteen');
$admin_user_id = get_current_user_id();
$admin_username = get_current_username();

// ============================================================
// CREATE ACTION
// ============================================================
if ($action === 'create') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $password_confirm = isset($_POST['password_confirm']) ? $_POST['password_confirm'] : '';
    $full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $user_type = isset($_POST['user_type']) ? $_POST['user_type'] : '';
    $status = isset($_POST['status']) ? 1 : 0;

    // Validation
    $errors = array();
    
    if (empty($username) || strlen($username) < 3 || strlen($username) > 20) {
        $errors[] = 'Username must be 3-20 characters';
    }
    if (empty($password) || strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters';
    }
    if ($password !== $password_confirm) {
        $errors[] = 'Passwords do not match';
    }
    if (empty($full_name)) {
        $errors[] = 'Full name is required';
    }
    if (!in_array($user_type, $VALID_ROLES)) {
        $errors[] = 'Invalid role selected';
    }

    if (!empty($errors)) {
        set_flash('error', 'Validation errors:' . "\n" . implode("\n", $errors));
        header('Location: manage.php');
        exit;
    }

    // Check username uniqueness
    $existing = get_po_user_by_username($conn, $username);
    if ($existing) {
        set_flash('error', 'Username already exists. Please choose another.');
        header('Location: manage.php');
        exit;
    }

    // Hash password
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // Insert user
    $sql = "INSERT INTO po_users 
            (username, password, user_type, full_name, status, created_by, date_created)
            VALUES (?, ?, ?, ?, ?, ?, NOW())";
    
    $stmt = db_prepare_execute($conn, $sql, 'sssii', 
            array($username, $password_hash, $user_type, $full_name, $status, $admin_user_id));

    if ($stmt === false) {
        set_flash('error', 'Failed to create user. Please try again.');
        header('Location: manage.php');
        exit;
    }

    $new_user_id = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    // Log activity
    log_activity($conn, $admin_user_id, $admin_username, 'Create', 'user',
        "Created staff account: $username (Type: $user_type)", $new_user_id, 'user');

    set_flash('success', "Staff user '$username' created successfully.");
    header('Location: list.php');
    exit;
}

// ============================================================
// EDIT ACTION
// ============================================================
else if ($action === 'edit') {
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $password_confirm = isset($_POST['password_confirm']) ? $_POST['password_confirm'] : '';
    $full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $user_type = isset($_POST['user_type']) ? $_POST['user_type'] : '';
    $status = isset($_POST['status']) ? 1 : 0;

    // Load existing user
    $user = get_po_user_by_id($conn, $user_id);
    if (!$user || !in_array($user['user_type'], $VALID_ROLES)) {
        set_flash('error', 'User not found or invalid.');
        header('Location: list.php');
        exit;
    }

    // Validation
    $errors = array();
    if (empty($full_name)) {
        $errors[] = 'Full name is required';
    }
    if (!in_array($user_type, $VALID_ROLES)) {
        $errors[] = 'Invalid role selected';
    }
    if (!empty($password)) {
        if (strlen($password) < 8) {
            $errors[] = 'New password must be at least 8 characters';
        }
        if ($password !== $password_confirm) {
            $errors[] = 'Passwords do not match';
        }
    }

    if (!empty($errors)) {
        set_flash('error', 'Validation errors: ' . implode(', ', $errors));
        header('Location: manage.php?edit_id=' . $user_id);
        exit;
    }

    // Build update SQL
    $params = array();
    $param_types = '';
    $updates = array();

    $updates[] = 'full_name = ?';
    $params[] = $full_name;
    $param_types .= 's';

    $updates[] = 'user_type = ?';
    $params[] = $user_type;
    $param_types .= 's';

    if (!empty($password)) {
        $updates[] = 'password = ?';
        $params[] = password_hash($password, PASSWORD_DEFAULT);
        $param_types .= 's';
        
        $updates[] = 'password_changed_date = NOW()';
    }

    $updates[] = 'status = ?';
    $params[] = $status;
    $param_types .= 'i';

    $updates[] = 'modified_by = ?';
    $params[] = $admin_user_id;
    $param_types .= 'i';

    $updates[] = 'modified_date = NOW()';

    $params[] = $user_id;
    $param_types .= 'i';

    $sql = "UPDATE po_users SET " . implode(', ', $updates) . " WHERE id = ?";
    
    $stmt = db_prepare_execute($conn, $sql, $param_types, $params);

    if ($stmt === false) {
        set_flash('error', 'Failed to update user. Please try again.');
        header('Location: manage.php?edit_id=' . $user_id);
        exit;
    }

    mysqli_stmt_close($stmt);

    // Log activity
    $changes = "Updated: full_name, user_type, status";
    if (!empty($password)) $changes .= ", password reset";
    log_activity($conn, $admin_user_id, $admin_username, 'Update', 'user',
        "Modified staff account: {$user['username']} - $changes", $user_id, 'user');

    set_flash('success', "Staff user updated successfully.");
    header('Location: list.php');
    exit;
}

// ============================================================
// DELETE ACTION (Soft Delete via status=0)
// ============================================================
else if ($action === 'delete') {
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    
    $user = get_po_user_by_id($conn, $user_id);
    if (!$user || !in_array($user['user_type'], $VALID_ROLES)) {
        set_flash('error', 'User not found or invalid.');
        header('Location: list.php');
        exit;
    }

    // Soft delete: set status to 0
    $sql = "UPDATE po_users SET status = 0, modified_by = ?, modified_date = NOW() WHERE id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'ii', array($admin_user_id, $user_id));

    if ($stmt === false) {
        set_flash('error', 'Failed to deactivate user.');
        header('Location: list.php');
        exit;
    }

    mysqli_stmt_close($stmt);

    // Log activity
    log_activity($conn, $admin_user_id, $admin_username, 'Delete', 'user',
        "Deactivated staff account: {$user['username']}", $user_id, 'user');

    set_flash('success', "Staff user deactivated successfully.");
    header('Location: list.php');
    exit;
}

else {
    set_flash('error', 'Invalid action.');
    header('Location: list.php');
    exit;
}
```

### Database Migration

**Run this SQL to prepare the database:**

```sql
-- Ensure po_users has audit columns
ALTER TABLE po_users ADD COLUMN IF NOT EXISTS (
  email VARCHAR(100),
  password_changed_date DATETIME,
  created_by INT,
  modified_by INT,
  modified_date DATETIME
);

-- Add indexes for better performance
ALTER TABLE po_users ADD KEY IF NOT EXISTS idx_user_type (user_type);
ALTER TABLE po_users ADD KEY IF NOT EXISTS idx_status (status);
```

### Helper Functions (add to includes/fn/helpers.php)

```php
/**
 * Get po_user by ID
 */
function get_po_user_by_id($conn, $id) {
    $sql = "SELECT * FROM po_users WHERE id = ?";
    $stmt = db_prepare_execute($conn, $sql, 'i', array($id));
    if ($stmt === false) return null;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get po_user by username
 */
function get_po_user_by_username($conn, $username) {
    $sql = "SELECT * FROM po_users WHERE username = ?";
    $stmt = db_prepare_execute($conn, $sql, 's', array($username));
    if ($stmt === false) return null;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return $row;
}

/**
 * Get current user ID
 */
function get_current_user_id() {
    return isset($_SESSION['po_user_id']) ? (int)$_SESSION['po_user_id'] : 0;
}

/**
 * Get current username
 */
function get_current_username() {
    return isset($_SESSION['po_username']) ? $_SESSION['po_username'] : 'system';
}
```

---

## MODULE 2: AUDIT LOG VIEWER

### Module Structure

```
modules/admin/audit_logs/  ← NEW DIRECTORY
  ├─ view.php            (Display audit logs with filters)
  ├─ export.php          (Export to CSV)
  └─ details.php         (View full entry details)
```

### File 1: modules/admin/audit_logs/view.php (180 lines)

**Purpose:** Display and filter activity audit logs

```php
<?php
/**
 * Audit Log Viewer — Admin dashboard for viewing system activities
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// Get filter parameters
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$action = isset($_GET['action']) ? trim($_GET['action']) : '';
$module = isset($_GET['module']) ? trim($_GET['module']) : '';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$per_page = 50;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $per_page;

// Build query
$where_clauses = array();
$params = array();
$param_type = '';

// Date range
if (!empty($date_from) && !empty($date_to)) {
    $where_clauses[] = "DATE(date_logged) BETWEEN ? AND ?";
    $params[] = $date_from;
    $params[] = $date_to;
    $param_type .= 'ss';
}

// User filter
if ($user_id > 0) {
    $where_clauses[] = "user_id = ?";
    $params[] = $user_id;
    $param_type .= 'i';
}

// Action filter
if (!empty($action)) {
    $where_clauses[] = "action = ?";
    $params[] = $action;
    $param_type .= 's';
}

// Module filter
if (!empty($module)) {
    $where_clauses[] = "module = ?";
    $params[] = $module;
    $param_type .= 's';
}

// Search in description
if (!empty($search)) {
    $where_clauses[] = "description LIKE ?";
    $params[] = '%' . $search . '%';
    $param_type .= 's';
}

$where_sql = !empty($where_clauses) ? 'WHERE ' . implode(' AND ', $where_clauses) : '';

// Get total count
$count_sql = "SELECT COUNT(*) as total FROM po_activity_log $where_sql";
$count_stmt = db_prepare_execute($conn, $count_sql, $param_type, $params);
$count_result = $count_stmt ? db_fetch_one($count_stmt) : array('total' => 0);
mysqli_stmt_close($count_stmt);
$total_rows = $count_result['total'];
$total_pages = ceil($total_rows / $per_page);

// Get data
$sql = "SELECT id, user_id, username, action, module, description, 
               reference_id, reference_type, ip_address, date_logged
        FROM po_activity_log
        $where_sql
        ORDER BY date_logged DESC
        LIMIT ? OFFSET ?";

$params[] = $per_page;
$params[] = $offset;
$param_type .= 'ii';

$stmt = db_prepare_execute($conn, $sql, $param_type, $params);
$logs = $stmt ? db_fetch_all($stmt) : array();
mysqli_stmt_close($stmt);

// Get available users and actions for filter dropdowns
$users_sql = "SELECT DISTINCT user_id, username FROM po_activity_log WHERE user_id IS NOT NULL ORDER BY username";
$users_stmt = db_prepare_execute($conn, $users_sql, '', array());
$filter_users = $users_stmt ? db_fetch_all($users_stmt) : array();
mysqli_stmt_close($users_stmt);

$actions_sql = "SELECT DISTINCT action FROM po_activity_log ORDER BY action";
$actions_stmt = db_prepare_execute($conn, $actions_sql, '', array());
$filter_actions = $actions_stmt ? db_fetch_all($actions_stmt) : array();
mysqli_stmt_close($actions_stmt);

$modules_sql = "SELECT DISTINCT module FROM po_activity_log ORDER BY module";
$modules_stmt = db_prepare_execute($conn, $modules_sql, '', array());
$filter_modules = $modules_stmt ? db_fetch_all($modules_stmt) : array();
mysqli_stmt_close($modules_stmt);

$page_title = 'Audit Logs';
$current_role = get_current_user_type();
$current_user = get_current_user_name();
$active_page = 'admin_audit_logs';

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-history me-2"></i>System Audit Logs
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Audit Logs</li>
</ol>

<!-- Filters Card -->
<div class="card mb-4">
    <div class="card-header">
        <i class="fas fa-filter me-1"></i> Filters
    </div>
    <div class="card-body">
        <form method="get" class="row g-3">
            <div class="col-md-2">
                <label for="date_from" class="form-label small">From Date</label>
                <input type="date" id="date_from" name="date_from" class="form-control form-control-sm"
                       value="<?php echo esc($date_from); ?>">
            </div>
            <div class="col-md-2">
                <label for="date_to" class="form-label small">To Date</label>
                <input type="date" id="date_to" name="date_to" class="form-control form-control-sm"
                       value="<?php echo esc($date_to); ?>">
            </div>
            <div class="col-md-2">
                <label for="user_id" class="form-label small">User</label>
                <select id="user_id" name="user_id" class="form-select form-select-sm">
                    <option value="">-- All Users --</option>
                    <?php foreach ($filter_users as $u): ?>
                    <option value="<?php echo $u['user_id']; ?>" <?php if ($user_id == $u['user_id']): ?>selected<?php endif; ?>>
                        <?php echo esc($u['username']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="action" class="form-label small">Action</label>
                <select id="action" name="action" class="form-select form-select-sm">
                    <option value="">-- All Actions --</option>
                    <?php foreach ($filter_actions as $a): ?>
                    <option value="<?php echo esc($a['action']); ?>" <?php if ($action === $a['action']): ?>selected<?php endif; ?>>
                        <?php echo esc($a['action']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="module" class="form-label small">Module</label>
                <select id="module" name="module" class="form-select form-select-sm">
                    <option value="">-- All Modules --</option>
                    <?php foreach ($filter_modules as $m): ?>
                    <option value="<?php echo esc($m['module']); ?>" <?php if ($module === $m['module']): ?>selected<?php endif; ?>>
                        <?php echo esc($m['module']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="search" class="form-label small">Search</label>
                <input type="text" id="search" name="search" class="form-control form-control-sm"
                       placeholder="Search description" value="<?php echo esc($search); ?>">
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="fas fa-search me-1"></i> Filter
                </button>
                <a href="view.php" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-redo me-1"></i> Reset
                </a>
                <a href="export.php?date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&user_id=<?php echo $user_id; ?>&action=<?php echo urlencode($action); ?>&module=<?php echo urlencode($module); ?>" 
                   class="btn btn-sm btn-outline-success float-end">
                    <i class="fas fa-download me-1"></i> Export CSV
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Results Info -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <span class="text-muted">
        Showing <strong><?php echo ($offset + 1); ?></strong> to 
        <strong><?php echo min($offset + $per_page, $total_rows); ?></strong> 
        of <strong><?php echo number_format($total_rows); ?></strong> entries
    </span>
</div>

<!-- Audit Log Table -->
<div class="card mb-4">
    <div class="table-responsive">
        <table class="table table-hover table-sm table-bordered mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 15%">Timestamp</th>
                    <th style="width: 12%">User</th>
                    <th style="width: 10%">Action</th>
                    <th style="width: 10%">Module</th>
                    <th style="width: 35%">Description</th>
                    <th style="width: 8%">Reference</th>
                    <th style="width: 10%" class="text-center">Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                <tr>
                    <td colspan="7" class="text-center text-muted py-4">
                        No audit logs found matching your criteria.
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($logs as $log): ?>
                <tr>
                    <td class="small"><?php echo format_date($log['date_logged'], 'M j, Y g:i A'); ?></td>
                    <td class="small fw-bold"><?php echo esc($log['username']); ?></td>
                    <td>
                        <span class="badge bg-primary"><?php echo esc($log['action']); ?></span>
                    </td>
                    <td>
                        <span class="badge bg-info"><?php echo esc($log['module']); ?></span>
                    </td>
                    <td class="small">
                        <span title="<?php echo esc($log['description']); ?>">
                            <?php echo truncate($log['description'], 50); ?>
                        </span>
                    </td>
                    <td class="small text-center">
                        <?php if (!empty($log['reference_id'])): ?>
                        <code><?php echo $log['reference_type']; ?>#<?php echo $log['reference_id']; ?></code>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <button class="btn btn-xs btn-outline-info" onclick="showDetails(<?php echo htmlspecialchars(json_encode($log)); ?>)" title="View full details">
                            <i class="fas fa-eye"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<nav class="mb-4">
    <ul class="pagination justify-content-center">
        <?php if ($page > 1): ?>
        <li class="page-item">
            <a class="page-link" href="?page=1&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&user_id=<?php echo $user_id; ?>">
                First
            </a>
        </li>
        <li class="page-item">
            <a class="page-link" href="?page=<?php echo ($page - 1); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&user_id=<?php echo $user_id; ?>">
                Previous
            </a>
        </li>
        <?php endif; ?>

        <li class="page-item active">
            <span class="page-link">Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
        </li>

        <?php if ($page < $total_pages): ?>
        <li class="page-item">
            <a class="page-link" href="?page=<?php echo ($page + 1); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&user_id=<?php echo $user_id; ?>">
                Next
            </a>
        </li>
        <li class="page-item">
            <a class="page-link" href="?page=<?php echo $total_pages; ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&user_id=<?php echo $user_id; ?>">
                Last
            </a>
        </li>
        <?php endif; ?>
    </ul>
</nav>
<?php endif; ?>

<!-- Details Modal -->
<div class="modal fade" id="detailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Audit Log Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <table class="table table-sm">
                    <tr>
                        <th style="width: 30%">Timestamp</th>
                        <td id="detail-timestamp"></td>
                    </tr>
                    <tr>
                        <th>User ID</th>
                        <td id="detail-user-id"></td>
                    </tr>
                    <tr>
                        <th>Username</th>
                        <td id="detail-username"></td>
                    </tr>
                    <tr>
                        <th>Action</th>
                        <td id="detail-action"></td>
                    </tr>
                    <tr>
                        <th>Module</th>
                        <td id="detail-module"></td>
                    </tr>
                    <tr>
                        <th>Description</th>
                        <td id="detail-description"></td>
                    </tr>
                    <tr>
                        <th>Reference Type</th>
                        <td id="detail-ref-type"></td>
                    </tr>
                    <tr>
                        <th>Reference ID</th>
                        <td id="detail-ref-id"></td>
                    </tr>
                    <tr>
                        <th>IP Address</th>
                        <td id="detail-ip"></td>
                    </tr>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function showDetails(log) {
    document.getElementById('detail-timestamp').textContent = log.date_logged;
    document.getElementById('detail-user-id').textContent = log.user_id || '—';
    document.getElementById('detail-username').textContent = log.username;
    document.getElementById('detail-action').textContent = log.action;
    document.getElementById('detail-module').textContent = log.module;
    document.getElementById('detail-description').textContent = log.description;
    document.getElementById('detail-ref-type').textContent = log.reference_type || '—';
    document.getElementById('detail-ref-id').textContent = log.reference_id || '—';
    document.getElementById('detail-ip').textContent = log.ip_address || '—';
    
    new bootstrap.Modal(document.getElementById('detailsModal')).show();
}

function truncate(str, length) {
    return str.length > length ? str.substring(0, length) + '...' : str;
}
</script>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
```

### File 2: modules/admin/audit_logs/export.php (50 lines)

**Purpose:** Export audit logs to CSV**

```php
<?php
/**
 * Export Audit Logs to CSV
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// Get filter parameters (same as view.php)
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$action = isset($_GET['action']) ? trim($_GET['action']) : '';
$module = isset($_GET['module']) ? trim($_GET['module']) : '';

// Build query
$where_clauses = array();
$params = array();
$param_type = '';

if (!empty($date_from) && !empty($date_to)) {
    $where_clauses[] = "DATE(date_logged) BETWEEN ? AND ?";
    $params[] = $date_from;
    $params[] = $date_to;
    $param_type .= 'ss';
}
if ($user_id > 0) {
    $where_clauses[] = "user_id = ?";
    $params[] = $user_id;
    $param_type .= 'i';
}
if (!empty($action)) {
    $where_clauses[] = "action = ?";
    $params[] = $action;
    $param_type .= 's';
}
if (!empty($module)) {
    $where_clauses[] = "module = ?";
    $params[] = $module;
    $param_type .= 's';
}

$where_sql = !empty($where_clauses) ? 'WHERE ' . implode(' AND ', $where_clauses) : '';

// Get data
$sql = "SELECT id, date_logged, username, action, module, description, reference_type, reference_id, ip_address
        FROM po_activity_log
        $where_sql
        ORDER BY date_logged DESC";

$stmt = db_prepare_execute($conn, $sql, $param_type, $params);
$logs = $stmt ? db_fetch_all($stmt) : array();
mysqli_stmt_close($stmt);

// Send CSV headers
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="audit_logs_' . date('Y-m-d_H-i-s') . '.csv"');

$output = fopen('php://output', 'w');

// Write headers
fputcsv($output, array('Log ID', 'Timestamp', 'Username', 'Action', 'Module', 'Description', 'Reference Type', 'Reference ID', 'IP Address'));

// Write data
foreach ($logs as $log) {
    fputcsv($output, array(
        $log['id'],
        $log['date_logged'],
        $log['username'],
        $log['action'],
        $log['module'],
        $log['description'],
        $log['reference_type'],
        $log['reference_id'],
        $log['ip_address']
    ));
}

fclose($output);
exit();
```

### Update Sidebar Navigation

**Location:** `includes/sidebar.php` (Admin section)

**Add this after the Employees section:**

```php
                        <div class="sb-sidenav-menu-heading">Admin</div>
                        <a class="nav-link <?php echo is_active('admin_users', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/users/list.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-user-shield"></i></div>
                            Staff Users
                        </a>
                        <a class="nav-link <?php echo is_active('admin_audit_logs', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/audit_logs/view.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-history"></i></div>
                            Audit Logs
                        </a>
```

---

## DEPLOYMENT CHECKLIST

### Before Deploying Staff User Management

- [ ] Copy `modules/admin/users/` directory
- [ ] Update `includes/sidebar.php` with nav links
- [ ] Run database migration (add columns to po_users)
- [ ] Add helper functions to `includes/fn/helpers.php`
- [ ] Test user creation form
- [ ] Test user editing
- [ ] Test user deactivation
- [ ] Verify audit logging on create/edit/delete

### Before Deploying Audit Log Viewer

- [ ] Copy `modules/admin/audit_logs/` directory
- [ ] Create additional columns in po_activity_log if needed
- [ ] Update `includes/sidebar.php` with nav links
- [ ] Test filter functionality
- [ ] Test pagination
- [ ] Test CSV export
- [ ] Test modal details view

### Testing Checklist

**Staff User Management:**
1. Create new Admin user
2. Create new Accounting user
3. Create new Canteen user
4. Edit user (change password, name, role)
5. Deactivate user (verify can't log in)
6. Verify activity logs show all changes

**Audit Log Viewer:**
1. Filter by date range
2. Filter by user
3. Filter by action
4. Filter by module
5. Search in description
6. Export to CSV (open file, verify format)
7. Check pagination with >50 items

---

## ESTIMATED IMPLEMENTATION TIME

| Task | Time |
|------|------|
| Create staff user list, manage, process files | 1.5 hours |
| Create audit log viewer | 1 hour |
| Create export functionality | 0.5 hours |
| Database migrations & helper functions | 0.5 hours |
| Update sidebar & navigation | 0.5 hours |
| Testing & debugging | 1 hour |
| **TOTAL** | **5 hours** |

---

**Ready to implement? Copy-paste the code files above into your modules directory and run the database migration.**
