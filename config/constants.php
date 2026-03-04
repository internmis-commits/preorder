<?php
/**
 * constants.php — System constants for Grocery Pre-Order Management System
 * PHP 5.6.3 Compatible
 *
 * Central configuration: roles, statuses, labels, payment methods,
 * fulfillment statuses, and system info.
 */

// ============================================================
// BASE PATH (used by includes for asset references)
// ============================================================
define('BASE_URL', '/pre-order');

// ============================================================
// USER ROLES
// ============================================================
define('ROLE_EMPLOYEE', 'Employee');
define('ROLE_ADMIN', 'PreOrderAdmin');
define('ROLE_ACCOUNTING', 'Accounting');
define('ROLE_CANTEEN', 'Canteen');

// All valid roles (used for validation)
$VALID_ROLES = array(ROLE_EMPLOYEE, ROLE_ADMIN, ROLE_ACCOUNTING, ROLE_CANTEEN);

// ============================================================
// ORDER STATUSES
// ============================================================
define('STATUS_PENDING_PRICING', 'pending_pricing');
define('STATUS_PRICED', 'priced');
define('STATUS_SUBMITTED', 'submitted');
define('STATUS_DELIVERED', 'delivered');
define('STATUS_FULFILLED', 'fulfilled');
define('STATUS_UNPAID', 'unpaid');
define('STATUS_CLOSED', 'closed');

// ============================================================
// CYCLE STATUSES
// ============================================================
define('CYCLE_OPEN', 'open');
define('CYCLE_CLOSED', 'closed');
define('CYCLE_PRICING', 'pricing');
define('CYCLE_PRICED', 'priced');
define('CYCLE_SUBMITTED', 'submitted');
define('CYCLE_DELIVERED', 'delivered');
define('CYCLE_COMPLETED', 'completed');

// ============================================================
// SUPPLIER ORDER STATUSES
// ============================================================
define('SO_DRAFT', 'draft');
define('SO_SUBMITTED', 'submitted');
define('SO_RECEIVED', 'received');
define('SO_CANCELLED', 'cancelled');

// ============================================================
// FULFILLMENT STATUSES
// ============================================================
define('FULFILL_PENDING', 'pending');
define('FULFILL_RELEASED', 'released');
define('FULFILL_PARTIAL', 'partial');

// ============================================================
// PAYMENT METHODS
// ============================================================
define('PAY_CASH', 'Cash');
define('PAY_PAYROLL', 'Payroll Deduction');
define('PAY_GCASH', 'GCash');

$PAYMENT_METHODS = array(PAY_CASH, PAY_PAYROLL, PAY_GCASH);

// ============================================================
// STATUS LABELS (for UI badges)
// ============================================================
$STATUS_LABELS = array(
    'pending_pricing' => array('label' => 'Pending Pricing', 'class' => 'bg-warning text-dark'),
    'priced'          => array('label' => 'Priced',          'class' => 'bg-info text-white'),
    'submitted'       => array('label' => 'Submitted',       'class' => 'bg-primary'),
    'delivered'       => array('label' => 'Delivered',        'class' => 'bg-primary'),
    'fulfilled'       => array('label' => 'Fulfilled',        'class' => 'bg-success'),
    'unpaid'          => array('label' => 'Unpaid',           'class' => 'bg-danger'),
    'closed'          => array('label' => 'Closed',           'class' => 'bg-secondary')
);

$CYCLE_LABELS = array(
    'open'      => array('label' => 'Open',      'class' => 'bg-success'),
    'closed'    => array('label' => 'Closed',     'class' => 'bg-secondary'),
    'pricing'   => array('label' => 'Pricing',    'class' => 'bg-warning text-dark'),
    'priced'    => array('label' => 'Priced',     'class' => 'bg-info text-white'),
    'submitted' => array('label' => 'Submitted',  'class' => 'bg-primary'),
    'delivered' => array('label' => 'Delivered',   'class' => 'bg-primary'),
    'completed' => array('label' => 'Completed',   'class' => 'bg-secondary')
);

$SO_LABELS = array(
    'draft'     => array('label' => 'Draft',     'class' => 'bg-secondary'),
    'submitted' => array('label' => 'Submitted', 'class' => 'bg-primary'),
    'received'  => array('label' => 'Received',  'class' => 'bg-success'),
    'cancelled' => array('label' => 'Cancelled', 'class' => 'bg-danger')
);

$FULFILL_LABELS = array(
    'pending'  => array('label' => 'Pending',  'class' => 'bg-warning text-dark'),
    'released' => array('label' => 'Released', 'class' => 'bg-success'),
    'partial'  => array('label' => 'Partial',  'class' => 'bg-info text-white')
);

// ============================================================
// SYSTEM INFO
// ============================================================
define('SYSTEM_NAME', 'Burlington Pre-Order');
define('SYSTEM_VERSION', '1.0');
define('COMPANY_NAME', 'Burlington Industries');
