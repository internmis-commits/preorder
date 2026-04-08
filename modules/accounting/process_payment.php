<?php
/**
 * Process Payment — Record employee payment
 * Receives POST from payments/list.php
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../config/session.php';
require_once dirname(__FILE__) . '/../../config/database.php';
require_once dirname(__FILE__) . '/../../includes/auth_check.php';
require_once dirname(__FILE__) . '/../../includes/functions.php';
require_accounting_or_canteen();

$redirect = 'payments/list.php';

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

// CSRF validation
$csrf_token = isset($_POST['_csrf_token']) ? $_POST['_csrf_token'] : '';
if (!validate_csrf_token($csrf_token)) {
    set_flash('error', 'Invalid request token. Please try again.');
    header('Location: ' . $redirect);
    exit;
}

$cycle_id       = isset($_POST['cycle_id']) ? (int)$_POST['cycle_id'] : 0;
$preorder_id    = isset($_POST['preorder_id']) ? (int)$_POST['preorder_id'] : 0;
$amount         = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;
$payment_method = isset($_POST['payment_method']) ? trim($_POST['payment_method']) : '';
$payment_date   = isset($_POST['payment_date']) ? trim($_POST['payment_date']) : date('Y-m-d');
$reference_no   = isset($_POST['reference_no']) ? trim($_POST['reference_no']) : '';
$notes          = isset($_POST['notes']) ? trim($_POST['notes']) : '';
$user_id        = get_current_user_id();

$redirect_with_cycle = $redirect . '?cycle_id=' . $cycle_id;

// --- Validate ---
if ($preorder_id <= 0) {
    set_flash('error', 'Please select an employee.');
    header('Location: ' . $redirect_with_cycle);
    exit;
}

if ($amount <= 0) {
    set_flash('error', 'Payment amount must be greater than zero.');
    header('Location: ' . $redirect_with_cycle);
    exit;
}

if ($amount > 999999) {
    set_flash('error', 'Payment amount is unreasonably large. Please verify.');
    header('Location: ' . $redirect_with_cycle);
    exit;
}

if (empty($payment_method)) {
    set_flash('error', 'Please select a payment method.');
    header('Location: ' . $redirect_with_cycle);
    exit;
}

// Validate payment method against allowed values
$allowed_methods = array('Cash', 'Payroll Deduction', 'GCash');
if (!in_array($payment_method, $allowed_methods)) {
    set_flash('error', 'Invalid payment method selected.');
    header('Location: ' . $redirect_with_cycle);
    exit;
}

// Validate payment date format
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payment_date) || strtotime($payment_date) === false) {
    set_flash('error', 'Invalid payment date format.');
    header('Location: ' . $redirect_with_cycle);
    exit;
}

// Get preorder to retrieve employee_id
$preorder = get_preorder_detail($conn, $preorder_id);
if (!$preorder) {
    set_flash('error', 'Pre-order not found.');
    header('Location: ' . $redirect_with_cycle);
    exit;
}

$payment_guard = can_process_payment($conn, $preorder_id, $amount);
if (!$payment_guard['success']) {
    set_flash('error', $payment_guard['message']);
    header('Location: ' . $redirect_with_cycle);
    exit;
}

// FULL PAYMENT ONLY — override posted amount with actual outstanding balance.
// This ensures no partial payments are possible regardless of what the form sends.
$total_owed = (float)$preorder['total_amount'];
$paid_sql = "SELECT COALESCE(SUM(amount), 0) AS total_paid FROM po_payments WHERE preorder_id = ?";
$paid_stmt = db_prepare_execute($conn, $paid_sql, 'i', array($preorder_id));
$paid_row = $paid_stmt ? db_fetch_one($paid_stmt) : null;
if ($paid_stmt) { mysqli_stmt_close($paid_stmt); }
$already_paid = $paid_row ? (float)$paid_row['total_paid'] : 0;
$balance = round($total_owed - $already_paid, 2);

// Enforce: pay exactly the full remaining balance
$amount = $balance;

if ($amount <= 0.005) {
    set_flash('error', 'This order has no outstanding balance.');
    header('Location: ' . $redirect_with_cycle);
    exit;
}

$data = array(
    'preorder_id'    => $preorder_id,
    'employee_id'    => (int)$preorder['employee_id'],
    'amount'         => $amount,
    'payment_method' => $payment_method,
    'payment_date'   => $payment_date,
    'reference_no'   => $reference_no,
    'notes'          => $notes,
    'recorded_by'    => $user_id
);

$result = record_payment($conn, $data);

if ($result['success']) {
    set_flash('success', $result['message']);
    $balance_after = $balance - $amount;
    $normalized_after = ($balance_after > 0 ? $balance_after : 0);
    $balance_delta = (float)$normalized_after - (float)$balance;
    log_activity($conn, $user_id, get_current_user_name(), 'Payment Recorded', 'payment',
        'Payment recorded for order ' . audit_format_value($preorder['order_code']) . "\n"
        . 'Employee: ' . audit_format_value($preorder['employee_name']) . "\n"
        . 'Payment Code: ' . audit_format_value($result['payment_code']) . "\n"
        . 'Method: ' . audit_format_value($payment_method) . "\n"
        . 'Amount: ' . audit_format_number($amount, 2) . "\n"
        . 'Outstanding Balance: ' . audit_format_number($balance, 2) . ' -> ' . audit_format_number($normalized_after, 2)
        . ' | ' . audit_format_number($balance_delta, 2),
        $preorder_id, 'po_payments',
        array('outstanding_balance' => $balance),
        array('outstanding_balance' => $normalized_after),
        array('payment_code' => $result['payment_code'], 'amount' => $amount, 'method' => $payment_method));
} else {
    set_flash('error', $result['message']);
}

header('Location: ' . $redirect_with_cycle);
exit;
