-- ============================================================
-- Migration 002: Add markup and delivery-actual support (additive)
-- ============================================================
-- Safety goals:
--   1) No destructive changes
--   2) Backward compatible defaults
--   3) Existing code keeps working until rollout code is enabled
--
-- Run against `preorder` database.
-- ============================================================

USE `preorder`;

-- 1) Add markup/SRP fields to po_prices (nullable during transition)
ALTER TABLE `po_prices`
	ADD COLUMN `supplier_price` decimal(10,2) NULL AFTER `cycle_id`,
	ADD COLUMN `markup` decimal(10,2) NULL AFTER `supplier_price`,
	ADD COLUMN `srp` decimal(10,2) NULL AFTER `markup`;

-- Optional one-time backfill for existing rows
UPDATE `po_prices`
SET `supplier_price` = `price`,
		`markup` = 0.00,
		`srp` = `price`
WHERE `supplier_price` IS NULL OR `srp` IS NULL;

-- 2) Add actual delivery quantity support to preorder line items
ALTER TABLE `po_preorder_items`
	ADD COLUMN `actual_quantity` decimal(10,2) NULL AFTER `quantity`,
	ADD COLUMN `actual_line_total` decimal(10,2) NULL AFTER `line_total`,
	ADD COLUMN `is_delivery_final` tinyint(1) NOT NULL DEFAULT 0 AFTER `actual_line_total`;

-- Optional baseline backfill
UPDATE `po_preorder_items`
SET `actual_quantity` = `quantity`
WHERE `actual_quantity` IS NULL;

-- 3) Add debt ledger for auditable payable events (separate from po_balances aggregate)
CREATE TABLE IF NOT EXISTS `po_employee_debt_ledger` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`preorder_id` int(11) NOT NULL,
	`employee_id` int(11) NOT NULL,
	`cycle_id` int(11) NOT NULL,
	`debt_amount` decimal(10,2) NOT NULL,
	`status` varchar(20) NOT NULL DEFAULT 'unpaid' COMMENT 'unpaid|partial|paid',
	`notes` varchar(255) NOT NULL DEFAULT '',
	`created_by` int(11) DEFAULT NULL,
	`date_created` datetime NOT NULL,
	`date_updated` datetime DEFAULT NULL,
	PRIMARY KEY (`id`),
	KEY `idx_preorder` (`preorder_id`),
	KEY `idx_employee` (`employee_id`),
	KEY `idx_cycle` (`cycle_id`),
	KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Per-order debt ledger entries';

-- Rollback guide (manual, run only if absolutely required):
-- ALTER TABLE po_prices DROP COLUMN srp, DROP COLUMN markup, DROP COLUMN supplier_price;
-- ALTER TABLE po_preorder_items DROP COLUMN is_delivery_final, DROP COLUMN actual_line_total, DROP COLUMN actual_quantity;
-- DROP TABLE IF EXISTS po_employee_debt_ledger;
