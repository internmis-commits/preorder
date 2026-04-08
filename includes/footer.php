<?php
/**
 * footer.php — Page footer + closing scripts
 * PHP 5.6.3 Compatible
 */
if (!defined('BASE_URL')) {
    require_once dirname(__FILE__) . '/../config/constants.php';
}
$_base = BASE_URL;
$_tpl  = BASE_URL . '/startbootstrap-sb-admin-gh-pages';
?>
                </div><!-- /.container-fluid -->
            </main>
            <!-- ========== FOOTER ========== -->
            <footer class="py-4 bg-light mt-auto preorder-app-footer">
                <div class="container-fluid px-4">
                    <div class="d-flex align-items-center justify-content-between small preorder-app-footer-inner">
                        <div class="text-muted preorder-footer-left">
                            &copy; <?php echo date('Y'); ?> Burlington Industries &mdash; Pre-Order System v1.0
                        </div>
                        <div class="text-muted preorder-footer-right">
                            Built for Burlington Employees
                        </div>
                    </div>
                </div>
            </footer>
        </div><!-- /#layoutSidenav_content -->
    </div><!-- /#layoutSidenav -->

    <!-- ========== SCRIPTS ========== -->
    <!-- Bootstrap Bundle (includes Popper) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <!-- SB Admin Scripts (sidebar toggle) -->
    <script src="<?php echo $_tpl; ?>/js/scripts.js"></script>
    <!-- Simple DataTables -->
    <script src="https://cdn.jsdelivr.net/npm/simple-datatables@7.1.2/dist/umd/simple-datatables.min.js" crossorigin="anonymous"></script>
    <!-- Custom Pre-Order JS -->
    <script src="<?php echo $_base; ?>/assets/js/preorder.js"></script>
</body>
</html>
