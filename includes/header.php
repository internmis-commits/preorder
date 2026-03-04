<?php
/**
 * header.php — Top navigation bar + HTML head
 * Requires: $page_title (string) set before including
 * PHP 5.6.3 Compatible
 */
if (!defined('BASE_URL')) {
    require_once dirname(__FILE__) . '/../config/constants.php';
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
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title) : 'Pre-Order System'; ?> — Burlington Pre-Order</title>
    <!-- Simple DataTables CSS -->
    <link href="https://cdn.jsdelivr.net/npm/simple-datatables@7.1.2/dist/style.min.css" rel="stylesheet" />
    <!-- SB Admin CSS (includes Bootstrap 5) -->
    <link href="<?php echo $_tpl; ?>/css/styles.css" rel="stylesheet" />
    <!-- Custom Pre-Order CSS -->
    <link href="<?php echo $_base; ?>/assets/css/preorder.css" rel="stylesheet" />
    <!-- FontAwesome -->
    <script src="https://use.fontawesome.com/releases/v6.3.0/js/all.js" crossorigin="anonymous"></script>
</head>
<body class="sb-nav-fixed">
    <!-- ========== TOP NAVBAR ========== -->
    <nav class="sb-topnav navbar navbar-expand navbar-dark bg-dark">
        <!-- Brand -->
        <a class="navbar-brand ps-3" href="<?php echo $_base; ?>/index.php">
            <i class="fas fa-shopping-basket me-1"></i> Burlington Pre-Order
        </a>
        <!-- Sidebar Toggle -->
        <button class="btn btn-link btn-sm order-1 order-lg-0 me-4 me-lg-0" id="sidebarToggle" href="#!">
            <i class="fas fa-bars"></i>
        </button>
        <!-- Spacer -->
        <div class="d-none d-md-inline-block form-inline ms-auto me-0 me-md-3 my-2 my-md-0"></div>
        <!-- User Dropdown -->
        <ul class="navbar-nav ms-auto ms-md-0 me-3 me-lg-4">
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle" id="navbarDropdown" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-user fa-fw"></i>
                    <span class="d-none d-md-inline ms-1">
                        <?php echo isset($current_user) ? htmlspecialchars($current_user) : 'User'; ?>
                    </span>
                </a>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                    <li>
                        <span class="dropdown-item-text small text-muted">
                            Role: <?php echo isset($current_role) ? htmlspecialchars($current_role) : 'N/A'; ?>
                        </span>
                    </li>
                    <li><hr class="dropdown-divider" /></li>
                    <li><a class="dropdown-item" href="<?php echo $_base; ?>/modules/auth/logout.php">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a></li>
                </ul>
            </li>
        </ul>
    </nav>
    <!-- ========== LAYOUT WRAPPER ========== -->
    <div id="layoutSidenav">
