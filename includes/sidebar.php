<?php
/**
 * sidebar.php — Role-aware sidebar navigation
 * Requires: $current_role, $active_page set before including
 * PHP 5.6.3 Compatible
 */
if (!defined('BASE_URL')) {
    require_once dirname(__FILE__) . '/../config/constants.php';
}
$_base = BASE_URL;

// Helper: check if a page is active
if (!function_exists('is_active')) {
    function is_active($page, $current) {
        return ($page === $current) ? 'active' : '';
    }
}
$active_page = isset($active_page) ? $active_page : '';
?>
        <!-- ========== SIDEBAR ========== -->
        <div id="layoutSidenav_nav">
            <nav class="sb-sidenav accordion sb-sidenav-dark" id="sidenavAccordion">
                <div class="sb-sidenav-menu">
                    <div class="nav">

<?php if (isset($current_role) && $current_role === ROLE_EMPLOYEE): ?>
                        <!-- ===== EMPLOYEE SIDEBAR ===== -->
                        <div class="sb-sidenav-menu-heading">Main Menu</div>
                        <a class="nav-link <?php echo is_active('employee_dashboard', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/employee/dashboard.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-tachometer-alt"></i></div>
                            Dashboard
                        </a>
                        <a class="nav-link <?php echo is_active('employee_preorder', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/employee/preorder_form.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-cart-plus"></i></div>
                            New Pre-Order
                        </a>
                        <a class="nav-link <?php echo is_active('employee_orders', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/employee/my_orders.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-list-alt"></i></div>
                            My Orders
                        </a>

<?php elseif (isset($current_role) && ($current_role === ROLE_ADMIN)): ?>
                        <!-- ===== ADMIN SIDEBAR ===== -->
                        <div class="sb-sidenav-menu-heading">Dashboard</div>
                        <a class="nav-link <?php echo is_active('admin_dashboard', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/dashboard.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-tachometer-alt"></i></div>
                            Dashboard
                        </a>

                        <div class="sb-sidenav-menu-heading">Management</div>
                        <a class="nav-link <?php echo is_active('admin_cycles', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/cycles/list.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-calendar-week"></i></div>
                            Weekly Cycles
                        </a>
                        <a class="nav-link <?php echo is_active('admin_items', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/items/list.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-boxes-stacked"></i></div>
                            Item Catalog
                        </a>
                        <a class="nav-link <?php echo is_active('admin_prices', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/prices/set_prices.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-tags"></i></div>
                            Pricing
                        </a>

                        <div class="sb-sidenav-menu-heading">Orders</div>
                        <a class="nav-link <?php echo is_active('admin_orders', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/orders/list.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-clipboard-list"></i></div>
                            All Orders
                        </a>

                        <div class="sb-sidenav-menu-heading">People</div>
                        <a class="nav-link <?php echo is_active('admin_employees', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/employees/list.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-users"></i></div>
                            Employees
                        </a>

<?php elseif (isset($current_role) && $current_role === ROLE_ACCOUNTING): ?>
                        <!-- ===== ACCOUNTING SIDEBAR ===== -->
                        <div class="sb-sidenav-menu-heading">Dashboard</div>
                        <a class="nav-link <?php echo is_active('acct_dashboard', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/accounting/dashboard.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-tachometer-alt"></i></div>
                            Dashboard
                        </a>

                        <div class="sb-sidenav-menu-heading">Summaries</div>
                        <a class="nav-link <?php echo is_active('acct_summary_employee', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/accounting/summary_employee.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-user-tag"></i></div>
                            Per Employee
                        </a>
                        <a class="nav-link <?php echo is_active('acct_summary_item', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/accounting/summary_item.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-box"></i></div>
                            Per Item
                        </a>
                        <a class="nav-link <?php echo is_active('acct_summary_category', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/accounting/summary_category.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-layer-group"></i></div>
                            Per Category
                        </a>

                        <div class="sb-sidenav-menu-heading">Operations</div>
                        <a class="nav-link <?php echo is_active('acct_supplier_order', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/accounting/supplier_order.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-truck"></i></div>
                            Supplier Orders
                        </a>
                        <a class="nav-link <?php echo is_active('acct_payments', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/accounting/payments/list.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-money-bill-wave"></i></div>
                            Payments
                        </a>
                        <a class="nav-link <?php echo is_active('acct_billing', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/accounting/billing.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                            Billing
                        </a>

<?php elseif (isset($current_role) && $current_role === ROLE_CANTEEN): ?>
                        <!-- ===== CANTEEN SIDEBAR ===== -->
                        <div class="sb-sidenav-menu-heading">Main Menu</div>
                        <a class="nav-link <?php echo is_active('canteen_dashboard', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/canteen/dashboard.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-tachometer-alt"></i></div>
                            Dashboard
                        </a>
                        <a class="nav-link <?php echo is_active('canteen_fulfillment', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/canteen/fulfillment.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-hand-holding-heart"></i></div>
                            Fulfillment
                        </a>

<?php endif; ?>

                    </div>
                </div>
                <!-- Sidebar Footer -->
                <div class="sb-sidenav-footer">
                    <div class="small">Logged in as:</div>
                    <?php echo isset($current_user) ? htmlspecialchars($current_user) : 'User'; ?>
                    <div class="small text-muted mt-1">
                        <?php echo isset($current_role) ? htmlspecialchars($current_role) : ''; ?>
                    </div>
                </div>
            </nav>
        </div>
        <!-- ========== MAIN CONTENT WRAPPER ========== -->
        <div id="layoutSidenav_content">
            <main>
                <div class="container-fluid px-4">
