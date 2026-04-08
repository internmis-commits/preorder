<?php
/**
 * functions.php  Loader for modular function files
 * PHP 5.6.3 Compatible
 *
 * This file loads all business-logic functions from the includes/fn/ directory.
 * Functions are split into domain-specific modules for maintainability.
 *
 * Dependencies: config/database.php, config/constants.php
 *
 * Modules:
 *   fn/code_generators.php     Auto-sequential code generation
 *   fn/cycle_functions.php     Weekly ordering cycle CRUD
 *   fn/item_functions.php      Catalog item management
 *   fn/employee_functions.php  Employee/user lookup
 *   fn/price_functions.php     Item pricing per cycle
 *   fn/preorder_functions.php  Pre-order CRUD and status
 *   fn/balance_functions.php   Employee balance tracking
 *   fn/accounting_functions.php  Summaries, billing, payments, supplier orders
 *   fn/canteen_functions.php   Order release and fulfillment
 *   fn/helpers.php             Activity log, counters, formatting, badges
 */

$fn_dir = dirname(__FILE__) . '/fn/';

require_once $fn_dir . 'code_generators.php';
require_once $fn_dir . 'workflow_rules.php';
require_once $fn_dir . 'cycle_functions.php';
require_once $fn_dir . 'item_functions.php';
require_once $fn_dir . 'employee_functions.php';
require_once $fn_dir . 'price_functions.php';
require_once $fn_dir . 'preorder_functions.php';
require_once $fn_dir . 'balance_functions.php';
require_once $fn_dir . 'accounting_functions.php';
require_once $fn_dir . 'canteen_functions.php';
require_once $fn_dir . 'delivery_functions.php';
require_once $fn_dir . 'debt_functions.php';
require_once $fn_dir . 'monitoring_functions.php';
require_once $fn_dir . 'helpers.php';

