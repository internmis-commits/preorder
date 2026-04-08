# Burlington Pre-Order System

PHP/MySQL pre-order management system for Burlington operations, covering employee ordering, cycle management, supplier ordering, delivery actuals, pricing, billing, payments, and reporting.

## Stack

- PHP 5.6.3
- MySQL / MariaDB
- XAMPP on Windows
- Bootstrap 5 / SB Admin UI

## Main Modules

- Employee pre-ordering
- Weekly cycle management
- Supplier order generation
- Delivery recording and finalization
- Price setup and price history
- Billing and payment tracking
- Accounting and monitoring reports

## Local Setup

1. Copy the project into `C:\xampp\htdocs\pre-order2`.
2. Create the `preorder` database.
3. Import `sql/po_database_setup.sql`.
4. Apply any needed files in `sql/migrations/`.
5. Optionally copy `config/db_credentials.sample.php` to `config/db_credentials.php` and set local credentials.
6. Open `http://localhost/pre-order2`.

## Notes

- Runtime reports and local backups are excluded from version control.
- Production credentials should be stored only in `config/db_credentials.php`, which is gitignored.