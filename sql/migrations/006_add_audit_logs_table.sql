-- ============================================================
-- Migration 006: Create dedicated audit_logs table
-- ============================================================
-- Safety goals:
--   1) Additive only
--   2) Separate audit trail table (not mixed with business tables)
--   3) Indexed for search/filter performance
--
-- Run against `preorder` database.
-- ============================================================

USE `preorder`;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `role` varchar(30) NOT NULL DEFAULT 'Unknown',
  `action` varchar(60) NOT NULL,
  `module` varchar(60) NOT NULL,
  `description` varchar(500) NOT NULL,
  `affected_record` varchar(120) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `metadata` text DEFAULT NULL,
  `timestamp` datetime NOT NULL,
  PRIMARY KEY (`log_id`),
  KEY `idx_user_time` (`user_id`, `timestamp`),
  KEY `idx_module_time` (`module`, `timestamp`),
  KEY `idx_action_time` (`action`, `timestamp`),
  KEY `idx_role_time` (`role`, `timestamp`),
  KEY `idx_timestamp` (`timestamp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='System audit trail records';

-- Optional rollback (manual, only if absolutely required):
-- DROP TABLE IF EXISTS `audit_logs`;
