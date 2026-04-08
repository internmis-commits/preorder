<?php
/**
 * Migration Status & Runner — Check and apply pending database migrations
 * PHP 5.6.3 Compatible
 *
 * Safe approach: checks for each migration's effects (table/column existence)
 * rather than tracking migration history in a separate table.
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_admin();

$page_title   = 'Database Migrations';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'admin_migrations';

/**
 * Check if a column exists in a table.
 * Uses information_schema (MariaDB/MySQL does NOT support prepared SHOW statements).
 */
function migration_column_exists($conn, $table, $column) {
    $sql = "SELECT COUNT(*) AS cnt FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?";
    $stmt = db_prepare_execute($conn, $sql, 'ss', array($table, $column));
    if ($stmt === false) return false;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return ($row && (int)$row['cnt'] > 0);
}

/**
 * Check if a table exists.
 * Uses information_schema (MariaDB/MySQL does NOT support prepared SHOW statements).
 */
function migration_table_exists($conn, $table) {
    $sql = "SELECT COUNT(*) AS cnt FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_name = ?";
    $stmt = db_prepare_execute($conn, $sql, 's', array($table));
    if ($stmt === false) return false;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return ($row && (int)$row['cnt'] > 0);
}

/**
 * Check if an index exists on a table.
 * Uses information_schema (MariaDB/MySQL does NOT support prepared SHOW statements).
 */
function migration_index_exists($conn, $table, $index_name) {
    $sql = "SELECT COUNT(*) AS cnt FROM information_schema.statistics
            WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?";
    $stmt = db_prepare_execute($conn, $sql, 'ss', array($table, $index_name));
    if ($stmt === false) return false;
    $row = db_fetch_one($stmt);
    mysqli_stmt_close($stmt);
    return ($row && (int)$row['cnt'] > 0);
}

/**
 * Safely add a column if it does not exist (MySQL 5.6 / MariaDB compatible).
 * Returns true on success or if column already exists, error string on failure.
 */
function migration_safe_add_column($conn, $table, $column, $definition) {
    if (migration_column_exists($conn, $table, $column)) {
        return true; // already exists
    }
    $sql = "ALTER TABLE `$table` ADD COLUMN `$column` $definition";
    $ok = mysqli_query($conn, $sql);
    if (!$ok) {
        // Treat "Duplicate column name" as success (column already exists)
        if (strpos(mysqli_error($conn), 'Duplicate column') !== false) {
            return true;
        }
        return 'Failed adding ' . $table . '.' . $column . ': ' . mysqli_error($conn);
    }
    return true;
}

/**
 * Safely add an index if it does not exist.
 * Returns true on success or if index already exists, error string on failure.
 */
function migration_safe_add_index($conn, $table, $index_name, $definition) {
    if (migration_index_exists($conn, $table, $index_name)) {
        return true;
    }
    $sql = "ALTER TABLE `$table` ADD KEY `$index_name` ($definition)";
    $ok = mysqli_query($conn, $sql);
    if (!$ok) {
        // Treat "Duplicate key name" as success (index already exists)
        if (strpos(mysqli_error($conn), 'Duplicate key') !== false) {
            return true;
        }
        return 'Failed adding index ' . $index_name . ': ' . mysqli_error($conn);
    }
    return true;
}

/**
 * Run a single non-DDL query (UPDATE, INSERT, etc). Returns true or error string.
 */
function migration_safe_query($conn, $sql) {
    $ok = mysqli_query($conn, $sql);
    if (!$ok) {
        return 'Query failed: ' . mysqli_error($conn);
    }
    return true;
}

/**
 * Apply migration via raw SQL file (for simple migrations without column conflicts).
 * Returns true or error string.
 */
function migration_apply_sql_file($conn, $file_path) {
    $sql_content = file_get_contents($file_path);
    if (empty($sql_content)) {
        return 'SQL file is empty.';
    }
    $ok = mysqli_multi_query($conn, $sql_content);
    if ($ok) {
        do {
            $result = mysqli_store_result($conn);
            if ($result) {
                mysqli_free_result($result);
            }
        } while (mysqli_more_results($conn) && mysqli_next_result($conn));

        if (mysqli_errno($conn)) {
            return 'Partially applied: ' . mysqli_error($conn);
        }
        return true;
    }
    return 'Failed: ' . mysqli_error($conn);
}

// ============================================================
// PHP-based idempotent apply functions per migration
// (MySQL 5.6 does not support ADD COLUMN IF NOT EXISTS)
// ============================================================

/**
 * Migration 002: Add markup, delivery & debt support.
 * Uses per-column checks to avoid duplicate column errors.
 */
function migration_apply_002($conn) {
    $errors = array();

    // 1) Add markup/SRP fields to po_prices
    $cols = array(
        array('po_prices', 'supplier_price', "decimal(10,2) NULL AFTER `cycle_id`"),
        array('po_prices', 'markup',         "decimal(10,2) NULL AFTER `supplier_price`"),
        array('po_prices', 'srp',            "decimal(10,2) NULL AFTER `markup`"),
    );
    foreach ($cols as $c) {
        $r = migration_safe_add_column($conn, $c[0], $c[1], $c[2]);
        if ($r !== true) { $errors[] = $r; }
    }

    // Backfill existing rows
    migration_safe_query($conn,
        "UPDATE `po_prices` SET `supplier_price` = `price`, `markup` = 0.00, `srp` = `price`
         WHERE `supplier_price` IS NULL OR `srp` IS NULL"
    );

    // 2) Add actual delivery columns to po_preorder_items
    $cols2 = array(
        array('po_preorder_items', 'actual_quantity',   "decimal(10,2) NULL AFTER `quantity`"),
        array('po_preorder_items', 'actual_line_total', "decimal(10,2) NULL AFTER `line_total`"),
        array('po_preorder_items', 'is_delivery_final', "tinyint(1) NOT NULL DEFAULT 0 AFTER `actual_line_total`"),
    );
    foreach ($cols2 as $c) {
        $r = migration_safe_add_column($conn, $c[0], $c[1], $c[2]);
        if ($r !== true) { $errors[] = $r; }
    }

    // Backfill actual_quantity
    migration_safe_query($conn,
        "UPDATE `po_preorder_items` SET `actual_quantity` = `quantity` WHERE `actual_quantity` IS NULL"
    );

    // 3) Create debt ledger table
    $r = migration_safe_query($conn,
        "CREATE TABLE IF NOT EXISTS `po_employee_debt_ledger` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `preorder_id` int(11) NOT NULL,
            `employee_id` int(11) NOT NULL,
            `cycle_id` int(11) NOT NULL,
            `debt_amount` decimal(10,2) NOT NULL,
            `status` varchar(20) NOT NULL DEFAULT 'unpaid',
            `notes` varchar(255) NOT NULL DEFAULT '',
            `created_by` int(11) DEFAULT NULL,
            `date_created` datetime NOT NULL,
            `date_updated` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_preorder` (`preorder_id`),
            KEY `idx_employee` (`employee_id`),
            KEY `idx_cycle` (`cycle_id`),
            KEY `idx_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
    );
    if ($r !== true) { $errors[] = $r; }

    if (!empty($errors)) {
        return implode('; ', $errors);
    }
    return true;
}

/**
 * Migration 004: Extend fulfillment with payment/debt fields.
 * Uses per-column checks to avoid duplicate column errors.
 */
function migration_apply_004($conn) {
    $errors = array();

    // 1) Add payment/debt columns to po_fulfillment
    $cols = array(
        array('po_fulfillment', 'payment_status', "varchar(20) NOT NULL DEFAULT 'pending' AFTER `release_date`"),
        array('po_fulfillment', 'payment_date',   "datetime DEFAULT NULL AFTER `payment_status`"),
        array('po_fulfillment', 'debt_amount',    "decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `payment_date`"),
    );
    foreach ($cols as $c) {
        $r = migration_safe_add_column($conn, $c[0], $c[1], $c[2]);
        if ($r !== true) { $errors[] = $r; }
    }

    // 2) Backfill initial values
    migration_safe_query($conn,
        "UPDATE `po_fulfillment`
         SET `payment_status` = 'pending', `payment_date` = NULL, `debt_amount` = 0.00
         WHERE `payment_status` IS NULL OR `payment_status` NOT IN ('pending', 'paid', 'debt')"
    );

    // 3) Backfill from debt ledger if table exists
    if (migration_table_exists($conn, 'po_employee_debt_ledger')) {
        migration_safe_query($conn,
            "UPDATE `po_fulfillment` f
             JOIN `po_employee_debt_ledger` dl ON dl.preorder_id = f.preorder_id AND dl.status IN ('unpaid', 'partial')
             SET f.payment_status = 'debt', f.debt_amount = dl.debt_amount, f.payment_date = NULL
             WHERE f.status = 'released'"
        );
    }

    // 4) Add index
    $r = migration_safe_add_index($conn, 'po_fulfillment', 'idx_payment_status', '`payment_status`');
    if ($r !== true) { $errors[] = $r; }

    if (!empty($errors)) {
        return implode('; ', $errors);
    }
    return true;
}

/**
 * Migration 005: Add structured fields to activity log.
 * Uses per-column checks to avoid duplicate column errors.
 */
function migration_apply_005($conn) {
    $errors = array();

    $cols = array(
        array('po_activity_log', 'before_data',  "text DEFAULT NULL AFTER `ip_address`"),
        array('po_activity_log', 'after_data',   "text DEFAULT NULL AFTER `before_data`"),
        array('po_activity_log', 'context_data', "text DEFAULT NULL AFTER `after_data`"),
    );
    foreach ($cols as $c) {
        $r = migration_safe_add_column($conn, $c[0], $c[1], $c[2]);
        if ($r !== true) { $errors[] = $r; }
    }

    if (!empty($errors)) {
        return implode('; ', $errors);
    }
    return true;
}

// ============================================================
// Define migration checks
// ============================================================
$migrations = array(
    array(
        'id' => '001',
        'name' => 'Fix price versioning',
        'file' => 'sql/migrations/001_fix_price_versioning.sql',
        'description' => 'Drops UNIQUE KEY on po_prices(item_id, cycle_id) to allow versioned price history.',
        'check' => !migration_index_exists($conn, 'po_prices', 'uk_item_cycle'),
        'applied' => false,
        'apply_php' => false  // use raw SQL file
    ),
    array(
        'id' => '002',
        'name' => 'Add markup, delivery & debt support',
        'file' => 'sql/migrations/002_add_markup_delivery_debt_support.sql',
        'description' => 'Adds supplier_price/markup/srp to po_prices, actual_quantity to po_preorder_items, creates po_employee_debt_ledger.',
        'check' => migration_column_exists($conn, 'po_prices', 'srp')
                    && migration_column_exists($conn, 'po_preorder_items', 'actual_quantity')
                    && migration_table_exists($conn, 'po_employee_debt_ledger'),
        'applied' => false,
        'apply_php' => 'migration_apply_002'  // PHP-based idempotent apply
    ),
    array(
        'id' => '003',
        'name' => 'Add delivery & debt compat tables',
        'file' => 'sql/migrations/003_add_delivery_debt_compat_tables.sql',
        'description' => 'Creates po_deliveries and po_employee_debts compatibility tables.',
        'check' => migration_table_exists($conn, 'po_deliveries')
                    && migration_table_exists($conn, 'po_employee_debts'),
        'applied' => false,
        'apply_php' => false  // uses CREATE TABLE IF NOT EXISTS — already safe
    ),
    array(
        'id' => '004',
        'name' => 'Extend fulfillment payment status',
        'file' => 'sql/migrations/004_extend_fulfillment_payment_status.sql',
        'description' => 'Adds payment_status, payment_date, debt_amount to po_fulfillment.',
        'check' => migration_column_exists($conn, 'po_fulfillment', 'payment_status'),
        'applied' => false,
        'apply_php' => 'migration_apply_004'  // PHP-based idempotent apply
    ),
    array(
        'id' => '005',
        'name' => 'Add activity log structured fields',
        'file' => 'sql/migrations/005_add_activity_log_structured_fields.sql',
        'description' => 'Adds before_data, after_data, context_data to po_activity_log.',
        'check' => migration_column_exists($conn, 'po_activity_log', 'before_data'),
        'applied' => false,
        'apply_php' => 'migration_apply_005'  // PHP-based idempotent apply
    ),
    array(
        'id' => '006',
        'name' => 'Create audit_logs table',
        'file' => 'sql/migrations/006_add_audit_logs_table.sql',
        'description' => 'Creates dedicated audit_logs table for system audit trail.',
        'check' => migration_table_exists($conn, 'audit_logs'),
        'applied' => false,
        'apply_php' => false  // uses CREATE TABLE IF NOT EXISTS — already safe
    )
);

// Mark applied status
foreach ($migrations as &$m) {
    $m['applied'] = $m['check'];
}
unset($m);

$all_applied = true;
$pending_count = 0;
foreach ($migrations as $m) {
    if (!$m['applied']) {
        $all_applied = false;
        $pending_count++;
    }
}

// ============================================================
// Handle Apply action
// ============================================================
$apply_results = array();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'apply_migrations') {
    $csrf_token = isset($_POST['_csrf_token']) ? $_POST['_csrf_token'] : '';
    if (!validate_csrf_token($csrf_token)) {
        set_flash('error', 'Invalid request token.');
    } else {
        foreach ($migrations as &$m) {
            if ($m['applied']) {
                $apply_results[] = array('id' => $m['id'], 'status' => 'skipped', 'message' => 'Already applied.');
                continue;
            }

            // Use PHP-based idempotent apply function if defined
            if (!empty($m['apply_php']) && function_exists($m['apply_php'])) {
                $fn = $m['apply_php'];
                $result = $fn($conn);
                if ($result === true) {
                    $apply_results[] = array('id' => $m['id'], 'status' => 'success', 'message' => 'Applied successfully.');
                    $m['applied'] = true;
                } else {
                    $apply_results[] = array('id' => $m['id'], 'status' => 'error', 'message' => $result);
                }
                continue;
            }

            // Fallback: run raw SQL file via multi_query
            $file_path = dirname(__FILE__) . '/../../' . $m['file'];
            if (!file_exists($file_path)) {
                $apply_results[] = array('id' => $m['id'], 'status' => 'error', 'message' => 'SQL file not found: ' . $m['file']);
                continue;
            }

            $result = migration_apply_sql_file($conn, $file_path);
            if ($result === true) {
                $apply_results[] = array('id' => $m['id'], 'status' => 'success', 'message' => 'Applied successfully.');
                $m['applied'] = true;
            } else {
                $apply_results[] = array('id' => $m['id'], 'status' => 'warning', 'message' => $result);
            }
        }
        unset($m);

        // Log activity
        $applied_count = 0;
        foreach ($apply_results as $r) {
            if ($r['status'] === 'success') $applied_count++;
        }
        if ($applied_count > 0) {
            log_activity($conn, get_current_user_id(), get_current_user_name(),
                'Migrations Applied', 'system',
                $applied_count . ' database migration(s) applied.',
                null, 'system');
        }

        // Re-evaluate ALL migration statuses from the live database
        $migrations[0]['applied'] = !migration_index_exists($conn, 'po_prices', 'uk_item_cycle');
        $migrations[1]['applied'] = migration_column_exists($conn, 'po_prices', 'srp')
                                     && migration_column_exists($conn, 'po_preorder_items', 'actual_quantity')
                                     && migration_table_exists($conn, 'po_employee_debt_ledger');
        $migrations[2]['applied'] = migration_table_exists($conn, 'po_deliveries')
                                     && migration_table_exists($conn, 'po_employee_debts');
        $migrations[3]['applied'] = migration_column_exists($conn, 'po_fulfillment', 'payment_status');
        $migrations[4]['applied'] = migration_column_exists($conn, 'po_activity_log', 'before_data');
        $migrations[5]['applied'] = migration_table_exists($conn, 'audit_logs');

        $all_applied = true;
        $pending_count = 0;
        foreach ($migrations as $m) {
            if (!$m['applied']) {
                $all_applied = false;
                $pending_count++;
            }
        }
    }
}

require_once dirname(__FILE__) . '/../../includes/header.php';
require_once dirname(__FILE__) . '/../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<h1 class="mt-4">
    <i class="fas fa-database me-2"></i>Database Migrations
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>/modules/admin/dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Migrations</li>
</ol>

<?php if ($all_applied): ?>
<div class="alert alert-success d-flex align-items-center" role="alert">
    <i class="fas fa-check-circle fa-lg me-3"></i>
    <div><strong>All migrations applied.</strong> The database schema is up to date.</div>
</div>
<?php else: ?>
<div class="alert alert-warning d-flex align-items-center" role="alert">
    <i class="fas fa-exclamation-triangle fa-lg me-3"></i>
    <div><strong><?php echo $pending_count; ?> migration(s) pending.</strong> Some features may not work correctly until all migrations are applied.</div>
</div>
<?php endif; ?>

<?php if (!empty($apply_results)): ?>
<div class="card mb-4">
    <div class="card-header"><i class="fas fa-terminal me-1"></i> Migration Results</div>
    <div class="card-body">
        <?php foreach ($apply_results as $r): ?>
            <?php
            $badge = 'bg-secondary';
            if ($r['status'] === 'success') $badge = 'bg-success';
            elseif ($r['status'] === 'error') $badge = 'bg-danger';
            elseif ($r['status'] === 'warning') $badge = 'bg-warning text-dark';
            elseif ($r['status'] === 'skipped') $badge = 'bg-secondary';
            ?>
            <div class="mb-2">
                <span class="badge <?php echo $badge; ?>"><?php echo strtoupper($r['status']); ?></span>
                <strong>Migration <?php echo esc($r['id']); ?>:</strong>
                <?php echo esc($r['message']); ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-list me-1"></i> Migration Status</div>
        <?php if (!$all_applied): ?>
        <form method="post" style="display:inline">
            <?php echo csrf_token_field(); ?>
            <input type="hidden" name="action" value="apply_migrations" />
            <button type="submit" class="btn btn-warning btn-sm"
                    onclick="return confirm('Apply all pending migrations? This will modify the database schema.')">
                <i class="fas fa-play me-1"></i> Apply Pending Migrations
            </button>
        </form>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <table class="table table-bordered table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:60px">#</th>
                    <th>Migration</th>
                    <th>Description</th>
                    <th style="width:100px" class="text-center">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($migrations as $m): ?>
                <tr>
                    <td><strong><?php echo esc($m['id']); ?></strong></td>
                    <td><?php echo esc($m['name']); ?></td>
                    <td class="small text-muted"><?php echo esc($m['description']); ?></td>
                    <td class="text-center">
                        <?php if ($m['applied']): ?>
                            <span class="badge bg-success"><i class="fas fa-check"></i> Applied</span>
                        <?php else: ?>
                            <span class="badge bg-danger"><i class="fas fa-times"></i> Pending</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once dirname(__FILE__) . '/../../includes/footer.php'; ?>
