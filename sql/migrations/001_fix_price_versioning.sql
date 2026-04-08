-- ============================================================
-- Migration 001: Fix price versioning on po_prices
-- ============================================================
-- The original schema had a UNIQUE KEY (item_id, cycle_id) on
-- po_prices, which prevented multiple price rows for the same
-- item/cycle combination. The application now uses INSERT-only
-- for price updates to maintain a full audit trail (versioning).
--
-- This migration drops that unique key so multiple price rows
-- per item+cycle are allowed. The latest price is identified by
-- MAX(id) or ORDER BY id DESC LIMIT 1.
--
-- Run once against the `preorder` database.
-- ============================================================

USE `preorder`;

-- Drop the unique key that prevents versioned price inserts
ALTER TABLE `po_prices` DROP INDEX `uk_item_cycle`;

-- Verify (optional):
-- SHOW INDEX FROM po_prices WHERE Key_name = 'uk_item_cycle';
-- Expected: zero rows returned means success.
