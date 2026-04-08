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
    
    <link rel="icon" type="image/png" href="<?php echo $_base; ?>/assets/image/logo.png" />
    <link rel="shortcut icon" type="image/png" href="<?php echo $_base; ?>/assets/image/logo.png" />
    <link rel="apple-touch-icon" href="<?php echo $_base; ?>/assets/image/logo.png" />

    <link href="<?php echo $_tpl; ?>/css/styles.css" rel="stylesheet" />
    <link href="<?php echo $_base; ?>/assets/css/preorder.css" rel="stylesheet" />
    <script src="https://use.fontawesome.com/releases/v6.3.0/js/all.js" crossorigin="anonymous"></script>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@300;400;600;700&display=swap" rel="stylesheet">
</head>
<body class="dms-login-layout">
    <div class="dms-login-shell">
        <header class="dms-login-header">
            <div class="dms-login-header-inner">
                <div class="dms-brand">
                    <img src="<?php echo $_base; ?>/assets/image/logo.png" class="dms-brand-logo" alt="Burlington Logo" />
                    <div class="dms-brand-text">
                        <strong>Burlington</strong>
                        <small>Pre-Order System</small>
                    </div>
                </div>
                <div class="dms-header-note">Secure login portal for authorized personnel only.</div>
            </div>
        </header>

        <main class="dms-login-main">
            <div class="dms-login-card card border-0">
                <div class="dms-login-card-body">
                    <div class="dms-login-badge-wrap">
                        <span class="dms-login-badge">
                            <i class="fas fa-user-circle"></i>
                            User Login
                        </span>
                    </div>

                    <?php echo render_flash_messages(); ?>

                    <form id="loginForm" method="POST" action="<?php echo $_base; ?>/modules/auth/process_login.php">
                        <?php echo csrf_token_field(); ?>

                        <div class="dms-form-group">
                            <label class="dms-label" for="inputUsername">Username</label>
                            <div class="input-group dms-input-group">
                                <span class="input-group-text"><i class="fas fa-user"></i></span>
                                <input class="form-control dms-input" id="inputUsername" name="username"
                                       type="text" required autofocus autocomplete="username" maxlength="100" />
                            </div>
                        </div>

                        <div class="dms-form-group">
                            <label class="dms-label" for="inputPassword">Password</label>
                            <div class="input-group dms-input-group">
                                <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                <input class="form-control dms-input" id="inputPassword" name="password"
                                       type="password" required autocomplete="current-password" maxlength="255" />
                                <button class="btn dms-eye-btn" type="button" id="togglePassword" aria-label="Toggle password visibility">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="dms-remember-row form-check">
                            <input class="form-check-input dms-remember-input" type="checkbox" id="rememberMe" name="remember_me" value="1" />
                            <label class="form-check-label dms-remember-label" for="rememberMe">Remember Me</label>
                        </div>

                        <button class="btn dms-btn-login" type="submit" id="btnLogin">
                            <i class="fas fa-sign-in-alt"></i>
                            <span>Sign In</span>
                        </button>
                    </form>
                </div>
            </div>
        </main>

        <footer class="dms-login-footer">
            <div class="dms-login-footer-inner">
                <div class="dms-footer-item dms-footer-left">Pre-Order System v1.0</div>
                <div class="dms-footer-item dms-footer-center">Burlington Industries &copy; <?php echo date('Y'); ?></div>
                <div class="dms-footer-item dms-footer-right">For Burlington Employees Only</div>
            </div>
        </footer>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script>
        (function () {
            var loginForm = document.getElementById('loginForm');
            var usernameInput = document.getElementById('inputUsername');
            var toggleButton = document.getElementById('togglePassword');
            var passwordInput = document.getElementById('inputPassword');
            var rememberCheckbox = document.getElementById('rememberMe');
            var storageKey = 'preorder2_remembered_username';
            var rememberDurationMs = 30 * 24 * 60 * 60 * 1000;

            function sanitizeUsername(value) {
                if (typeof value !== 'string') {
                    return '';
                }

                return value
                    .replace(/[\u0000-\u001F\u007F]/g, '')
                    .replace(/[<>]/g, '')
                    .trim()
                    .slice(0, 100);
            }

            function getStorage() {
                try {
                    var testKey = '__preorder2_rm_test__';
                    window.localStorage.setItem(testKey, '1');
                    window.localStorage.removeItem(testKey);
                    return window.localStorage;
                } catch (error) {
                    return null;
                }
            }

            function loadRememberedUsername(storage) {
                if (!storage || !usernameInput || !rememberCheckbox) {
                    return;
                }

                try {
                    var rawValue = storage.getItem(storageKey);
                    if (!rawValue) {
                        return;
                    }

                    var parsedValue = JSON.parse(rawValue);
                    if (!parsedValue || typeof parsedValue.username !== 'string' || typeof parsedValue.expiresAt !== 'number') {
                        storage.removeItem(storageKey);
                        return;
                    }

                    if (parsedValue.expiresAt <= Date.now()) {
                        storage.removeItem(storageKey);
                        return;
                    }

                    var safeUsername = sanitizeUsername(parsedValue.username);
                    if (!safeUsername) {
                        storage.removeItem(storageKey);
                        return;
                    }

                    if (!usernameInput.value) {
                        usernameInput.value = safeUsername;
                    }
                    rememberCheckbox.checked = true;
                } catch (error) {
                    try {
                        storage.removeItem(storageKey);
                    } catch (ignored) {
                        // Ignore storage cleanup errors.
                    }
                }
            }

            function saveRememberedUsername(storage) {
                if (!storage || !usernameInput || !rememberCheckbox) {
                    return;
                }

                var safeUsername = sanitizeUsername(usernameInput.value);

                if (!rememberCheckbox.checked || !safeUsername) {
                    try {
                        storage.removeItem(storageKey);
                    } catch (error) {
                        // Ignore storage cleanup errors.
                    }
                    return;
                }

                var payload = {
                    username: safeUsername,
                    expiresAt: Date.now() + rememberDurationMs
                };

                try {
                    storage.setItem(storageKey, JSON.stringify(payload));
                } catch (error) {
                    // Ignore storage write errors.
                }
            }

            var storage = getStorage();
            loadRememberedUsername(storage);

            if (loginForm) {
                loginForm.addEventListener('submit', function () {
                    saveRememberedUsername(storage);
                });
            }

            if (toggleButton && passwordInput) {
                toggleButton.addEventListener('click', function () {
                    var icon = toggleButton.querySelector('i');
                    var isPassword = passwordInput.type === 'password';

                    passwordInput.type = isPassword ? 'text' : 'password';

                    if (icon) {
                        icon.classList.toggle('fa-eye', !isPassword);
                        icon.classList.toggle('fa-eye-slash', isPassword);
                    }
                });
            }
        })();
    </script>
    <script src="<?php echo $_tpl; ?>/js/scripts.js"></script>
</body>
</html>
