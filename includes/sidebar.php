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
                        <a class="nav-link <?php echo is_active('admin_items', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/items/list.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-boxes-stacked"></i></div>
                            Item Catalog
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

                        <div class="sb-sidenav-menu-heading">Monitoring</div>
                        <a class="nav-link <?php echo is_active('admin_monitoring', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/monitoring/dashboard.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-chart-line"></i></div>
                            Monitoring Dashboard
                        </a>
                        <a class="nav-link <?php echo is_active('admin_audit_log', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/monitoring/audit_log.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-clipboard-check"></i></div>
                            Audit Log
                        </a>

                        <div class="sb-sidenav-menu-heading">System</div>
                        <a class="nav-link <?php echo is_active('admin_migrations', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/admin/migrations.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-database"></i></div>
                            Database Migrations
                        </a>

<?php elseif (isset($current_role) && $current_role === ROLE_ACCOUNTING): ?>
                        <!-- ===== ACCOUNTING SIDEBAR ===== -->
                        <?php
                        $summary_pages = array('acct_summary_employee', 'acct_summary_item', 'acct_summary_category');
                        $operations_pages = array(
                            'acct_cycles',
                            'acct_orders',
                            'acct_supplier_order',
                            'accounting_deliveries',
                            'acct_prices',
                            'acct_price_history',
                            'acct_payments',
                            'acct_billing'
                        );
                        $report_pages = array(
                            'acct_report_employee_orders',
                            'acct_report_supplier_summary',
                            'acct_report_supplier_pdf',
                            'acct_report_employee_debt',
                            'acct_report_paid_unpaid'
                        );

                        $summary_open = in_array($active_page, $summary_pages, true);
                        $operations_open = in_array($active_page, $operations_pages, true);
                        $reports_open = in_array($active_page, $report_pages, true);
                        ?>
                        <div class="sb-sidenav-menu-heading">Dashboard</div>
                        <a class="nav-link <?php echo is_active('acct_dashboard', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/accounting/dashboard.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-tachometer-alt"></i></div>
                            Dashboard
                        </a>

                        <a class="nav-link<?php echo $summary_open ? ' active' : ' collapsed'; ?>"
                           href="#"
                           data-bs-toggle="collapse"
                           data-bs-target="#collapseAcctSummaries"
                           aria-expanded="<?php echo $summary_open ? 'true' : 'false'; ?>"
                           aria-controls="collapseAcctSummaries">
                            <div class="sb-nav-link-icon"><i class="fas fa-layer-group"></i></div>
                            Summaries
                            <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
                        </a>
                        <div class="collapse<?php echo $summary_open ? ' show' : ''; ?>" id="collapseAcctSummaries" data-bs-parent="#sidenavAccordion">
                            <nav class="sb-sidenav-menu-nested nav">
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
                            </nav>
                        </div>

                        <a class="nav-link<?php echo $operations_open ? ' active' : ' collapsed'; ?>"
                           href="#"
                           data-bs-toggle="collapse"
                           data-bs-target="#collapseAcctOperations"
                           aria-expanded="<?php echo $operations_open ? 'true' : 'false'; ?>"
                           aria-controls="collapseAcctOperations">
                            <div class="sb-nav-link-icon"><i class="fas fa-cogs"></i></div>
                            Operations
                            <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
                        </a>
                        <div class="collapse<?php echo $operations_open ? ' show' : ''; ?>" id="collapseAcctOperations" data-bs-parent="#sidenavAccordion">
                            <nav class="sb-sidenav-menu-nested nav">
                                <a class="nav-link <?php echo is_active('acct_cycles', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/admin/cycles/list.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-calendar-week"></i></div>
                                    Weekly Cycles
                                </a>
                                <a class="nav-link <?php echo is_active('acct_orders', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/admin/orders/list.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-clipboard-list"></i></div>
                                    Cycle Orders
                                </a>
                                <a class="nav-link <?php echo is_active('acct_supplier_order', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/accounting/supplier_order.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-truck"></i></div>
                                    Supplier Orders
                                </a>
                                <a class="nav-link <?php echo is_active('accounting_deliveries', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/accounting/deliveries/list.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-dolly"></i></div>
                                    Deliveries
                                </a>
                                <a class="nav-link <?php echo is_active('acct_prices', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/admin/prices/set_prices.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-tags"></i></div>
                                    Set Prices
                                </a>
                                <a class="nav-link <?php echo is_active('acct_price_history', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/admin/prices/price_history.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-history"></i></div>
                                    Price History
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
                            </nav>
                        </div>

                        <a class="nav-link<?php echo $reports_open ? ' active' : ' collapsed'; ?>"
                           href="#"
                           data-bs-toggle="collapse"
                           data-bs-target="#collapseAcctReports"
                           aria-expanded="<?php echo $reports_open ? 'true' : 'false'; ?>"
                           aria-controls="collapseAcctReports">
                            <div class="sb-nav-link-icon"><i class="fas fa-chart-bar"></i></div>
                            Reports
                            <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
                        </a>
                        <div class="collapse<?php echo $reports_open ? ' show' : ''; ?>" id="collapseAcctReports" data-bs-parent="#sidenavAccordion">
                            <nav class="sb-sidenav-menu-nested nav">
                                <a class="nav-link <?php echo is_active('acct_report_employee_orders', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/accounting/reports/employee_orders_report.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-users"></i></div>
                                    Employee Orders
                                </a>
                                <a class="nav-link <?php echo is_active('acct_report_supplier_summary', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/accounting/reports/supplier_order_summary.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-truck-loading"></i></div>
                                    Supplier Summary
                                </a>
                                <a class="nav-link <?php echo is_active('acct_report_supplier_pdf', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/accounting/reports/supplier_preorder_pdf.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-file-pdf"></i></div>
                                    Supplier PDF Report
                                </a>
                                <a class="nav-link <?php echo is_active('acct_report_employee_debt', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/accounting/reports/employee_debt_report.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-file-invoice"></i></div>
                                    Employee Debt
                                </a>
                                <a class="nav-link <?php echo is_active('acct_report_paid_unpaid', $active_page); ?>"
                                   href="<?php echo $_base; ?>/modules/accounting/reports/paid_unpaid_employees.php">
                                    <div class="sb-nav-link-icon"><i class="fas fa-balance-scale"></i></div>
                                    Paid vs Unpaid
                                </a>
                            </nav>
                        </div>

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
                        <a class="nav-link <?php echo is_active('canteen_payments', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/accounting/payments/list.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-money-bill-wave"></i></div>
                            Payments
                        </a>

<?php endif; ?>

                        <!-- ===== COMMON: ALL ROLES ===== -->
                        <div class="sb-sidenav-menu-heading">Account</div>
                        <a class="nav-link <?php echo is_active('change_password', $active_page); ?>"
                           href="<?php echo $_base; ?>/modules/auth/change_password.php">
                            <div class="sb-nav-link-icon"><i class="fas fa-key"></i></div>
                            Change Password
                        </a>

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
                <div class="<?php echo isset($content_container_classes) ? htmlspecialchars($content_container_classes) : 'container-fluid px-4'; ?>">
