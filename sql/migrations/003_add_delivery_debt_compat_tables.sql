-- ============================================================
-- Migration 003: Add compatibility tables for deliveries/debts
-- ============================================================
-- Safety goals:
--   1) Additive only (no drops/renames)
--   2) Backward compatible with existing po_preorder_items actual_* columns
--   3) Backward compatible with existing po_employee_debt_ledger table
--
-- Run against `preorder` database.
-- ============================================================

USE `preorder`;

-- 1) Delivery records table (line-level, keeps ordered vs actual quantity)
CREATE TABLE IF NOT EXISTS `po_deliveries` (
  `delivery_id` int(11) NOT NULL AUTO_INCREMENT,
  `preorder_id` int(11) NOT NULL,
  `order_item_id` int(11) NOT NULL,
  `ordered_quantity` decimal(10,2) NOT NULL,
  `actual_quantity` decimal(10,2) NOT NULL,
  `delivery_status` varchar(20) NOT NULL DEFAULT 'recorded' COMMENT 'recorded|finalized',
  `delivery_date` datetime NOT NULL,
  `date_created` datetime NOT NULL,
  `date_updated` datetime DEFAULT NULL,
  PRIMARY KEY (`delivery_id`),
  UNIQUE KEY `uk_order_item` (`order_item_id`),
  KEY `idx_preorder` (`preorder_id`),
  KEY `idx_status` (`delivery_status`),
  KEY `idx_delivery_date` (`delivery_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Compatibility table for delivery records';

-- 2) Employee debt records table (order-level debt state)
CREATE TABLE IF NOT EXISTS `po_employee_debts` (
  `debt_id` int(11) NOT NULL AUTO_INCREMENT,
  `employee_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'UNPAID' COMMENT 'UNPAID|PARTIAL|PAID',
  `created_at` datetime NOT NULL,
  `paid_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`debt_id`),
  UNIQUE KEY `uk_order_id` (`order_id`),
  KEY `idx_employee` (`employee_id`),
  KEY `idx_status` (`status`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Compatibility table for employee debt records';

-- 3) One-time backfill from existing source tables
INSERT INTO `po_deliveries` (
  preorder_id, order_item_id, ordered_quantity, actual_quantity, delivery_status,
  delivery_date, date_created, date_updated
)
SELECT poi.preorder_id,
       poi.id AS order_item_id,
       poi.quantity AS ordered_quantity,
       COALESCE(poi.actual_quantity, poi.quantity) AS actual_quantity,
       CASE WHEN poi.is_delivery_final = 1 THEN 'finalized' ELSE 'recorded' END AS delivery_status,
       COALESCE(po.date_updated, po.date_created) AS delivery_date,
       NOW() AS date_created,
       NOW() AS date_updated
FROM po_preorder_items poi
JOIN po_preorders po ON po.id = poi.preorder_id
WHERE poi.actual_quantity IS NOT NULL
ON DUPLICATE KEY UPDATE
  ordered_quantity = VALUES(ordered_quantity),
  actual_quantity = VALUES(actual_quantity),
  delivery_status = VALUES(delivery_status),
  delivery_date = VALUES(delivery_date),
  date_updated = NOW();

INSERT INTO `po_employee_debts` (
  employee_id, order_id, amount, status, created_at, paid_at, updated_at
)
SELECT dl.employee_id,
       dl.preorder_id AS order_id,
       dl.debt_amount AS amount,
       CASE
         WHEN dl.status = 'paid' THEN 'PAID'
         WHEN dl.status = 'partial' THEN 'PARTIAL'
         ELSE 'UNPAID'
       END AS status,
       dl.date_created AS created_at,
       CASE WHEN dl.status = 'paid' THEN dl.date_updated ELSE NULL END AS paid_at,
       dl.date_updated AS updated_at
FROM po_employee_debt_ledger dl
ON DUPLICATE KEY UPDATE
  amount = VALUES(amount),
  status = VALUES(status),
  paid_at = VALUES(paid_at),
  updated_at = NOW();

-- Rollback guide (manual, only if absolutely required):
-- DROP TABLE IF EXISTS po_employee_debts;
-- DROP TABLE IF EXISTS po_deliveries;
