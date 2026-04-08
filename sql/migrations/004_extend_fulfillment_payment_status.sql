-- ============================================================
-- Migration 004: Extend fulfillment with payment/debt fields
-- ============================================================
-- Safety goals:
--   1) Additive only
--   2) Backward compatible defaults
--   3) No destructive changes to existing preorder/pricing/supplier flows
--
-- Run against `preorder` database.
-- ============================================================

USE `preorder`;

-- 1) Add payment/debt tracking fields to fulfillment
ALTER TABLE `po_fulfillment`
    ADD COLUMN `payment_status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending|paid|debt' AFTER `release_date`,
    ADD COLUMN `payment_date` datetime DEFAULT NULL AFTER `payment_status`,
    ADD COLUMN `debt_amount` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `payment_date`;

-- 2) Backfill initial values for existing records
-- Existing released records are treated as claimed-unpaid until explicitly marked paid/debt.
UPDATE `po_fulfillment`
SET `payment_status` = 'pending',
    `payment_date` = NULL,
    `debt_amount` = 0.00
WHERE `payment_status` IS NULL
   OR `payment_status` NOT IN ('pending', 'paid', 'debt');

-- 3) Optional backfill for known unpaid debt records
UPDATE `po_fulfillment` f
JOIN `po_employee_debt_ledger` dl
  ON dl.preorder_id = f.preorder_id
 AND dl.status IN ('unpaid', 'partial')
SET f.payment_status = 'debt',
    f.debt_amount = dl.debt_amount,
    f.payment_date = NULL
WHERE f.status = 'released';

-- Helpful index for fulfillment dashboard filters
ALTER TABLE `po_fulfillment`
    ADD KEY `idx_payment_status` (`payment_status`);

-- Rollback guide (manual, run only if absolutely required):
-- ALTER TABLE po_fulfillment DROP KEY idx_payment_status;
-- ALTER TABLE po_fulfillment DROP COLUMN debt_amount, DROP COLUMN payment_date, DROP COLUMN payment_status;
