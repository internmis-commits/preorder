# Pre-Order System — Controlled Feature Completion Plan
**Date:** March 17, 2026  
**Objective:** Safely complete delivery adjustment, debt creation, and payment reconciliation workflows  
**Mode:** Read-Only Analysis First, Then Incremental Implementation

---

## PHASE 2: DATABASE SAFETY CHECK
**Status:** Ready for Migration Application

### Current Schema State
- ✅ Base schema exists: po_preorders, po_preorder_items, po_prices, po_balances, po_payments
- ⚠️  Migration 001 (price versioning) - status unknown (will verify before applying)
- ⚠️  Migration 002 (markup/delivery/debt) - **NOT APPLIED** (schema additions needed)

### Migration 001 - Fix Price Versioning
**File:** `sql/migrations/001_fix_price_versioning.sql`
**Action:** Removes UNIQUE KEY `uk_item_cycle` from po_prices  
**Purpose:** Allows versioned price inserts (INSERT-only pattern)  
**Safety:** Additive change, fully reversible

### Migration 002 - Markup/Delivery/Debt Support
**File:** `sql/migrations/002_add_markup_delivery_debt_support.sql`
**Actions:**
1. Add `supplier_price`, `markup`, `srp` columns to po_prices
2. Add `actual_quantity`, `actual_line_total`, `is_delivery_final` to po_preorder_items
3. Create `po_employee_debt_ledger` table
**Safety:** Additive changes, fully reversible with provided rollback SQL comments

---

## PHASE 3-4 DETAILED WORKFLOW

### Phase 3: Safe Execution
1. **No code changes yet** — only schema migration verification
2. **Identify current state** — verify if migrations already applied
3. **Document baseline** — record pre-upgrade table row counts
4. **Dry-run approval** — generate migration execution checklist

### Phase 4-7: Code Implementation Order

#### Step 1: Delivery Receipt Module (NEW)
**Files to Create:**
- `includes/fn/delivery_functions.php` - New delivery functions
- `modules/accounting/deliveries/list.php` - View delivery queue
- `modules/accounting/deliveries/record.php` - Record actual quantities

**Functions Needed:**
- `record_delivery_receipt($conn, $preorder_id, $actual_quantities, $notes)`
- `finalize_delivery($conn, $preorder_id, $finalized_by)`
- `get_delivery_queue($conn, $cycle_id)`
- `get_preorder_delivery_status($conn, $preorder_id)`

#### Step 2: Debt Creation System (NEW)
**Files to Create/Update:**
- `includes/fn/debt_functions.php` - New debt functions
- `includes/fn/canteen_functions.php` - Update finalize_delivery hook

**Functions Needed:**
- `create_debt_record($conn, $preorder_id/$employee_id, $amount, $cycle_id, $created_by)`
- `get_debt_by_preorder($conn, $preorder_id)`
- `get_employee_unpaid_debts($conn, $employee_id)`

#### Step 3: Payment Reconciliation (UPDATE)
**Files to Update:**
- `modules/accounting/process_payment.php` - Add debt ledger update
- `includes/fn/accounting_functions.php` - Update record_payment()

**Changes:**
- After recording payment, find and update matching debt records
- Set debt status to 'partial' or 'paid' based on amount
- Maintain po_balances aggregate sync

#### Step 4: Reporting Module (NEW)
**Files to Create:**
- `modules/accounting/reports/debt_report.php` - Employee debt breakdown
- `modules/accounting/reports/payment_status_report.php` - Paid vs unpaid

---

## CRITICAL SAFETY RULES

### Rule 1: No Data Loss
- ❌ Never DELETE existing order records
- ❌ Never UPDATE existing order quantities
- ✅ Always INSERT new records for delivery adjustments
- ✅ Always preserve original ordered_quantity

### Rule 2: Reversibility
- ✅ All schema changes must be additive (ADD COLUMN, CREATE TABLE)
- ✅ All rollback SQL included in migration comments
- ✅ All new PHP files can be deleted if needed
- ✅ All DB operations wrapped in transactions where appropriate

### Rule 3: Feature Isolation
- ✅ New delivery features completely isolated from existing ordering
- ✅ Existing code paths unchanged (no modifications to working features)
- ✅ Feature gates via column existence checks (if actual_quantity IS NOT NULL)

### Rule 4: Backward Compatibility
- ✅ Existing code works even if new columns NULL
- ✅ New columns have default values or are nullable
- ✅ No required changes to existing stored procedures (none exist)

### Rule 5: Transaction Safety
- ✅ All multi-step operations wrapped in db_begin_transaction/db_commit
- ✅ Automatic rollback on error
- ✅ Clear error messages logged to activity_log

---

## VALIDATION CHECKPOINTS

### Before Each Phase
- [ ] Read code carefully for impact assessment
- [ ] Identify all affected tables/columns
- [ ] Check for side effects (join queries, calculations)
- [ ] Review error handling

### After Each Phase  
- [ ] Run PHP syntax check on all modified files
- [ ] Test related module workflows manually
- [ ] Verify no existing features broken
- [ ] Check database integrity

### Final Validation (Phase 11)
- [ ] Order creation still works
- [ ] Unpaid order blocking still works
- [ ] Prices calculate correctly
- [ ] Delivery adjustment recalculates totals
- [ ] Debt records created on delivery finalize
- [ ] Payment updates debt and balance
- [ ] Reports generate without errors

---

## DEPLOYMENT CHECKLIST

### Pre-Deployment
- [ ] Take full database backup
- [ ] Document current employee balance totals
- [ ] List all open preorders by status
- [ ] Verify no concurrent orders in progress

### Deployment (Staging First)
- [ ] Apply migration 001
- [ ] Apply migration 002
- [ ] Deploy new PHP files
- [ ] Clear PHP opcode cache if in use
- [ ] Run smoke tests on all modules

### Post-Deployment
- [ ] Verify all users can login
- [ ] Test employee can place order
- [ ] Test accounting can set prices
- [ ] Test canteen can release orders
- [ ] Run all critical reports
- [ ] Monitor error_log for issues

### Rollback Procedure
If issues detected:
1. Restore database from backup
2. Delete newly created PHP files: `includes/fn/delivery_functions.php`, etc.
3. Verify system returns to previous state
4. Investigate root cause in staging

---

## FILES INVENTORY FOR DEPLOYMENT

### New Files to Create
```
includes/fn/delivery_functions.php    (NEW)
includes/fn/debt_functions.php        (NEW)
modules/accounting/deliveries/list.php (NEW)
modules/accounting/deliveries/record.php (NEW)
modules/accounting/reports/debt_report.php (NEW)
modules/accounting/reports/payment_status_report.php (NEW)
```

### Files to Modify (Additive Only)
```
modules/accounting/process_payment.php (ADD: debt ledger update)
includes/fn/accounting_functions.php    (ADD: debt functions)
includes/fn/canteen_functions.php       (ADD: delivery finalization)
includes/sidebar.php                    (ADD: new nav links)
```

### Database Migrations
```
sql/migrations/001_fix_price_versioning.sql (if not applied)
sql/migrations/002_add_markup_delivery_debt_support.sql (to apply)
```

---

## NEXT PHASE: Delivery Functions Implementation

Ready to proceed with Phase 4: Delivery Module (NEW).
