-- ============================================================
-- GROCERY PRE-ORDER MANAGEMENT SYSTEM — DATABASE SETUP
-- ============================================================
-- Database:     preorder (dedicated, separate from POS)
-- POS Database: grocery_pos_db (cross-referenced for employees/suppliers)
-- Prefix:       po_ (all pre-order tables)
-- Compatibility: MySQL 5.6.21 | InnoDB | utf8
-- Created:      March 3, 2026
-- ============================================================
--
-- DESIGN PRINCIPLES:
--   1. Dedicated 'preorder' database — clean separation from POS
--   2. Cross-database refs to grocery_pos_db.employees & grocery_pos_db.supplier
--   3. No modifications to existing POS tables
--   4. Application-level referential integrity (matches POS pattern)
--   5. Proper indexing on all join/filter columns
--   6. Versioned pricing (insert-only, never update)
--   7. DECIMAL for all money fields (never float/varchar)
--   8. DATETIME for timestamps, DATE for calendar dates
--   9. Soft deletes via status flags (no hard deletes)
--
-- TABLE ORDER (respects dependency chain):
--   1.  po_sections         (standalone)
--   2.  po_categories        (standalone)
--   3.  po_units             (standalone)
--   4.  po_users             (references: grocery_pos_db.employees)
--   5.  po_items             (references: po_categories, po_units, grocery_pos_db.supplier)
--   6.  po_cycles            (references: po_users)
--   7.  po_prices            (references: po_items, po_cycles, po_users)
--   8.  po_preorders         (references: po_cycles, grocery_pos_db.employees, po_users)
--   9.  po_preorder_items    (references: po_preorders, po_items, po_prices)
--   10. po_balances          (references: grocery_pos_db.employees)
--   11. po_payments          (references: po_preorders, grocery_pos_db.employees, po_users)
--   12. po_fulfillment       (references: po_preorders, po_preorder_items, po_users)
--   13. po_supplier_orders   (references: po_cycles, grocery_pos_db.supplier, po_users)
--   14. po_supplier_order_items (references: po_supplier_orders, po_items)
--   15. po_activity_log      (references: po_users)
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET NAMES utf8;

-- Create dedicated pre-order database
CREATE DATABASE IF NOT EXISTS `preorder` DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
USE `preorder`;


-- ============================================================
-- 1. po_sections — Department / Section assignments
-- ============================================================
-- The existing `employees` table has NO section column.
-- This table provides section management for the pre-order system.
-- ============================================================
DROP TABLE IF EXISTS `po_sections`;
CREATE TABLE `po_sections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `section_name` varchar(100) NOT NULL,
  `description` varchar(255) NOT NULL DEFAULT '',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=active, 0=inactive',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `date_created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_section_name` (`section_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Employee sections/departments for pre-order system';


-- ============================================================
-- 2. po_categories — Pre-order item categories
-- ============================================================
-- Separate from POS `category` table (Beverages, Consumables, etc.)
-- Pre-order categories: Meat, Fish, Vegetables, Fruits, etc.
-- ============================================================
DROP TABLE IF EXISTS `po_categories`;
CREATE TABLE `po_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_name` varchar(100) NOT NULL,
  `description` varchar(255) NOT NULL DEFAULT '',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=active, 0=inactive',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `date_created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_category_name` (`category_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Pre-order item categories (separate from POS)';


-- ============================================================
-- 3. po_units — Units of measure
-- ============================================================
-- Separate from POS `unit` table (Per Piece, Per Pack, Per Box).
-- Pre-order units include kilogram, which POS lacks.
-- ============================================================
DROP TABLE IF EXISTS `po_units`;
CREATE TABLE `po_units` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `unit_name` varchar(50) NOT NULL,
  `unit_abbr` varchar(10) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `date_created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_unit_name` (`unit_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Pre-order units of measure';


-- ============================================================
-- 4. po_users — Pre-order system user accounts
-- ============================================================
-- Standalone auth table for the pre-order system.
-- Does NOT modify existing POS `accounts` table.
--
-- For Employee type:  links to employees.id via employee_id
-- For Staff types:    can optionally link to accounts.id
-- Password: hashed with password_hash() (PHP 5.6+)
-- ============================================================
DROP TABLE IF EXISTS `po_users`;
CREATE TABLE `po_users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `user_type` varchar(20) NOT NULL COMMENT 'Employee, PreOrderAdmin, Accounting, Canteen',
  `employee_id` int(11) DEFAULT NULL COMMENT 'FK employees.id (Employee type only)',
  `emp_number` varchar(20) DEFAULT NULL COMMENT 'Employee ID string from employees.employee_id',
  `full_name` varchar(200) NOT NULL,
  `section_id` int(11) DEFAULT NULL COMMENT 'FK po_sections.id',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=active, 0=inactive',
  `last_login` datetime DEFAULT NULL,
  `date_created` datetime NOT NULL,
  `date_updated` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  KEY `idx_user_type` (`user_type`),
  KEY `idx_employee_id` (`employee_id`),
  KEY `idx_section_id` (`section_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Pre-order system user accounts (all roles)';


-- ============================================================
-- 5. po_items — Pre-order item catalog
-- ============================================================
-- Master list of items available for employee pre-ordering.
-- Links to po_categories, po_units, and existing supplier table.
-- ============================================================
DROP TABLE IF EXISTS `po_items`;
CREATE TABLE `po_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_code` varchar(20) NOT NULL COMMENT 'e.g. PO-ITEM-001',
  `item_name` varchar(200) NOT NULL,
  `category_id` int(11) NOT NULL COMMENT 'FK po_categories.id',
  `unit_id` int(11) NOT NULL COMMENT 'FK po_units.id',
  `supplier_id` int(11) DEFAULT NULL COMMENT 'FK supplier.id (existing POS table)',
  `description` varchar(255) NOT NULL DEFAULT '',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=active, 0=inactive',
  `created_by` int(11) DEFAULT NULL COMMENT 'FK po_users.id',
  `date_created` datetime NOT NULL,
  `date_updated` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_item_code` (`item_code`),
  KEY `idx_category` (`category_id`),
  KEY `idx_unit` (`unit_id`),
  KEY `idx_supplier` (`supplier_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Pre-order item catalog';


-- ============================================================
-- 6. po_cycles — Weekly ordering cycles
-- ============================================================
-- Controls the pre-order workflow timeline:
--   open → closed → supplier_ordered → received → priced → actuals_encoded → completed
--
-- Each cycle represents one week of pre-ordering.
-- Only ONE cycle can be 'open' at a time (enforced by application).
-- ============================================================
DROP TABLE IF EXISTS `po_cycles`;
CREATE TABLE `po_cycles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cycle_code` varchar(20) NOT NULL COMMENT 'e.g. WK-2026-09',
  `start_date` date NOT NULL COMMENT 'Week start (Monday)',
  `end_date` date NOT NULL COMMENT 'Week end (Friday)',
  `cutoff_date` datetime NOT NULL COMMENT 'When ordering closes',
  `pricing_deadline` datetime DEFAULT NULL COMMENT 'Deadline for admin to set prices',
  `delivery_date` date DEFAULT NULL COMMENT 'Expected supplier delivery',
  `status` varchar(20) NOT NULL DEFAULT 'open' COMMENT 'open|closed|supplier_ordered|received|priced|actuals_encoded|completed',
  `notes` varchar(255) NOT NULL DEFAULT '',
  `created_by` int(11) DEFAULT NULL COMMENT 'FK po_users.id',
  `date_created` datetime NOT NULL,
  `date_updated` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cycle_code` (`cycle_code`),
  KEY `idx_status` (`status`),
  KEY `idx_dates` (`start_date`, `end_date`),
  KEY `idx_cutoff` (`cutoff_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Weekly pre-order cycles';


-- ============================================================
-- 7. po_prices — Versioned item pricing per cycle
-- ============================================================
-- INSERT ONLY — never update price records.
-- Each row = one price for one item in one cycle.
-- Old prices remain as historical records.
-- The unique key ensures only one price per item per cycle.
-- ============================================================
DROP TABLE IF EXISTS `po_prices`;
CREATE TABLE `po_prices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) NOT NULL COMMENT 'FK po_items.id',
  `cycle_id` int(11) NOT NULL COMMENT 'FK po_cycles.id',
  `price` decimal(10,2) NOT NULL COMMENT 'Price per unit for this cycle',
  `set_by` int(11) DEFAULT NULL COMMENT 'FK po_users.id (admin who set price)',
  `date_set` datetime NOT NULL,
  `notes` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_item_cycle` (`item_id`, `cycle_id`),
  KEY `idx_cycle` (`cycle_id`),
  KEY `idx_item` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Versioned item pricing - one price per item per cycle';


-- ============================================================
-- 8. po_preorders — Pre-order headers
-- ============================================================
-- One pre-order per employee per cycle.
-- Status tracks the order through its lifecycle.
-- total_amount is calculated AFTER pricing (initially 0).
-- ============================================================
DROP TABLE IF EXISTS `po_preorders`;
CREATE TABLE `po_preorders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_code` varchar(20) NOT NULL COMMENT 'e.g. PRE-000001',
  `cycle_id` int(11) NOT NULL COMMENT 'FK po_cycles.id',
  `employee_id` int(11) NOT NULL COMMENT 'FK employees.id',
  `user_id` int(11) DEFAULT NULL COMMENT 'FK po_users.id (who placed order)',
  `status` varchar(20) NOT NULL DEFAULT 'pending_pricing' COMMENT 'pending_pricing|priced|submitted|delivered|fulfilled|closed',
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Calculated after pricing',
  `item_count` int(11) NOT NULL DEFAULT 0 COMMENT 'Number of line items',
  `notes` varchar(255) NOT NULL DEFAULT '',
  `date_created` datetime NOT NULL,
  `date_updated` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_code` (`order_code`),
  UNIQUE KEY `uk_employee_cycle` (`employee_id`, `cycle_id`),
  KEY `idx_cycle` (`cycle_id`),
  KEY `idx_employee` (`employee_id`),
  KEY `idx_status` (`status`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Pre-order headers - one per employee per cycle';


-- ============================================================
-- 9. po_preorder_items — Pre-order line items
-- ============================================================
-- Individual items within a pre-order.
-- Price fields are NULL at order time — filled after pricing.
-- price_id links to the specific po_prices record used.
-- ============================================================
DROP TABLE IF EXISTS `po_preorder_items`;
CREATE TABLE `po_preorder_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `preorder_id` int(11) NOT NULL COMMENT 'FK po_preorders.id',
  `item_id` int(11) NOT NULL COMMENT 'FK po_items.id',
  `quantity` decimal(10,2) NOT NULL COMMENT 'Quantity ordered',
  `price_id` int(11) DEFAULT NULL COMMENT 'FK po_prices.id (linked after pricing)',
  `unit_price` decimal(10,2) DEFAULT NULL COMMENT 'Snapshot of price when applied',
  `line_total` decimal(10,2) DEFAULT NULL COMMENT 'quantity * unit_price',
  `date_created` datetime NOT NULL,
  `date_updated` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_preorder` (`preorder_id`),
  KEY `idx_item` (`item_id`),
  KEY `idx_price` (`price_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Pre-order line items - qty only at order time, price after';


-- ============================================================
-- 10. po_balances — Employee pre-order billing tracker
-- ============================================================
-- Aggregated balance per employee (not per order).
-- Updated whenever payments are recorded or orders are priced.
-- Separate from POS emp_load (wallet balance).
-- ============================================================
DROP TABLE IF EXISTS `po_balances`;
CREATE TABLE `po_balances` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `employee_id` int(11) NOT NULL COMMENT 'FK employees.id',
  `total_ordered` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Sum of all priced order totals',
  `total_paid` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Sum of all payments',
  `balance` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'total_ordered - total_paid',
  `has_unpaid` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 if balance > 0',
  `last_order_date` datetime DEFAULT NULL,
  `last_payment_date` datetime DEFAULT NULL,
  `date_updated` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_employee` (`employee_id`),
  KEY `idx_unpaid` (`has_unpaid`),
  KEY `idx_balance` (`balance`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Employee pre-order billing summary';


-- ============================================================
-- 11. po_payments — Payment records
-- ============================================================
-- Every payment = one row. Linked to a specific pre-order.
-- Supports: Cash, Payroll Deduction, GCash.
-- ============================================================
DROP TABLE IF EXISTS `po_payments`;
CREATE TABLE `po_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_code` varchar(20) NOT NULL COMMENT 'e.g. PAY-000001',
  `preorder_id` int(11) NOT NULL COMMENT 'FK po_preorders.id',
  `employee_id` int(11) NOT NULL COMMENT 'FK employees.id',
  `amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) NOT NULL DEFAULT 'Cash' COMMENT 'Cash|Payroll Deduction|GCash',
  `payment_date` date NOT NULL,
  `reference_no` varchar(100) NOT NULL DEFAULT '' COMMENT 'GCash ref, payroll batch, etc.',
  `notes` varchar(255) NOT NULL DEFAULT '',
  `recorded_by` int(11) DEFAULT NULL COMMENT 'FK po_users.id',
  `date_created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_payment_code` (`payment_code`),
  KEY `idx_preorder` (`preorder_id`),
  KEY `idx_employee` (`employee_id`),
  KEY `idx_payment_date` (`payment_date`),
  KEY `idx_method` (`payment_method`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Pre-order payment records';


-- ============================================================
-- 12. po_fulfillment — Canteen release tracking
-- ============================================================
-- Tracks when items are physically released to employees.
-- Can be tracked per-order or per-item (item_id is optional).
-- ============================================================
DROP TABLE IF EXISTS `po_fulfillment`;
CREATE TABLE `po_fulfillment` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `preorder_id` int(11) NOT NULL COMMENT 'FK po_preorders.id',
  `preorder_item_id` int(11) DEFAULT NULL COMMENT 'FK po_preorder_items.id (optional, for per-item tracking)',
  `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending|released|partial',
  `released_by` int(11) DEFAULT NULL COMMENT 'FK po_users.id (canteen staff)',
  `release_date` datetime DEFAULT NULL,
  `payment_status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending|paid|debt',
  `payment_date` datetime DEFAULT NULL,
  `debt_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `notes` varchar(255) NOT NULL DEFAULT '',
  `date_created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_preorder` (`preorder_id`),
  KEY `idx_preorder_item` (`preorder_item_id`),
  KEY `idx_status` (`status`),
  KEY `idx_payment_status` (`payment_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Canteen fulfillment/release tracking';


-- ============================================================
-- 13. po_supplier_orders — Consolidated supplier orders
-- ============================================================
-- Generated by accounting from aggregated demand per cycle.
-- One order per supplier per cycle.
-- ============================================================
DROP TABLE IF EXISTS `po_supplier_orders`;
CREATE TABLE `po_supplier_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_code` varchar(20) NOT NULL COMMENT 'e.g. SO-000001',
  `cycle_id` int(11) NOT NULL COMMENT 'FK po_cycles.id',
  `supplier_id` int(11) NOT NULL COMMENT 'FK supplier.id (existing POS table)',
  `status` varchar(20) NOT NULL DEFAULT 'draft' COMMENT 'draft|submitted|received|cancelled',
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `generated_by` int(11) DEFAULT NULL COMMENT 'FK po_users.id',
  `date_created` datetime NOT NULL,
  `date_submitted` datetime DEFAULT NULL,
  `date_received` datetime DEFAULT NULL,
  `notes` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_code` (`order_code`),
  UNIQUE KEY `uk_cycle_supplier` (`cycle_id`, `supplier_id`),
  KEY `idx_cycle` (`cycle_id`),
  KEY `idx_supplier` (`supplier_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Consolidated supplier orders per cycle';


-- ============================================================
-- 14. po_supplier_order_items — Supplier order line items
-- ============================================================
DROP TABLE IF EXISTS `po_supplier_order_items`;
CREATE TABLE `po_supplier_order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `supplier_order_id` int(11) NOT NULL COMMENT 'FK po_supplier_orders.id',
  `item_id` int(11) NOT NULL COMMENT 'FK po_items.id',
  `total_quantity` decimal(10,2) NOT NULL COMMENT 'Aggregated qty from all employee orders',
  `unit_price` decimal(10,2) DEFAULT NULL COMMENT 'From po_prices for current cycle',
  `line_total` decimal(10,2) DEFAULT NULL COMMENT 'total_quantity * unit_price',
  `ordered_by_count` int(11) NOT NULL DEFAULT 0 COMMENT 'Number of employees who ordered this item',
  `date_created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_supplier_order` (`supplier_order_id`),
  KEY `idx_item` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Supplier order line items (aggregated demand)';


-- ============================================================
-- 15. po_activity_log — Pre-order audit trail
-- ============================================================
DROP TABLE IF EXISTS `po_activity_log`;
CREATE TABLE `po_activity_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL COMMENT 'FK po_users.id',
  `username` varchar(100) NOT NULL,
  `action` varchar(100) NOT NULL COMMENT 'Create|Update|Delete|Login|Price Set|Release|Payment',
  `module` varchar(50) NOT NULL COMMENT 'preorder|pricing|cycle|fulfillment|payment|supplier|item|user',
  `description` varchar(500) NOT NULL,
  `reference_id` int(11) DEFAULT NULL COMMENT 'ID of affected record',
  `reference_type` varchar(50) DEFAULT NULL COMMENT 'preorder|cycle|item|payment|fulfillment',
  `ip_address` varchar(45) DEFAULT NULL,
  `before_data` text DEFAULT NULL COMMENT 'Structured JSON of pre-change values',
  `after_data` text DEFAULT NULL COMMENT 'Structured JSON of post-change values',
  `context_data` text DEFAULT NULL COMMENT 'Structured JSON metadata context',
  `date_logged` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_action` (`action`),
  KEY `idx_module` (`module`),
  KEY `idx_date` (`date_logged`),
  KEY `idx_reference` (`reference_type`, `reference_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Pre-order system audit trail';


-- ============================================================
-- SEED DATA
-- ============================================================

-- Sections (Burlington factory departments)
INSERT INTO `po_sections` (`section_name`, `description`, `status`, `sort_order`, `date_created`) VALUES
('Sewing A', 'Sewing Department - Line A', 1, 1, NOW()),
('Sewing B', 'Sewing Department - Line B', 1, 2, NOW()),
('Cutting', 'Cutting Department', 1, 3, NOW()),
('Quality', 'Quality Control Department', 1, 4, NOW()),
('Pressing', 'Pressing / Ironing Department', 1, 5, NOW()),
('Warehouse', 'Warehouse / Logistics', 1, 6, NOW()),
('Maintenance', 'Maintenance Department', 1, 7, NOW()),
('Office', 'Office / Admin Staff', 1, 8, NOW());

-- Categories (Pre-order specific)
INSERT INTO `po_categories` (`category_name`, `description`, `status`, `sort_order`, `date_created`) VALUES
('Meat', 'Pork, Beef, Chicken, and other meats', 1, 1, NOW()),
('Fish', 'Fresh fish and seafood', 1, 2, NOW()),
('Vegetables', 'Fresh vegetables', 1, 3, NOW()),
('Fruits', 'Fresh fruits', 1, 4, NOW()),
('Dry Goods', 'Rice, noodles, cooking oil, etc.', 1, 5, NOW()),
('Canned Goods', 'Canned meat, fish, vegetables', 1, 6, NOW()),
('Beverages', 'Drinks, water, juice', 1, 7, NOW()),
('Others', 'Eggs, condiments, miscellaneous', 1, 8, NOW());

-- Units of measure
INSERT INTO `po_units` (`unit_name`, `unit_abbr`, `status`, `date_created`) VALUES
('Kilogram', 'kg', 1, NOW()),
('Piece', 'pcs', 1, NOW()),
('Pack', 'pack', 1, NOW()),
('Bundle', 'bundle', 1, NOW()),
('Can', 'can', 1, NOW()),
('Bottle', 'bottle', 1, NOW()),
('Liter', 'L', 1, NOW()),
('Dozen', 'doz', 1, NOW());

-- Default staff accounts (password: 'preorder123' hashed with password_hash)
-- NOTE: These use password_hash('preorder123', PASSWORD_DEFAULT) output.
-- If running on a different system, regenerate hashes using the PHP setup script.
-- Plaintext for initial setup only — change immediately after first login.
INSERT INTO `po_users` (`username`, `password`, `user_type`, `employee_id`, `emp_number`, `full_name`, `section_id`, `status`, `date_created`) VALUES
('po_admin', '$2y$10$placeholder_hash_replace_via_php_setup_script', 'PreOrderAdmin', NULL, NULL, 'Pre-Order Admin', NULL, 1, NOW()),
('po_accounting', '$2y$10$placeholder_hash_replace_via_php_setup_script', 'Accounting', NULL, NULL, 'Accounting Staff', NULL, 1, NOW()),
('po_canteen', '$2y$10$placeholder_hash_replace_via_php_setup_script', 'Canteen', NULL, NULL, 'Canteen Staff', NULL, 1, NOW());

-- Sample pre-order items (linked to seed categories, units, and existing suppliers)
-- Category IDs: 1=Meat, 2=Fish, 3=Vegetables, 4=Fruits, 5=Dry Goods
-- Unit IDs: 1=kg, 2=pcs, 3=pack
-- Supplier IDs from existing POS: 46=MEAT BOY, 55=BURLINGTON CANTEEN, 12=SUYSING GROCERY
INSERT INTO `po_items` (`item_code`, `item_name`, `category_id`, `unit_id`, `supplier_id`, `description`, `status`, `created_by`, `date_created`) VALUES
('PO-ITEM-001', 'Kasim (Pork Shoulder)', 1, 1, 46, 'Fresh pork kasim', 1, 1, NOW()),
('PO-ITEM-002', 'Liempo (Pork Belly)', 1, 1, 46, 'Fresh pork belly', 1, 1, NOW()),
('PO-ITEM-003', 'Chicken (Whole)', 1, 1, 46, 'Whole chicken, dressed', 1, 1, NOW()),
('PO-ITEM-004', 'Pork Chop', 1, 1, 46, 'Center-cut pork chop', 1, 1, NOW()),
('PO-ITEM-005', 'Ground Pork', 1, 1, 46, 'Fresh ground pork', 1, 1, NOW()),
('PO-ITEM-006', 'Tilapia', 2, 1, 55, 'Fresh tilapia', 1, 1, NOW()),
('PO-ITEM-007', 'Bangus (Milkfish)', 2, 1, 55, 'Fresh bangus', 1, 1, NOW()),
('PO-ITEM-008', 'Galunggong', 2, 1, 55, 'Fresh round scad', 1, 1, NOW()),
('PO-ITEM-009', 'Sitaw (String Beans)', 3, 1, 12, 'Fresh string beans', 1, 1, NOW()),
('PO-ITEM-010', 'Kangkong (Water Spinach)', 3, 1, 12, 'Fresh kangkong', 1, 1, NOW()),
('PO-ITEM-011', 'Pechay', 3, 1, 12, 'Fresh pechay', 1, 1, NOW()),
('PO-ITEM-012', 'Ampalaya (Bitter Gourd)', 3, 1, 12, 'Fresh ampalaya', 1, 1, NOW()),
('PO-ITEM-013', 'Talong (Eggplant)', 3, 1, 12, 'Fresh eggplant', 1, 1, NOW()),
('PO-ITEM-014', 'Kamatis (Tomato)', 3, 1, 12, 'Fresh tomatoes', 1, 1, NOW()),
('PO-ITEM-015', 'Sibuyas (Onion)', 3, 1, 12, 'Fresh onions', 1, 1, NOW()),
('PO-ITEM-016', 'Bawang (Garlic)', 3, 1, 12, 'Fresh garlic bulbs', 1, 1, NOW()),
('PO-ITEM-017', 'Banana (Lakatan)', 4, 1, 12, 'Fresh lakatan bananas', 1, 1, NOW()),
('PO-ITEM-018', 'Papaya', 4, 1, 12, 'Fresh papaya', 1, 1, NOW()),
('PO-ITEM-019', 'Calamansi', 4, 1, 12, 'Fresh calamansi', 1, 1, NOW()),
('PO-ITEM-020', 'Rice (5kg)', 5, 3, 12, 'Premium white rice, 5kg pack', 1, 1, NOW()),
('PO-ITEM-021', 'Cooking Oil (1L)', 5, 7, 12, 'Vegetable cooking oil, 1 liter', 1, 1, NOW()),
('PO-ITEM-022', 'Egg (per tray)', 8, 2, 55, 'Chicken eggs, tray of 30', 1, 1, NOW()),
('PO-ITEM-023', 'Sardines (Mega 155g)', 6, 5, 12, 'Mega sardines in tomato sauce', 1, 1, NOW()),
('PO-ITEM-024', 'Corned Beef (CDO 150g)', 6, 5, 12, 'CDO corned beef', 1, 1, NOW());


-- ============================================================
-- VERIFICATION QUERIES (run after setup to confirm)
-- ============================================================
-- SELECT 'po_sections' AS tbl, COUNT(*) AS cnt FROM po_sections
-- UNION ALL SELECT 'po_categories', COUNT(*) FROM po_categories
-- UNION ALL SELECT 'po_units', COUNT(*) FROM po_units
-- UNION ALL SELECT 'po_users', COUNT(*) FROM po_users
-- UNION ALL SELECT 'po_items', COUNT(*) FROM po_items
-- UNION ALL SELECT 'po_cycles', COUNT(*) FROM po_cycles
-- UNION ALL SELECT 'po_prices', COUNT(*) FROM po_prices
-- UNION ALL SELECT 'po_preorders', COUNT(*) FROM po_preorders
-- UNION ALL SELECT 'po_preorder_items', COUNT(*) FROM po_preorder_items
-- UNION ALL SELECT 'po_balances', COUNT(*) FROM po_balances
-- UNION ALL SELECT 'po_payments', COUNT(*) FROM po_payments
-- UNION ALL SELECT 'po_fulfillment', COUNT(*) FROM po_fulfillment
-- UNION ALL SELECT 'po_supplier_orders', COUNT(*) FROM po_supplier_orders
-- UNION ALL SELECT 'po_supplier_order_items', COUNT(*) FROM po_supplier_order_items
-- UNION ALL SELECT 'po_activity_log', COUNT(*) FROM po_activity_log;
