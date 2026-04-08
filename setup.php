<?php
/**
 * setup.php — One-time database setup script
 * PHP 5.6.3 Compatible
 *
 * Run this ONCE to:
 *   1. Execute the SQL setup file (create po_ tables + seed data)
 *   2. Hash default passwords properly using password_hash()
 *   3. Verify all tables were created
 *
 * Access: http://localhost/pre-order/setup.php
 * DELETE THIS FILE after successful setup!
 */

// Prevent accidental re-runs in production
$SETUP_KEY = 'burlington2026';
$provided_key = isset($_GET['key']) ? $_GET['key'] : '';

require_once dirname(__FILE__) . '/config/constants.php';

// Create the preorder database first (before database.php tries to connect to it)
$_setup_conn = mysqli_connect('127.0.0.1', 'root', '', '', 3306);
if ($_setup_conn) {
    mysqli_query($_setup_conn, "CREATE DATABASE IF NOT EXISTS `preorder` DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci");
    mysqli_close($_setup_conn);
}

require_once dirname(__FILE__) . '/config/database.php';

// ============================================================
// HTML HEADER
// ============================================================
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Pre-Order System — Database Setup</title>
    <link rel="icon" type="image/png" href="<?php echo BASE_URL; ?>/assets/image/logo.png" />
    <link rel="shortcut icon" type="image/png" href="<?php echo BASE_URL; ?>/assets/image/logo.png" />
    <link rel="apple-touch-icon" href="<?php echo BASE_URL; ?>/assets/image/logo.png" />
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; max-width: 800px; margin: 40px auto; padding: 0 20px; background: #f8f9fa; color: #333; }
        h1 { color: #0d6efd; border-bottom: 2px solid #0d6efd; padding-bottom: 10px; }
        .step { background: #fff; border: 1px solid #dee2e6; border-radius: 8px; padding: 15px 20px; margin: 15px 0; }
        .step h3 { margin-top: 0; }
        .success { color: #198754; }
        .error { color: #dc3545; }
        .warning { color: #fd7e14; }
        .info { color: #0d6efd; }
        code { background: #e9ecef; padding: 2px 6px; border-radius: 3px; font-size: 13px; }
        pre { background: #212529; color: #f8f9fa; padding: 15px; border-radius: 8px; overflow-x: auto; font-size: 13px; }
        .btn { display: inline-block; padding: 10px 20px; background: #0d6efd; color: #fff; text-decoration: none; border-radius: 5px; margin: 10px 5px 10px 0; }
        .btn:hover { background: #0b5ed7; }
        .btn-danger { background: #dc3545; }
        .btn-danger:hover { background: #bb2d3b; }
        table { border-collapse: collapse; width: 100%; }
        th, td { padding: 8px 12px; border: 1px solid #dee2e6; text-align: left; font-size: 14px; }
        th { background: #e9ecef; }
    </style>
</head>
<body>
    <h1>&#128736; Pre-Order System — Database Setup</h1>

<?php if ($provided_key !== $SETUP_KEY): ?>
    <div class="step">
        <h3 class="warning">&#9888; Security Check</h3>
        <p>To run setup, add the setup key to the URL:</p>
        <pre>http://localhost/pre-order/setup.php?key=<?php echo $SETUP_KEY; ?></pre>
        <p class="info">This prevents accidental execution.</p>
    </div>
</body></html>
<?php exit; endif; ?>

<?php
// ============================================================
// STEP 1: Run SQL Setup
// ============================================================
echo '<div class="step"><h3>Step 1: Create Tables</h3>';

$sql_file = dirname(__FILE__) . '/sql/po_database_setup.sql';
if (!file_exists($sql_file)) {
    echo '<p class="error">&#10060; SQL file not found: ' . $sql_file . '</p>';
    echo '</div></body></html>';
    exit;
}

$sql_content = file_get_contents($sql_file);

// Split by semicolons (simple split — works for our clean SQL)
$statements = array_filter(
    array_map('trim', explode(';', $sql_content)),
    function($s) {
        // Filter out comments and empty lines
        $s = trim($s);
        if (empty($s)) return false;
        if (strpos($s, '--') === 0) return false;
        return true;
    }
);

$success_count = 0;
$error_count = 0;
$errors = array();

foreach ($statements as $sql) {
    // Skip pure comment blocks
    $clean_sql = preg_replace('/--[^\n]*/', '', $sql);
    $clean_sql = trim($clean_sql);
    if (empty($clean_sql)) continue;

    $result = mysqli_query($conn, $sql);
    if ($result) {
        $success_count++;
    } else {
        $err = mysqli_error($conn);
        // Ignore "table already exists" errors for idempotency
        if (stripos($err, 'already exists') === false) {
            $error_count++;
            $errors[] = $err . ' | SQL: ' . substr($sql, 0, 100);
        }
    }
}

echo '<p class="success">&#9989; Executed ' . $success_count . ' SQL statements successfully.</p>';
if ($error_count > 0) {
    echo '<p class="error">&#10060; ' . $error_count . ' errors:</p><ul>';
    foreach ($errors as $e) {
        echo '<li><code>' . htmlspecialchars($e) . '</code></li>';
    }
    echo '</ul>';
} else {
    echo '<p class="success">No errors.</p>';
}
echo '</div>';

// ============================================================
// STEP 2: Verify Tables
// ============================================================
echo '<div class="step"><h3>Step 2: Verify Tables</h3>';

$expected_tables = array(
    'po_sections', 'po_categories', 'po_units', 'po_users',
    'po_items', 'po_cycles', 'po_prices',
    'po_preorders', 'po_preorder_items',
    'po_balances', 'po_payments', 'po_fulfillment',
    'po_supplier_orders', 'po_supplier_order_items',
    'po_activity_log'
);

echo '<table><tr><th>#</th><th>Table</th><th>Status</th><th>Rows</th></tr>';
$all_ok = true;
$i = 1;
foreach ($expected_tables as $table) {
    $check = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM `" . $table . "`");
    if ($check) {
        $row = mysqli_fetch_assoc($check);
        echo '<tr><td>' . $i . '</td><td><code>' . $table . '</code></td>';
        echo '<td class="success">&#9989; Exists</td>';
        echo '<td>' . $row['cnt'] . ' rows</td></tr>';
    } else {
        echo '<tr><td>' . $i . '</td><td><code>' . $table . '</code></td>';
        echo '<td class="error">&#10060; Missing</td><td>—</td></tr>';
        $all_ok = false;
    }
    $i++;
}
echo '</table>';

if ($all_ok) {
    echo '<p class="success">&#9989; All 15 tables verified.</p>';
} else {
    echo '<p class="error">&#10060; Some tables are missing. Check the SQL file.</p>';
}
echo '</div>';

// ============================================================
// STEP 3: Hash Default Passwords
// ============================================================
echo '<div class="step"><h3>Step 3: Set Default Passwords</h3>';

$default_password = 'preorder123';
$hashed = password_hash($default_password, PASSWORD_DEFAULT);

// Update the placeholder hashes for default staff accounts
$update_sql = "UPDATE po_users SET password = ? WHERE password LIKE '%placeholder_hash%'";
$stmt = mysqli_prepare($conn, $update_sql);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 's', $hashed);
    mysqli_stmt_execute($stmt);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if ($affected > 0) {
        echo '<p class="success">&#9989; Updated ' . $affected . ' account(s) with hashed password.</p>';
    } else {
        echo '<p class="info">&#8505; No placeholder passwords found (already set?).</p>';
    }
} else {
    echo '<p class="error">&#10060; Failed to prepare password update: ' . mysqli_error($conn) . '</p>';
}

echo '<p><strong>Default credentials:</strong></p>';
echo '<table>';
echo '<tr><th>Username</th><th>Password</th><th>Role</th></tr>';
echo '<tr><td><code>po_admin</code></td><td><code>' . $default_password . '</code></td><td>PreOrderAdmin</td></tr>';
echo '<tr><td><code>po_accounting</code></td><td><code>' . $default_password . '</code></td><td>Accounting</td></tr>';
echo '<tr><td><code>po_canteen</code></td><td><code>' . $default_password . '</code></td><td>Canteen</td></tr>';
echo '</table>';
echo '<p class="warning">&#9888; <strong>Change these passwords immediately after first login!</strong></p>';
echo '</div>';

// ============================================================
// STEP 4: Seed Data Summary
// ============================================================
echo '<div class="step"><h3>Step 4: Seed Data Summary</h3>';

$seed_checks = array(
    array('table' => 'po_sections', 'label' => 'Sections'),
    array('table' => 'po_categories', 'label' => 'Categories'),
    array('table' => 'po_units', 'label' => 'Units'),
    array('table' => 'po_users', 'label' => 'Staff Accounts'),
    array('table' => 'po_items', 'label' => 'Sample Items'),
);

echo '<table><tr><th>Data</th><th>Count</th></tr>';
foreach ($seed_checks as $sc) {
    $r = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM " . $sc['table']);
    $cnt = $r ? mysqli_fetch_assoc($r) : array('cnt' => 0);
    echo '<tr><td>' . $sc['label'] . '</td><td>' . $cnt['cnt'] . '</td></tr>';
}
echo '</table>';
echo '</div>';

// ============================================================
// STEP 5: Link to existing POS data
// ============================================================
echo '<div class="step"><h3>Step 5: Existing POS Data</h3>';

$pos_checks = array(
    array('sql' => "SELECT COUNT(*) AS cnt FROM " . POS_DB . ".employees", 'label' => 'Employees (POS)'),
    array('sql' => "SELECT COUNT(*) AS cnt FROM " . POS_DB . ".supplier", 'label' => 'Suppliers (POS)'),
    array('sql' => "SELECT COUNT(*) AS cnt FROM " . POS_DB . ".accounts", 'label' => 'POS Accounts'),
);

echo '<table><tr><th>POS Table</th><th>Records</th></tr>';
foreach ($pos_checks as $pc) {
    $r = mysqli_query($conn, $pc['sql']);
    $cnt = $r ? mysqli_fetch_assoc($r) : array('cnt' => '?');
    echo '<tr><td>' . $pc['label'] . '</td><td>' . $cnt['cnt'] . '</td></tr>';
}
echo '</table>';
echo '<p class="info">&#8505; Pre-order system references these POS tables (read-only). No modifications made.</p>';
echo '</div>';

// ============================================================
// DONE
// ============================================================
echo '<div class="step">';
echo '<h3 class="success">&#127881; Setup Complete!</h3>';
echo '<p>The pre-order database has been initialized. You can now:</p>';
echo '<ul>';
echo '<li><a href="' . BASE_URL . '/login.php">Go to Login Page</a></li>';
echo '<li>Login with <code>po_admin</code> / <code>preorder123</code></li>';
echo '</ul>';
echo '<p class="error"><strong>&#128274; DELETE THIS FILE (setup.php) after setup is complete!</strong></p>';
echo '</div>';

?>
</body>
</html>
