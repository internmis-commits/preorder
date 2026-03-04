<?php
/**
 * login.php — Login Page
 * PHP 5.6.3 Compatible
 *
 * Real authentication via modules/auth/process_login.php
 */
require_once dirname(__FILE__) . '/config/session.php';
require_once dirname(__FILE__) . '/includes/auth_check.php';

// If already logged in, redirect to dashboard
if (is_logged_in()) {
    $dashboard = get_role_dashboard(get_current_user_type());
    header('Location: ' . $dashboard);
    exit;
}

// URL-based messages (for redirects from logout, auth_check, etc.)
$url_msg = isset($_GET['msg']) ? $_GET['msg'] : '';
if ($url_msg === 'logged_out') {
    set_flash('info', 'You have been logged out.');
} elseif ($url_msg === 'login_required') {
    set_flash('warning', 'Please log in to continue.');
}

$_base = BASE_URL;
$_tpl  = BASE_URL . '/startbootstrap-sb-admin-gh-pages';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <title>Login — Burlington Pre-Order</title>
    <link href="<?php echo $_tpl; ?>/css/styles.css" rel="stylesheet" />
    <link href="<?php echo $_base; ?>/assets/css/preorder.css" rel="stylesheet" />
    <script src="https://use.fontawesome.com/releases/v6.3.0/js/all.js" crossorigin="anonymous"></script>
</head>
<body class="bg-dark">
    <div id="layoutAuthentication">
        <div id="layoutAuthentication_content">
            <main>
                <div class="container">
                    <div class="row justify-content-center">
                        <div class="col-lg-5">
                            <div class="card shadow-lg border-0 rounded-lg mt-5">
                                <!-- Card Header -->
                                <div class="card-header bg-primary text-white text-center py-4">
                                    <div class="mb-2">
                                        <i class="fas fa-shopping-basket fa-2x"></i>
                                    </div>
                                    <h4 class="fw-light mb-0">Burlington Pre-Order System</h4>
                                    <small class="text-white-50">Grocery Pre-Order Management</small>
                                </div>
                                <!-- Card Body -->
                                <div class="card-body p-4">
                                    <!-- Flash Messages -->
                                    <?php echo render_flash_messages(); ?>

                                    <form id="loginForm" method="POST" action="<?php echo $_base; ?>/modules/auth/process_login.php">
                                        <!-- Username -->
                                        <div class="form-floating mb-3">
                                            <input class="form-control" id="inputUsername" name="username"
                                                   type="text" placeholder="Username" required
                                                   autocomplete="username" maxlength="100" />
                                            <label for="inputUsername">
                                                <i class="fas fa-user me-1"></i> Username
                                            </label>
                                        </div>
                                        <!-- Password -->
                                        <div class="form-floating mb-3">
                                            <input class="form-control" id="inputPassword" name="password"
                                                   type="password" placeholder="Password" required
                                                   autocomplete="current-password" maxlength="255" />
                                            <label for="inputPassword">
                                                <i class="fas fa-lock me-1"></i> Password
                                            </label>
                                        </div>

                                        <!-- Login Button -->
                                        <div class="d-grid mt-4 mb-0">
                                            <button class="btn btn-primary btn-lg" type="submit" id="btnLogin">
                                                <i class="fas fa-sign-in-alt me-1"></i> Login
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                <!-- Card Footer -->
                                <div class="card-footer text-center py-3 bg-light">
                                    <small class="text-muted">Burlington Industries &copy; <?php echo date('Y'); ?></small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
        <!-- Footer -->
        <div id="layoutAuthentication_footer">
            <footer class="py-4 bg-light mt-auto">
                <div class="container-fluid px-4">
                    <div class="d-flex align-items-center justify-content-between small">
                        <div class="text-muted">Pre-Order System v1.0</div>
                        <div class="text-muted">For Burlington Employees Only</div>
                    </div>
                </div>
            </footer>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="<?php echo $_tpl; ?>/js/scripts.js"></script>
</body>
</html>
