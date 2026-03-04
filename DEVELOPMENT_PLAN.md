# GROCERY PRE-ORDER MANAGEMENT SYSTEM — COMPLETE DEVELOPMENT PLAN

**Version:** 1.0  
**Date:** March 3, 2026  
**Compatibility:** PHP 5.6.3 | MySQL 5.6.21 | XAMPP  
**Template:** SB Admin (Bootstrap)

---

## TABLE OF CONTENTS

1. [System Analysis & Findings](#1-system-analysis--findings)
2. [Architecture & Folder Structure](#2-architecture--folder-structure)
3. [Database Design (NEW Pre-Order Tables)](#3-database-design)
4. [Role-Based Access Control](#4-role-based-access-control)
5. [UI/UX Design Plan](#5-uiux-design-plan)
6. [Frontend Development Plan](#6-frontend-development-plan)
7. [Backend Development Plan](#7-backend-development-plan)
8. [Business Logic & Workflows](#8-business-logic--workflows)
9. [Order Lifecycle & Status Flow](#9-order-lifecycle--status-flow)
10. [Weekly Cycle Engine](#10-weekly-cycle-engine)
11. [Security Plan](#11-security-plan)
12. [Development Phases & Timeline](#12-development-phases--timeline)
13. [Testing Plan](#13-testing-plan)

---

## 1. SYSTEM ANALYSIS & FINDINGS

### 1.1 Existing Database Analysis (`grocery_pos_db`)

The existing POS system has **38 tables**. Below are the tables relevant to the Pre-Order system:

| Table | Purpose | Reuse? |
|-------|---------|--------|
| `accounts` | System login accounts (Admin, Cashier, HR, Load, Vendo, User) | **YES** — extend with pre-order roles |
| `employees` | Burlington employee master list (~900+ records) with `emp_load` (wallet balance) | **YES** — link pre-orders to employees |
| `inventory` | Product catalog (1700+ items) with barcode, brand_name, srp, item_price, category, unit | **PARTIAL** — use for item reference, but pre-order items may be different |
| `category` | Product categories (BEVERAGES, CONSUMABLES, DRY GOODS, ESSENTIAL ITEMS, CONCESSION) | **EXTEND** — add grocery pre-order categories (MEAT, VEGETABLES, FISH, etc.) |
| `unit` | Units of measure (Per Piece, Per Pack, Per Box) | **EXTEND** — add Per Kilo (kg) |
| `supplier` | Supplier directory (61 entries) | **YES** — reuse for supplier orders |
| `activity_logs` | Full audit trail | **YES** — log pre-order actions |
| `user_logs` | Login/logout tracking | **YES** — reuse |
| `transaction` | POS sales transactions | **NO** — pre-order uses separate flow |

### 1.2 Key Gaps Identified (What's Missing for Pre-Order)

| # | Gap | Solution |
|---|-----|----------|
| 1 | No pre-order table | Create `preorder_cycles`, `preorders`, `preorder_items` |
| 2 | No versioned pricing | Create `preorder_prices` with effective dates |
| 3 | No order-price link | Create `preorder_item_prices` link table |
| 4 | No unpaid balance tracking for pre-orders | Create `preorder_balances` table |
| 5 | Categories don't include Meat, Vegetables, Fish | Add new categories to `category` OR create `preorder_categories` |
| 6 | Units missing "Per Kilo (kg)" | Add to `unit` table |
| 7 | No weekly cycle management | Create `preorder_cycles` with date ranges and status |
| 8 | Roles not granular enough | Add `Employee`, `PreOrderAdmin`, `Accounting`, `Canteen` to accounts |
| 9 | No fulfillment tracking | Create `preorder_fulfillment` table |
| 10 | No payment tracking for pre-orders | Create `preorder_payments` table |
| 11 | Passwords stored in plaintext | Implement hashing (crypt/md5 for PHP 5.6 fallback) |

### 1.3 Design Decisions

| Decision | Choice | Reason |
|----------|--------|--------|
| Separate or shared DB? | **Same DB** (`grocery_pos_db`) | Shared employee data; all pre-order tables prefixed with `po_` |
| New categories or shared? | **New table** `po_categories` | Pre-order categories (Meat, Veg, Fish) are different from POS categories |
| Employee auth | **Shared `accounts` table** with new user_type values | Single login system |
| Price storage | **Versioned** with `po_prices` | Every price change = new record; old orders link to their specific price |
| Template | **SB Admin Bootstrap** | Already in workspace; clean, professional |

---

## 2. ARCHITECTURE & FOLDER STRUCTURE

```
c:\xampp\htdocs\pre-order\
│
├── assets/                          # Static resources
│   ├── css/
│   │   ├── styles.css               # SB Admin base styles
│   │   └── preorder.css             # Custom pre-order styles
│   ├── js/
│   │   ├── scripts.js               # SB Admin base scripts
│   │   └── preorder.js              # Custom pre-order JS (cart, validation, AJAX)
│   ├── img/                         # Images, logos
│   └── vendor/                      # Bootstrap, jQuery, DataTables, FontAwesome
│       ├── bootstrap/
│       ├── jquery/
│       ├── datatables/
│       └── fontawesome/
│
├── config/                          # Configuration
│   ├── database.php                 # DB connection (mysqli)
│   ├── constants.php                # System constants (statuses, roles, cycle config)
│   └── session.php                  # Session init + auth check
│
├── includes/                        # Reusable layout components
│   ├── header.php                   # HTML head + top navbar
│   ├── sidebar.php                  # Sidebar nav (role-aware)
│   ├── footer.php                   # Footer scripts
│   ├── auth_check.php               # Role gate-keeping function
│   └── functions.php                # Global helper functions
│
├── modules/                         # Feature modules (each self-contained)
│   │
│   ├── auth/                        # Authentication
│   │   ├── login.php                # Login form + handler
│   │   ├── logout.php               # Session destroy
│   │   └── process_login.php        # Login validation
│   │
│   ├── employee/                    # Employee (Customer) Module
│   │   ├── dashboard.php            # Employee home (order status, balance)
│   │   ├── preorder_form.php        # Create new pre-order
│   │   ├── process_preorder.php     # Save pre-order (AJAX handler)
│   │   ├── my_orders.php            # Order history list
│   │   └── order_detail.php         # Single order details
│   │
│   ├── admin/                       # Admin Module
│   │   ├── dashboard.php            # Admin overview (unpriced count, demand)
│   │   ├── items/                   # Item catalog management
│   │   │   ├── list.php
│   │   │   ├── add.php
│   │   │   ├── edit.php
│   │   │   └── process.php
│   │   ├── prices/                  # Price management
│   │   │   ├── unpriced_orders.php  # View orders needing prices
│   │   │   ├── set_prices.php       # Set prices per cycle
│   │   │   ├── price_history.php    # View price version history
│   │   │   └── process_price.php    # Save price (AJAX handler)
│   │   ├── cycles/                  # Weekly cycle management
│   │   │   ├── list.php
│   │   │   ├── create.php
│   │   │   └── process.php
│   │   ├── orders/                  # View all orders
│   │   │   ├── list.php
│   │   │   └── detail.php
│   │   └── employees/               # Employee management
│   │       ├── list.php
│   │       └── manage.php
│   │
│   ├── accounting/                  # Accounting Module
│   │   ├── dashboard.php            # Accounting overview
│   │   ├── summary_employee.php     # Summary per employee
│   │   ├── summary_item.php         # Summary per item (supplier order)
│   │   ├── summary_category.php     # Summary per category
│   │   ├── weekly_summary.php       # Full weekly summary
│   │   ├── supplier_order.php       # Generate supplier order
│   │   ├── billing.php              # Employee billing
│   │   ├── payments/                # Payment management
│   │   │   ├── list.php
│   │   │   ├── record_payment.php
│   │   │   └── process.php
│   │   └── reports/                 # Reports
│   │       ├── generate.php
│   │       └── export.php
│   │
│   └── canteen/                     # Canteen Module
│       ├── dashboard.php            # Canteen overview
│       ├── fulfillment.php          # Fulfillment list
│       ├── confirm_release.php      # Mark items as released
│       └── process_fulfill.php      # Save fulfillment (AJAX)
│
├── ajax/                            # Centralized AJAX handlers
│   ├── get_items.php                # Fetch items for dropdown
│   ├── get_employees.php            # Fetch employee list
│   ├── check_balance.php            # Check unpaid balance
│   └── get_cycle_status.php         # Get current cycle info
│
├── index.php                        # Entry point → redirect to login or dashboard
├── login.php                        # Login page
│
├── grocery_pos_db (3).sql           # Existing DB dump
├── guide.md                         # Development guide
├── DEVELOPMENT_PLAN.md              # THIS FILE
└── po_database_setup.sql            # NEW pre-order tables SQL
```

### File Rules
- **Max ~200 lines per PHP file** (split logic from UI)
- **No inline SQL in HTML** — always through functions
- **All DB calls in `includes/functions.php`** or module-specific `process.php`
- **AJAX handlers return JSON** — `echo json_encode($result);`
- **Every page includes**: `config/session.php` → `includes/auth_check.php` → role validation

---

## 3. DATABASE DESIGN

### 3.1 NEW Tables (All prefixed with `po_`)

#### Table: `po_categories`
Pre-order specific categories (separate from POS categories).

```sql
CREATE TABLE IF NOT EXISTS `po_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_name` varchar(100) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,       -- 1=active, 0=inactive
  `date_created` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Default data:
-- Meat, Vegetables, Fish, Fruits, Dry Goods, Canned Goods, Beverages, Others
```

#### Table: `po_units`
Pre-order specific units.

```sql
CREATE TABLE IF NOT EXISTS `po_units` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `unit_name` varchar(50) NOT NULL,              -- kg, pcs, pack, bundle
  `unit_label` varchar(50) NOT NULL,             -- Kilogram, Piece, Pack, Bundle
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Default data: kg/Kilogram, pcs/Piece, pack/Pack, bundle/Bundle
```

#### Table: `po_items`
Master catalog of items available for pre-order.

```sql
CREATE TABLE IF NOT EXISTS `po_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_code` varchar(50) NOT NULL,              -- PO-ITEM-00001
  `item_name` varchar(200) NOT NULL,             -- e.g., "Kasim"
  `category_id` int(11) NOT NULL,                -- FK → po_categories.id
  `unit_id` int(11) NOT NULL,                    -- FK → po_units.id
  `supplier_id` int(11) DEFAULT NULL,            -- FK → supplier.id (optional)
  `status` tinyint(1) NOT NULL DEFAULT 1,        -- 1=active, 0=inactive
  `date_created` datetime NOT NULL,
  `date_updated` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_category` (`category_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

#### Table: `po_cycles`
Weekly ordering cycles. Controls open/close of ordering.

```sql
CREATE TABLE IF NOT EXISTS `po_cycles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cycle_code` varchar(50) NOT NULL,             -- WK-2026-09 (Week 9 of 2026)
  `cycle_name` varchar(100) NOT NULL,            -- "Week of Mar 2-6, 2026"
  `start_date` date NOT NULL,                    -- Monday (ordering starts)
  `cutoff_date` date NOT NULL,                   -- Wednesday (ordering ends)
  `pricing_deadline` date NOT NULL,              -- Thursday (admin prices)
  `delivery_date` date DEFAULT NULL,             -- Saturday (expected delivery)
  `status` varchar(30) NOT NULL DEFAULT 'open',
    -- open | closed | pricing | priced | submitted | delivered | fulfilled | completed
  `created_by` int(11) NOT NULL,                 -- FK → accounts.id
  `date_created` datetime NOT NULL,
  `date_updated` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cycle_code` (`cycle_code`),
  KEY `idx_status` (`status`),
  KEY `idx_dates` (`start_date`, `cutoff_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

#### Table: `po_prices`
Versioned price records. Every price change = new row. Never updated, only inserted.

```sql
CREATE TABLE IF NOT EXISTS `po_prices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) NOT NULL,                    -- FK → po_items.id
  `cycle_id` int(11) NOT NULL,                   -- FK → po_cycles.id (price set for this cycle)
  `price_per_unit` decimal(10,2) NOT NULL,       -- e.g., 200.00 per kg
  `cost_per_unit` decimal(10,2) DEFAULT NULL,    -- supplier cost (optional, for accounting)
  `set_by` int(11) NOT NULL,                     -- FK → accounts.id (admin who set it)
  `date_set` datetime NOT NULL,
  `notes` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item_cycle` (`item_id`, `cycle_id`),
  KEY `idx_cycle` (`cycle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

#### Table: `po_preorders`
Pre-order header — one per employee per cycle.

```sql
CREATE TABLE IF NOT EXISTS `po_preorders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `preorder_code` varchar(50) NOT NULL,          -- PRE-000001
  `cycle_id` int(11) NOT NULL,                   -- FK → po_cycles.id
  `employee_id` int(11) NOT NULL,                -- FK → employees.id
  `status` varchar(30) NOT NULL DEFAULT 'pending_pricing',
    -- pending_pricing | priced | submitted | delivered | fulfilled | unpaid | closed
  `total_amount` decimal(12,2) DEFAULT 0.00,     -- computed after pricing
  `date_ordered` datetime NOT NULL,
  `date_priced` datetime DEFAULT NULL,
  `date_fulfilled` datetime DEFAULT NULL,
  `fulfilled_by` int(11) DEFAULT NULL,           -- FK → accounts.id (canteen staff)
  `notes` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cycle_employee` (`cycle_id`, `employee_id`),
  KEY `idx_employee` (`employee_id`),
  KEY `idx_status` (`status`),
  KEY `idx_cycle` (`cycle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

#### Table: `po_preorder_items`
Individual line items within a pre-order. NO PRICE at order time.

```sql
CREATE TABLE IF NOT EXISTS `po_preorder_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `preorder_id` int(11) NOT NULL,                -- FK → po_preorders.id
  `item_id` int(11) NOT NULL,                    -- FK → po_items.id
  `quantity` decimal(10,2) NOT NULL,             -- e.g., 2.5 kg
  `price_id` int(11) DEFAULT NULL,               -- FK → po_prices.id (linked AFTER pricing)
  `line_total` decimal(12,2) DEFAULT NULL,       -- quantity * price (computed after pricing)
  `status` varchar(30) NOT NULL DEFAULT 'pending',
    -- pending | priced | fulfilled | partial
  `date_added` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_preorder` (`preorder_id`),
  KEY `idx_item` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

#### Table: `po_balances`
Tracks employee pre-order billing. Separate from POS `emp_load`.

```sql
CREATE TABLE IF NOT EXISTS `po_balances` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `employee_id` int(11) NOT NULL,                -- FK → employees.id
  `total_billed` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_paid` decimal(12,2) NOT NULL DEFAULT 0.00,
  `balance_due` decimal(12,2) NOT NULL DEFAULT 0.00,  -- billed - paid
  `has_unpaid` tinyint(1) NOT NULL DEFAULT 0,    -- 0=clear, 1=has unpaid
  `last_updated` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_employee` (`employee_id`),
  KEY `idx_unpaid` (`has_unpaid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

#### Table: `po_payments`
Payment history for pre-orders.

```sql
CREATE TABLE IF NOT EXISTS `po_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `employee_id` int(11) NOT NULL,                -- FK → employees.id
  `preorder_id` int(11) DEFAULT NULL,            -- FK → po_preorders.id (if paying specific order)
  `amount` decimal(12,2) NOT NULL,
  `payment_method` varchar(50) NOT NULL,         -- payroll_deduction | cash | other
  `reference_no` varchar(100) DEFAULT NULL,
  `recorded_by` int(11) NOT NULL,                -- FK → accounts.id
  `date_paid` datetime NOT NULL,
  `notes` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_employee` (`employee_id`),
  KEY `idx_preorder` (`preorder_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

#### Table: `po_fulfillment`
Tracks canteen release of items per employee.

```sql
CREATE TABLE IF NOT EXISTS `po_fulfillment` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `preorder_item_id` int(11) NOT NULL,           -- FK → po_preorder_items.id
  `quantity_released` decimal(10,2) NOT NULL,
  `released_by` int(11) NOT NULL,                -- FK → accounts.id (canteen staff)
  `release_date` datetime NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_preorder_item` (`preorder_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

#### Table: `po_supplier_orders`
Consolidated supplier orders generated by accounting.

```sql
CREATE TABLE IF NOT EXISTS `po_supplier_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cycle_id` int(11) NOT NULL,                   -- FK → po_cycles.id
  `supplier_id` int(11) DEFAULT NULL,            -- FK → supplier.id
  `order_code` varchar(50) NOT NULL,             -- SO-2026-09-001
  `status` varchar(30) NOT NULL DEFAULT 'draft',
    -- draft | submitted | received | partial
  `generated_by` int(11) NOT NULL,               -- FK → accounts.id
  `date_generated` datetime NOT NULL,
  `date_submitted` datetime DEFAULT NULL,
  `date_received` datetime DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cycle` (`cycle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

#### Table: `po_supplier_order_items`
Line items for supplier orders.

```sql
CREATE TABLE IF NOT EXISTS `po_supplier_order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `supplier_order_id` int(11) NOT NULL,          -- FK → po_supplier_orders.id
  `item_id` int(11) NOT NULL,                    -- FK → po_items.id
  `total_quantity` decimal(12,2) NOT NULL,        -- Sum of all employee orders
  `unit_id` int(11) NOT NULL,                    -- FK → po_units.id
  `estimated_cost` decimal(12,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_supplier_order` (`supplier_order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

#### Table: `po_activity_log`
Pre-order specific audit trail.

```sql
CREATE TABLE IF NOT EXISTS `po_activity_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,                    -- FK → accounts.id
  `action` varchar(100) NOT NULL,                -- e.g., "Created Pre-Order", "Set Price"
  `module` varchar(50) NOT NULL,                 -- e.g., "preorder", "pricing", "fulfillment"
  `reference_id` varchar(100) DEFAULT NULL,      -- e.g., PRE-000001
  `details` varchar(1000) DEFAULT NULL,
  `ip_address` varchar(50) DEFAULT NULL,
  `date_logged` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_module` (`module`),
  KEY `idx_date` (`date_logged`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
```

### 3.2 Modifications to Existing Tables

#### `accounts` — Add new user_type values
```
Existing: Admin, HR, User, Cashier, Load, Vendo
Add:      PreOrderAdmin, Accounting, Canteen, Employee
```
> No schema change needed — `user_type` is already varchar(20). Just insert new accounts.

#### `unit` — Add Per Kilo
```sql
INSERT INTO `unit` (`unit_name`) VALUES ('Per Kilo');
```

### 3.3 Entity Relationship Summary

```
accounts (login)
    │
    ├── 1:1 ─── employees (employee profile, balance)
    │                │
    │                ├── 1:N ─── po_preorders (one per cycle)
    │                │               │
    │                │               └── 1:N ─── po_preorder_items
    │                │                               │
    │                │                               ├── N:1 ─── po_items (catalog)
    │                │                               │               │
    │                │                               │               ├── N:1 ─── po_categories
    │                │                               │               └── N:1 ─── po_units
    │                │                               │
    │                │                               ├── N:1 ─── po_prices (linked after pricing)
    │                │                               │
    │                │                               └── 1:N ─── po_fulfillment
    │                │
    │                ├── 1:1 ─── po_balances
    │                │
    │                └── 1:N ─── po_payments
    │
    └── po_cycles (weekly cycles)
            │
            ├── 1:N ─── po_preorders
            ├── 1:N ─── po_prices
            └── 1:N ─── po_supplier_orders
                            │
                            └── 1:N ─── po_supplier_order_items
```

---

## 4. ROLE-BASED ACCESS CONTROL

### 4.1 Role Matrix

| Feature | Employee | Admin | Accounting | Canteen |
|---------|----------|-------|------------|---------|
| Login | ✅ | ✅ | ✅ | ✅ |
| View own dashboard | ✅ | ✅ | ✅ | ✅ |
| Create pre-order | ✅ | ❌ | ❌ | ❌ |
| View own orders | ✅ | ❌ | ❌ | ❌ |
| View all orders | ❌ | ✅ | ✅ (read-only) | ✅ (their queue) |
| Manage items catalog | ❌ | ✅ | ❌ | ❌ |
| Set/update prices | ❌ | ✅ | ❌ | ❌ |
| View price history | ❌ | ✅ | ✅ | ❌ |
| Manage cycles | ❌ | ✅ | ❌ | ❌ |
| View demand summary | ❌ | ✅ | ✅ | ❌ |
| Generate summaries | ❌ | ❌ | ✅ | ❌ |
| Generate supplier order | ❌ | ❌ | ✅ | ❌ |
| Record payments | ❌ | ❌ | ✅ | ❌ |
| View billing | ❌ | ❌ | ✅ | ❌ |
| Confirm fulfillment | ❌ | ❌ | ❌ | ✅ |
| View fulfillment queue | ❌ | ❌ | ❌ | ✅ |
| Manage employees | ❌ | ✅ | ❌ | ❌ |
| View activity logs | ❌ | ✅ | ✅ | ❌ |

### 4.2 Auth Implementation

```php
// includes/auth_check.php
function check_role($allowed_roles) {
    if (!isset($_SESSION['user_type'])) {
        header('Location: /pre-order/login.php');
        exit;
    }
    if (!in_array($_SESSION['user_type'], $allowed_roles)) {
        header('Location: /pre-order/modules/auth/unauthorized.php');
        exit;
    }
}

// Usage in any page:
check_role(array('PreOrderAdmin', 'Admin'));
```

---

## 5. UI/UX DESIGN PLAN

### 5.1 Design Principles

| Principle | Implementation |
|-----------|---------------|
| **Minimal Clicks** | Max 3 clicks to complete any common action |
| **Role-Based Layout** | Sidebar shows only pages relevant to the user's role |
| **Visual Status** | Color-coded badges for all order statuses |
| **Responsive** | Works on desktop and tablet (canteen uses tablet) |
| **Filipino-Friendly** | Key labels optionally in Tagalog, amounts in ₱ |

### 5.2 Color-Coded Status Badges

| Status | Color | Bootstrap Class |
|--------|-------|-----------------|
| Pending Pricing | `#ffc107` Yellow | `badge-warning` |
| Priced | `#17a2b8` Cyan | `badge-info` |
| Submitted to Supplier | `#6f42c1` Purple | `badge-primary` |
| Delivered | `#007bff` Blue | `badge-primary` |
| Fulfilled | `#28a745` Green | `badge-success` |
| Unpaid | `#dc3545` Red | `badge-danger` |
| Closed | `#6c757d` Gray | `badge-secondary` |

### 5.3 Page Layouts Per Role

#### Employee Dashboard
```
┌──────────────────────────────────────────────────────┐
│  SIDEBAR          │  MAIN CONTENT                    │
│                   │                                  │
│  📋 Dashboard     │  ┌─────────┐ ┌─────────┐        │
│  🛒 Pre-Order     │  │ Current │ │ Balance │        │
│  📦 My Orders     │  │ Cycle   │ │  Status │        │
│  📄 History       │  │ Status  │ │  ₱ 600  │        │
│                   │  └─────────┘ └─────────┘        │
│                   │                                  │
│                   │  ┌───────────────────────┐       │
│                   │  │ Your Active Pre-Order │       │
│                   │  │ Kasim - 2kg           │       │
│                   │  │ Chicken - 1kg         │       │
│                   │  │ Status: Pending       │       │
│                   │  └───────────────────────┘       │
│                   │                                  │
│                   │  ┌───────────────────────┐       │
│                   │  │ Recent Order History  │       │
│                   │  │ Week 8: ₱1,200 PAID  │       │
│                   │  │ Week 7: ₱ 800 PAID   │       │
│                   │  └───────────────────────┘       │
└──────────────────────────────────────────────────────┘
```

#### Employee Pre-Order Form
```
┌──────────────────────────────────────────────────────┐
│  📋 New Pre-Order — Week of Mar 2-6, 2026            │
│                                                      │
│  Category: [Meat        ▼]                           │
│  Item:     [Kasim       ▼]   (auto-filtered)         │
│  Quantity: [___2.5___] kg                            │
│  [+ Add Item]                                        │
│                                                      │
│  ┌──────────────────────────────────────────────┐    │
│  │ # │ Category │ Item    │ Qty   │ Unit │  ✕  │    │
│  │ 1 │ Meat     │ Kasim   │ 2.5   │ kg   │  ✕  │    │
│  │ 2 │ Meat     │ Chicken │ 1.0   │ kg   │  ✕  │    │
│  │ 3 │ Veg      │ Sitaw   │ 0.5   │ kg   │  ✕  │    │
│  └──────────────────────────────────────────────┘    │
│                                                      │
│  ⚠️ Prices will be assigned by Admin after cutoff.    │
│                                                      │
│  [Submit Pre-Order]                                  │
└──────────────────────────────────────────────────────┘
```

#### Admin Dashboard
```
┌──────────────────────────────────────────────────────┐
│  SIDEBAR          │  MAIN CONTENT                    │
│                   │                                  │
│  📊 Dashboard     │  ┌──────┐ ┌──────┐ ┌──────┐     │
│  📋 Cycles        │  │ 45   │ │ 12   │ │ 8    │     │
│  📦 Items         │  │Orders│ │Unprcd│ │Items │     │
│  💰 Pricing       │  └──────┘ └──────┘ └──────┘     │
│  📄 All Orders    │                                  │
│  👥 Employees     │  ┌───────────────────────┐       │
│  📊 Reports       │  │ Current Cycle:        │       │
│  📝 Activity Log  │  │ WK-2026-09            │       │
│                   │  │ Status: OPEN           │       │
│                   │  │ Cutoff: Mar 4, 2026   │       │
│                   │  └───────────────────────┘       │
│                   │                                  │
│                   │  ┌───────────────────────┐       │
│                   │  │ Demand This Week      │       │
│                   │  │ Kasim:    45 kg       │       │
│                   │  │ Chicken:  30 kg       │       │
│                   │  │ Sitaw:    15 kg       │       │
│                   │  └───────────────────────┘       │
└──────────────────────────────────────────────────────┘
```

#### Admin Pricing Page
```
┌──────────────────────────────────────────────────────┐
│  💰 Set Prices — WK-2026-09                          │
│                                                      │
│  ┌────────────────────────────────────────────────┐  │
│  │ Item    │ Category│ Total Qty│ Last Price│ New  │  │
│  │ Kasim   │ Meat    │ 45 kg   │ ₱190/kg  │[200]│  │
│  │ Chicken │ Meat    │ 30 kg   │ ₱220/kg  │[225]│  │
│  │ Sitaw   │ Veg     │ 15 kg   │ ₱80/kg   │[ 85]│  │
│  │ Tilapia │ Fish    │ 20 kg   │ ₱150/kg  │[160]│  │
│  └────────────────────────────────────────────────┘  │
│                                                      │
│  [Save All Prices] [Save & Notify]                   │
└──────────────────────────────────────────────────────┘
```

#### Accounting Summary Page
```
┌──────────────────────────────────────────────────────┐
│  📊 Weekly Summary — WK-2026-09                      │
│                                                      │
│  [Per Employee] [Per Item] [Per Category] [Export]    │
│                                                      │
│  ── Per Employee View ──                             │
│  ┌────────────────────────────────────────────────┐  │
│  │ Employee          │ Items │ Total   │ Status   │  │
│  │ AGRISOLA, ARIES   │  3    │ ₱ 600   │ Priced  │  │
│  │ DE LEON, ALDRIN   │  5    │ ₱1,200  │ Priced  │  │
│  │ PASION, MICHELLE  │  2    │ ₱ 380   │ Unpaid  │  │
│  └────────────────────────────────────────────────┘  │
│                                                      │
│  Grand Total: ₱ 42,500                              │
│  [Generate Supplier Order] [Lock Cycle]              │
└──────────────────────────────────────────────────────┘
```

#### Canteen Fulfillment Page
```
┌──────────────────────────────────────────────────────┐
│  📦 Fulfillment — WK-2026-09                         │
│                                                      │
│  Search: [_______________] [Filter: Pending ▼]       │
│                                                      │
│  ┌────────────────────────────────────────────────┐  │
│  │ Employee          │ Items         │ Action     │  │
│  │ AGRISOLA, ARIES   │ Kasim 2kg     │ [✓ Release]│  │
│  │                   │ Chicken 1kg   │ [✓ Release]│  │
│  │ DE LEON, ALDRIN   │ Kasim 3kg     │ [✓ Release]│  │
│  │                   │ Tilapia 2kg   │ [✓ Release]│  │
│  └────────────────────────────────────────────────┘  │
│                                                      │
│  [Mark All Released] [Print Release Sheet]           │
└──────────────────────────────────────────────────────┘
```

---

## 6. FRONTEND DEVELOPMENT PLAN

### Phase 1: Layout Foundation
| # | Task | Files |
|---|------|-------|
| 1 | Set up SB Admin template with custom sidebar | `includes/header.php`, `sidebar.php`, `footer.php` |
| 2 | Create role-aware sidebar navigation | `includes/sidebar.php` |
| 3 | Custom CSS for pre-order styles | `assets/css/preorder.css` |
| 4 | Login page | `login.php` |

### Phase 2: Employee UI
| # | Task | Files |
|---|------|-------|
| 5 | Employee dashboard | `modules/employee/dashboard.php` |
| 6 | Pre-order form (dynamic add/remove items, category filter) | `modules/employee/preorder_form.php` |
| 7 | My Orders list with status badges | `modules/employee/my_orders.php` |
| 8 | Order detail view | `modules/employee/order_detail.php` |

### Phase 3: Admin UI
| # | Task | Files |
|---|------|-------|
| 9 | Admin dashboard with stats cards | `modules/admin/dashboard.php` |
| 10 | Item catalog CRUD | `modules/admin/items/*` |
| 11 | Cycle management | `modules/admin/cycles/*` |
| 12 | Pricing page (inline editable table) | `modules/admin/prices/*` |
| 13 | All orders view with filters | `modules/admin/orders/*` |

### Phase 4: Accounting UI
| # | Task | Files |
|---|------|-------|
| 14 | Accounting dashboard | `modules/accounting/dashboard.php` |
| 15 | Per-employee summary table | `modules/accounting/summary_employee.php` |
| 16 | Per-item summary (supplier order) | `modules/accounting/summary_item.php` |
| 17 | Per-category summary | `modules/accounting/summary_category.php` |
| 18 | Payment recording form | `modules/accounting/payments/*` |
| 19 | Billing/export page | `modules/accounting/billing.php` |

### Phase 5: Canteen UI
| # | Task | Files |
|---|------|-------|
| 20 | Canteen dashboard | `modules/canteen/dashboard.php` |
| 21 | Fulfillment list with confirm buttons | `modules/canteen/fulfillment.php` |
| 22 | Release confirmation (with employee signature/ID) | `modules/canteen/confirm_release.php` |

### JavaScript Requirements (`assets/js/preorder.js`)
```
- addItemToOrder()          → Dynamic row add to pre-order form
- removeItemFromOrder()     → Remove row
- filterItemsByCategory()   → AJAX: load items when category changes
- checkEmployeeBalance()    → AJAX: check unpaid before allowing order
- validateOrderForm()       → Client-side validation before submit
- savePrices()              → AJAX: batch save prices
- confirmFulfillment()      → AJAX: mark item as released
- initDataTables()          → Initialize DataTables on list pages
- formatCurrency()          → Format ₱ amounts
- showAlert()               → Bootstrap alert helper
```

---

## 7. BACKEND DEVELOPMENT PLAN

### 7.1 PHP 5.6.3 Compatibility Rules

```
✅ ALLOWED                          ❌ FORBIDDEN
─────────────────────────────       ─────────────────────────────
mysqli_* functions                  Null coalescing (??)
array()                            Spaceship operator (<=>)
Traditional function syntax         Arrow functions
isset() / empty() checks           Scalar type declarations
md5() / crypt() for passwords      Return type hints
json_encode() / json_decode()      Strict types
date() / strtotime()               Short closures
sprintf()                          Named arguments
PDO (basic)                        Enums
try/catch                          Match expressions
```

### 7.2 Core Backend Files

#### `config/database.php`
```php
<?php
$db_host = '127.0.0.1';
$db_user = 'root';
$db_pass = '';
$db_name = 'grocery_pos_db';

$conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);
if (!$conn) {
    die('Database connection failed: ' . mysqli_connect_error());
}
mysqli_set_charset($conn, 'utf8');
```

#### `config/constants.php`
```php
<?php
// Order Statuses
define('STATUS_PENDING_PRICING', 'pending_pricing');
define('STATUS_PRICED', 'priced');
define('STATUS_SUBMITTED', 'submitted');
define('STATUS_DELIVERED', 'delivered');
define('STATUS_FULFILLED', 'fulfilled');
define('STATUS_UNPAID', 'unpaid');
define('STATUS_CLOSED', 'closed');

// Cycle Statuses
define('CYCLE_OPEN', 'open');
define('CYCLE_CLOSED', 'closed');
define('CYCLE_PRICING', 'pricing');
define('CYCLE_PRICED', 'priced');
define('CYCLE_SUBMITTED', 'submitted');
define('CYCLE_DELIVERED', 'delivered');
define('CYCLE_COMPLETED', 'completed');

// Roles
define('ROLE_EMPLOYEE', 'Employee');
define('ROLE_ADMIN', 'PreOrderAdmin');
define('ROLE_ACCOUNTING', 'Accounting');
define('ROLE_CANTEEN', 'Canteen');
```

#### `includes/functions.php` — Key Functions

```
=== AUTHENTICATION ===
validateLogin($username, $password)
getCurrentUser()
checkRole($allowed_roles)

=== EMPLOYEE / BALANCE ===
getEmployeeById($employee_id)
getEmployeeBalance($employee_id)
hasUnpaidBalance($employee_id)
updateBalance($employee_id, $amount, $type)

=== CYCLES ===
getCurrentCycle()
getCycleById($cycle_id)
isCycleOpen($cycle_id)
isWithinCutoff($cycle_id)
createCycle($data)
updateCycleStatus($cycle_id, $status)

=== ITEMS ===
getAllItems($category_id)
getItemById($item_id)
createItem($data)
updateItem($item_id, $data)
getItemsByCategory($category_id)

=== CATEGORIES ===
getAllCategories()
getCategoryById($id)

=== PRE-ORDERS ===
createPreorder($employee_id, $cycle_id) → returns preorder_id
addPreorderItem($preorder_id, $item_id, $quantity)
removePreorderItem($item_id)
getPreordersByEmployee($employee_id)
getPreordersByCycle($cycle_id)
getPreorderDetail($preorder_id)
getPreorderItems($preorder_id)

=== PRICING ===
setPrice($item_id, $cycle_id, $price, $set_by)
getPriceForItem($item_id, $cycle_id)
getLatestPrice($item_id)
getPriceHistory($item_id)
linkPricesToOrders($cycle_id)
computeOrderTotals($cycle_id)

=== ACCOUNTING ===
getSummaryPerEmployee($cycle_id)
getSummaryPerItem($cycle_id)
getSummaryPerCategory($cycle_id)
getWeeklySummary($cycle_id)
generateSupplierOrder($cycle_id)
recordPayment($employee_id, $amount, $data)

=== FULFILLMENT ===
getFulfillmentQueue($cycle_id)
confirmFulfillment($preorder_item_id, $quantity, $released_by)
markOrderFulfilled($preorder_id, $fulfilled_by)

=== LOGGING ===
logActivity($user_id, $action, $module, $reference_id, $details)

=== UTILITIES ===
generateCode($prefix, $table, $column)  → e.g., PRE-000001
formatCurrency($amount) → ₱ 1,200.00
sanitizeInput($input)
```

### 7.3 AJAX Handler Pattern
All AJAX endpoints follow this pattern:

```php
<?php
// ajax/some_action.php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

$response = array('success' => false, 'message' => '', 'data' => null);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // validate input
    // process
    // return result
    $response['success'] = true;
    $response['message'] = 'Done';
}

echo json_encode($response);
exit;
```

---

## 8. BUSINESS LOGIC & WORKFLOWS

### 8.1 Employee Ordering Flow
```
Employee Login
    │
    ▼
CHECK: hasUnpaidBalance(employee_id)?
    │
    ├── YES → Show Warning: "You have unpaid balance of ₱X. Please settle first."
    │         → Block pre-order form
    │
    └── NO  → CHECK: isCycleOpen()?
                │
                ├── NO  → Show: "Pre-ordering is closed. Next cycle starts Mon."
                │
                └── YES → CHECK: isWithinCutoff()?
                            │
                            ├── NO  → Show: "Cutoff has passed for this cycle."
                            │
                            └── YES → CHECK: employeeAlreadyOrdered(cycle_id)?
                                        │
                                        ├── YES → Show existing order (allow edit before cutoff)
                                        │
                                        └── NO  → Show pre-order form
                                                    │
                                                    ▼
                                              Employee adds items:
                                              - Select Category
                                              - Select Item (filtered)
                                              - Enter Quantity
                                              - NO PRICE SHOWN
                                                    │
                                                    ▼
                                              Submit → INSERT po_preorders + po_preorder_items
                                              Status = 'pending_pricing'
```

### 8.2 Admin Pricing Flow
```
Admin Login → Dashboard shows "12 Unpriced Orders"
    │
    ▼
Admin opens Pricing Page for current cycle
    │
    ▼
System shows all unique items ordered this cycle:
    ┌─────────┬──────────┬──────────┬───────────┐
    │ Item    │ Total Qty│ Last Wk  │ New Price │
    │ Kasim   │ 45 kg   │ ₱190     │ [______]  │
    │ Chicken │ 30 kg   │ ₱220     │ [______]  │
    └─────────┴──────────┴──────────┴───────────┘
    │
    ▼
Admin enters new prices → Click "Save All Prices"
    │
    ▼
For each item:
    1. INSERT INTO po_prices (item_id, cycle_id, price_per_unit, set_by, date_set)
    2. UPDATE po_preorder_items SET price_id = new_price_id,
       line_total = quantity * price_per_unit
       WHERE item_id = X AND preorder_id IN (orders for this cycle)
    3. UPDATE po_preorders SET total_amount = SUM(line_totals)
    4. UPDATE po_preorders SET status = 'priced'
    5. UPDATE po_cycles SET status = 'priced'
    │
    ▼
All orders now have prices linked. Status = PRICED.
```

### 8.3 Accounting Flow
```
Accounting Login → Dashboard shows "Priced orders ready for review"
    │
    ▼
Review summaries:
    - Per Employee: Total ₱ per person
    - Per Item: Total kg/pcs per item (for supplier)
    - Per Category: Total kg per category
    │
    ▼
Generate Supplier Order:
    1. INSERT INTO po_supplier_orders (cycle_id, order_code, ...)
    2. INSERT INTO po_supplier_order_items (item, total_qty, ...)
    3. UPDATE po_cycles SET status = 'submitted'
    4. UPDATE po_preorders SET status = 'submitted' WHERE cycle_id = X
    │
    ▼
After delivery received:
    1. UPDATE po_supplier_orders SET status = 'received'
    2. UPDATE po_cycles SET status = 'delivered'
    3. UPDATE po_preorders SET status = 'delivered' WHERE cycle_id = X
    │
    ▼
After fulfillment complete:
    - Record payments (payroll deduction / cash)
    - UPDATE po_balances
    - Flag unpaid employees (has_unpaid = 1)
```

### 8.4 Canteen Fulfillment Flow
```
Canteen Login → See list of employees with delivered orders
    │
    ▼
For each employee:
    Show their items: Kasim 2kg, Chicken 1kg
    │
    ▼
Canteen staff clicks [✓ Release] per item
    │
    ▼
    1. INSERT INTO po_fulfillment (preorder_item_id, qty_released, released_by, date)
    2. UPDATE po_preorder_items SET status = 'fulfilled'
    3. IF all items fulfilled → UPDATE po_preorders SET status = 'fulfilled'
    │
    ▼
Partial fulfillment supported:
    - If only 1.5 of 2kg released → status = 'partial'
    - Can release remaining later
```

---

## 9. ORDER LIFECYCLE & STATUS FLOW

```
                    ┌──────────────────┐
                    │  Employee places  │
                    │   pre-order       │
                    └────────┬─────────┘
                             │
                             ▼
                    ┌──────────────────┐
                    │ PENDING PRICING  │ ← Yellow badge
                    │ (No prices yet)  │
                    └────────┬─────────┘
                             │ Admin sets prices
                             ▼
                    ┌──────────────────┐
                    │     PRICED       │ ← Cyan badge
                    │ (Amounts known)  │
                    └────────┬─────────┘
                             │ Accounting generates supplier order
                             ▼
                    ┌──────────────────┐
                    │   SUBMITTED TO   │ ← Purple badge
                    │    SUPPLIER      │
                    └────────┬─────────┘
                             │ Goods arrive
                             ▼
                    ┌──────────────────┐
                    │    DELIVERED     │ ← Blue badge
                    │ (Ready to pick)  │
                    └────────┬─────────┘
                             │ Canteen releases to employee
                             ▼
                    ┌──────────────────┐
                    │    FULFILLED     │ ← Green badge
                    │ (Items released) │
                    └────────┬─────────┘
                             │
                    ┌────────┴─────────┐
                    │                  │
                    ▼                  ▼
           ┌──────────────┐   ┌──────────────┐
           │    CLOSED    │   │    UNPAID    │ ← Red badge
           │  (All paid)  │   │ (Not settled)│
           │  Gray badge  │   │ Blocks next  │
           └──────────────┘   │ pre-order    │
                              └──────────────┘
```

---

## 10. WEEKLY CYCLE ENGINE

### Suggested Timeline

| Day | Action | Who |
|-----|--------|-----|
| **Monday** | Cycle opens. Employees start pre-ordering. | System (auto) / Admin |
| **Tuesday** | Pre-ordering continues. | Employees |
| **Wednesday** | Pre-ordering continues. **Cutoff at end of day.** | Employees |
| **Thursday** | Admin sets prices. Accounting generates supplier order. | Admin, Accounting |
| **Friday** | Supplier order submitted. | Accounting |
| **Saturday** | Goods arrive. Canteen begins fulfillment. | Canteen |
| **Sunday** | Fulfillment wrap-up. | Canteen |
| **Following Monday** | Accounting records payments. Flags unpaid. New cycle opens. | Accounting |

### Auto-Cutoff Logic
```php
function isCycleOpenForOrdering($cycle_id) {
    $cycle = getCycleById($cycle_id);
    $today = date('Y-m-d');
    $now = date('Y-m-d H:i:s');

    // Cycle must be 'open' AND today <= cutoff_date
    if ($cycle['status'] !== 'open') return false;
    if ($today > $cycle['cutoff_date']) return false;

    return true;
}
```

### Cycle Status Transitions
```
open → closed → pricing → priced → submitted → delivered → fulfilled → completed
```

---

## 11. SECURITY PLAN

| Security Measure | Implementation |
|-----------------|----------------|
| **Password Storage** | `md5()` with salt (PHP 5.6 safe; `password_hash` available but use md5+salt for max compat) |
| **Session Security** | `session_regenerate_id()` on login; timeout after 30 min idle |
| **SQL Injection** | ALL queries use `mysqli_real_escape_string()` or prepared statements |
| **XSS Prevention** | `htmlspecialchars()` on all output |
| **CSRF Protection** | Token in forms, validated on submit |
| **Role Enforcement** | Server-side check on EVERY page and AJAX endpoint |
| **Input Validation** | Server-side validation on all inputs (type, length, range) |
| **Activity Logging** | All critical actions logged to `po_activity_log` |
| **No Direct File Access** | Add `defined('ACCESS') or die()` pattern |

---

## 12. DEVELOPMENT PHASES & TIMELINE

### PHASE 1: Foundation (Days 1-3)
```
□ Set up folder structure
□ Create database tables (po_database_setup.sql)
□ Import into MySQL
□ Create config files (database.php, constants.php, session.php)
□ Create includes (header.php, sidebar.php, footer.php, functions.php)
□ Set up SB Admin template integration
□ Build login/logout system
□ Build role-based routing (index.php → dashboard per role)
```

### PHASE 2: Admin Module (Days 4-6)
```
□ Admin dashboard with stats
□ Category management (CRUD)
□ Item catalog management (CRUD)
□ Unit management
□ Cycle management (create, open, close)
□ Employee management (view, search)
```

### PHASE 3: Employee Module (Days 7-9)
```
□ Employee dashboard
□ Balance check (unpaid gate)
□ Pre-order form (dynamic item selection)
□ Order submission with validation
□ My Orders list
□ Order detail view
□ Edit order before cutoff
```

### PHASE 4: Pricing Module (Days 10-11)
```
□ Unpriced orders view
□ Price entry form (batch pricing)
□ Price-to-order linking logic
□ Order total computation
□ Price history view
□ Status updates (pending → priced)
```

### PHASE 5: Accounting Module (Days 12-14)
```
□ Accounting dashboard
□ Summary per employee
□ Summary per item (supplier order generation)
□ Summary per category
□ Supplier order creation
□ Payment recording
□ Balance management
□ Unpaid flagging
```

### PHASE 6: Canteen Module (Days 15-16)
```
□ Canteen dashboard
□ Fulfillment queue
□ Release confirmation (full/partial)
□ Fulfillment tracking
□ Status updates (delivered → fulfilled)
```

### PHASE 7: Polish & Testing (Days 17-19)
```
□ DataTables on all list pages
□ Export to CSV/Print
□ Activity log viewer
□ Error handling improvements
□ Edge case testing
□ Cross-browser testing
□ Performance optimization
□ Final security review
```

### PHASE 8: Deployment (Day 20)
```
□ Database backup
□ Deploy to XAMPP production
□ Create initial admin account
□ Create initial cycle
□ Add initial item catalog
□ User training documentation
```

---

## 13. TESTING PLAN

### Functional Tests

| # | Test Case | Expected Result |
|---|-----------|-----------------|
| 1 | Employee with unpaid balance tries to order | Blocked with clear message |
| 2 | Employee orders after cutoff | Blocked with cutoff message |
| 3 | Employee submits order with 0 items | Validation error |
| 4 | Employee submits duplicate order for same cycle | Show existing order for editing |
| 5 | Admin sets price for all items | All orders get price_id linked |
| 6 | Admin changes price after initial set | New price record created, old preserved |
| 7 | Old order references old price correctly | Order total uses price at time of pricing |
| 8 | Accounting generates supplier summary | Totals match sum of all employee orders |
| 9 | Canteen partially fulfills an order | Status shows "partial", remaining trackable |
| 10 | Payment recorded reduces balance | Balance updates, has_unpaid recalculated |
| 11 | Employee role cannot access admin pages | Redirected to unauthorized page |
| 12 | SQL injection attempt in search | Safely escaped, no error |
| 13 | Concurrent cycle creation | Unique constraint prevents duplicates |
| 14 | 500+ employees ordering in same cycle | Performance acceptable (<2s page load) |

### Data Integrity Tests
```
□ DELETE preorder → cascading items check
□ Price version chain unbroken
□ Balance = billed - paid (always accurate)
□ Cycle status matches order statuses
□ No orphan preorder_items without preorder
□ No preorder without valid cycle
□ No preorder without valid employee
```

---

## SUMMARY: WHAT MAKES THIS SYSTEM CLEAN & USER-FRIENDLY

| Aspect | How It's Achieved |
|--------|-------------------|
| **Clean Code** | Modular PHP files, reusable functions, max 200 lines per file |
| **Clean DB** | Prefixed tables (`po_`), proper indexes, foreign key relationships |
| **Easy to Maintain** | Logical folder structure, separated concerns, constants file |
| **User-Friendly** | Color-coded statuses, minimal clicks, clear error messages |
| **Traceable** | Full price history, activity logs, payment records |
| **Secure** | Role gates, prepared statements, session management |
| **PHP 5.6 Safe** | No modern PHP syntax, mysqli, traditional patterns |
| **Scalable** | 900+ employees supported, indexed queries, pagination |
| **Auditable** | Every price change versioned, every action logged |

---

**Next Step:** Start with Phase 1 — Create the database setup SQL file and foundation code.
