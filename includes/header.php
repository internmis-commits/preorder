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
    <link rel="icon" type="image/png" href="<?php echo $_base; ?>/assets/image/logo.png" />
    <link rel="shortcut icon" type="image/png" href="<?php echo $_base; ?>/assets/image/logo.png" />
    <link rel="apple-touch-icon" href="<?php echo $_base; ?>/assets/image/logo.png" />
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@300;400;600;700&display=swap" rel="stylesheet" />
    <!-- Simple DataTables CSS -->
    <link href="https://cdn.jsdelivr.net/npm/simple-datatables@7.1.2/dist/style.min.css" rel="stylesheet" />
    <!-- SB Admin CSS (includes Bootstrap 5) -->
    <link href="<?php echo $_tpl; ?>/css/styles.css" rel="stylesheet" />
    <!-- Custom Pre-Order CSS -->
    <link href="<?php echo $_base; ?>/assets/css/preorder.css" rel="stylesheet" />
    <!-- FontAwesome (CSS webfont — reliable, no JS required) -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css" rel="stylesheet" crossorigin="anonymous" />
</head>
<body class="sb-nav-fixed">
    <!-- ========== TOP NAVBAR ========== -->
    <nav class="sb-topnav navbar navbar-expand navbar-dark bg-dark preorder-topnav">
        <!-- Sidebar Toggle -->
        <button class="btn btn-link btn-sm me-2 ms-2" id="sidebarToggle" type="button" aria-label="Toggle sidebar">
            <i class="fas fa-bars"></i>
        </button>
        <!-- Brand -->
        <a class="navbar-brand ps-1" href="<?php echo $_base; ?>/index.php">
            <img src="<?php echo $_base; ?>/assets/image/logo.png" class="system-logo" alt="Burlington Logo" />
            <span class="system-title">Burlington Pre-Order</span>
        </a>
        <!-- Spacer -->
        <div class="d-none d-md-inline-block form-inline ms-auto me-0 me-md-3 my-2 my-md-0"></div>
        <!-- User / Logout -->
        <ul class="navbar-nav ms-auto ms-md-0 me-3 me-lg-4 preorder-user-nav">
            <li class="nav-item d-none d-md-flex align-items-center preorder-user-chip">
                <span class="preorder-user-icon"><i class="fas fa-user"></i></span>
                <span class="preorder-user-name"><?php echo isset($current_user) ? htmlspecialchars($current_user) : 'User'; ?></span>
            </li>
            <li class="nav-item">
                <a class="nav-link preorder-logout-link" href="<?php echo $_base; ?>/modules/auth/logout.php">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </li>
        </ul>
    </nav>
    <!-- ========== LAYOUT WRAPPER ========== -->
    <div id="layoutSidenav">
