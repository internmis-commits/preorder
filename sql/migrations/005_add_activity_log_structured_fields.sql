-- ============================================================
-- Migration 005: Add structured fields to activity log
-- ============================================================
-- Safety goals:
--   1) Additive only
--   2) Backward compatible (nullable columns)
--   3) No impact on existing log inserts
--
-- Run against `preorder` database.
-- ============================================================

USE `preorder`;

ALTER TABLE `po_activity_log`
    ADD COLUMN `before_data` text DEFAULT NULL AFTER `ip_address`,
    ADD COLUMN `after_data` text DEFAULT NULL AFTER `before_data`,
    ADD COLUMN `context_data` text DEFAULT NULL AFTER `after_data`;

-- Optional rollback (manual):
-- ALTER TABLE `po_activity_log`
--     DROP COLUMN `context_data`,
--     DROP COLUMN `after_data`,
--     DROP COLUMN `before_data`;
