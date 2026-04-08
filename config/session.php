<?php
/**
 * session.php — Session initialization + authentication check
 * PHP 5.6.3 Compatible
 *
 * Include this at the top of every protected page.
 * It starts the session, loads constants, and provides session helpers.
 *
 * Usage:
 *   require_once dirname(__FILE__) . '/../config/session.php';
 */

// ============================================================
// SESSION CONFIGURATION
// ============================================================
if (session_status() === PHP_SESSION_NONE) {
    // Session security settings
    ini_set('session.cookie_httponly', 1);    // Prevent JS access to session cookie
    ini_set('session.use_only_cookies', 1);   // Disable session IDs in URLs
    ini_set('session.cookie_lifetime', 0);    // Session cookie expires on browser close
    ini_set('session.gc_maxlifetime', 7200);  // 2 hours server-side lifetime

    session_name('PO_SESSION');
    session_start();
}

// ============================================================
// LOAD DEPENDENCIES
// ============================================================
if (!defined('BASE_URL')) {
    require_once dirname(__FILE__) . '/constants.php';
}

// ============================================================
// SESSION HELPER FUNCTIONS
// ============================================================

/**
 * Check if user is currently logged in.
 *
 * @return bool
 */
function is_logged_in() {
    return isset($_SESSION['po_user_id']) && !empty($_SESSION['po_user_id']);
}

/**
 * Get the current logged-in user's ID.
 *
 * @return int|null
 */
function get_current_user_id() {
    return isset($_SESSION['po_user_id']) ? (int)$_SESSION['po_user_id'] : null;
}

/**
 * Get the current user's role/type.
 *
 * @return string|null
 */
function get_current_user_type() {
    return isset($_SESSION['po_user_type']) ? $_SESSION['po_user_type'] : null;
}

/**
 * Get the current user's display name.
 *
 * @return string
 */
function get_current_user_name() {
    return isset($_SESSION['po_full_name']) ? $_SESSION['po_full_name'] : 'Unknown User';
}

/**
 * Get the current user's username.
 *
 * @return string|null
 */
function get_current_username() {
    return isset($_SESSION['po_username']) ? $_SESSION['po_username'] : null;
}

/**
 * Get the current user's employee_id (for Employee type users).
 *
 * @return int|null
 */
function get_current_employee_id() {
    return isset($_SESSION['po_employee_id']) ? (int)$_SESSION['po_employee_id'] : null;
}

/**
 * Set session data after successful login.
 *
 * @param array $user  User data from po_users table
 */
function set_login_session($user) {
    $_SESSION['po_user_id']     = (int)$user['id'];
    $_SESSION['po_username']    = $user['username'];
    $_SESSION['po_user_type']   = $user['user_type'];
    $_SESSION['po_full_name']   = $user['full_name'];
    $_SESSION['po_employee_id'] = isset($user['employee_id']) ? $user['employee_id'] : null;
    $_SESSION['po_section_id']  = isset($user['section_id']) ? $user['section_id'] : null;
    $_SESSION['po_login_time']  = date('Y-m-d H:i:s');

    // Regenerate session ID to prevent fixation
    session_regenerate_id(true);
}

/**
 * Destroy the current session (logout).
 */
function destroy_session() {
    $_SESSION = array();

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Require login — redirect to login page if not authenticated.
 */
function require_login() {
    if (!is_logged_in()) {
        header('Location: ' . BASE_URL . '/login.php?msg=login_required');
        exit;
    }
}

/**
 * Set a flash message to display on the next page load.
 *
 * @param string $type     Message type (success, error, warning, info)
 * @param string $message  Message text
 */
function set_flash($type, $message) {
    if (!isset($_SESSION['po_flash'])) {
        $_SESSION['po_flash'] = array();
    }
    $_SESSION['po_flash'][] = array('type' => $type, 'message' => $message);
}

/**
 * Get and clear all flash messages.
 *
 * @return array  Array of flash message arrays with 'type' and 'message' keys
 */
function get_flash_messages() {
    $messages = isset($_SESSION['po_flash']) ? $_SESSION['po_flash'] : array();
    unset($_SESSION['po_flash']);
    return $messages;
}

/**
 * Render flash messages as Bootstrap alerts.
 *
 * @return string  HTML for flash message alerts
 */
function render_flash_messages() {
    $messages = get_flash_messages();
    $html = '';
    foreach ($messages as $msg) {
        $type_class = 'alert-info';
        switch ($msg['type']) {
            case 'success': $type_class = 'alert-success'; break;
            case 'error':   $type_class = 'alert-danger';  break;
            case 'warning': $type_class = 'alert-warning'; break;
            case 'info':    $type_class = 'alert-info';    break;
        }
        $html .= '<div class="alert ' . $type_class . ' alert-dismissible fade show" role="alert">';
        $html .= htmlspecialchars($msg['message']);
        $html .= '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        $html .= '</div>';
    }
    return $html;
}

// ============================================================
// CSRF TOKEN HELPERS
// ============================================================

/**
 * Generate (or retrieve) the session CSRF token.
 * PHP 5.6 compatible — uses openssl_random_pseudo_bytes with mt_rand fallback.
 *
 * @return string  Token as hex string
 */
function generate_csrf_token() {
    if (!isset($_SESSION['_csrf_token']) || empty($_SESSION['_csrf_token'])) {
        if (function_exists('openssl_random_pseudo_bytes')) {
            $_SESSION['_csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32));
        } else {
            $_SESSION['_csrf_token'] = sha1(uniqid(mt_rand(), true) . session_id());
        }
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Validate a CSRF token submitted with a form.
 * Uses hash_equals for timing-safe comparison (PHP 5.6+).
 *
 * @param string $token  Token from POST data
 * @return bool
 */
function validate_csrf_token($token) {
    if (!isset($_SESSION['_csrf_token']) || empty($_SESSION['_csrf_token'])) {
        return false;
    }
    return is_string($token) && hash_equals($_SESSION['_csrf_token'], $token);
}

/**
 * Output a hidden CSRF token input field for use inside HTML forms.
 *
 * @return string  HTML <input> element as string
 */
function csrf_token_field() {
    return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Regenerate the CSRF token (call after login or privilege change).
 */
function regenerate_csrf_token() {
    if (function_exists('openssl_random_pseudo_bytes')) {
        $_SESSION['_csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32));
    } else {
        $_SESSION['_csrf_token'] = sha1(uniqid(mt_rand(), true) . session_id());
    }
}
