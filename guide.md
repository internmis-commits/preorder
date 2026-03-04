🔎 FULL SYSTEM SAFE SCAN & FIX GUIDE (PHP 5.6.3 Compatible)
PHASE 1 — UNDERSTAND FIRST (NO EDITING YET)

Do NOT modify anything immediately.

Scan and understand the entire system structure:

Frontend (UI, forms, tables, JS behavior)

Backend (PHP files, controllers, processing logic)

Database (tables, relationships, foreign keys, triggers)

Identify:

Core workflows (how data flows from UI → PHP → DB → back to UI)

Dependencies between files

Reusable functions

Critical system components

Before editing anything, confirm:

No missing files

No broken includes

No undefined variables

No duplicate logic

No circular includes

No database conflicts

PHASE 2 — FRONTEND SCAN

Check:

Forms → correct method (POST/GET)?

Proper name attributes?

Input validation working?

JS errors in console?

Tables loading correct data?

Search and filters working?

Buttons triggering correct endpoints?

No broken UI layout?

Verify:

All UI elements properly connected to backend

No redundant JS

No inline messy scripts (move to reusable JS if needed)

PHASE 3 — BACKEND SCAN (PHP 5.6.3 SAFE)

Strict rules for compatibility:

✅ Use:

mysqli_*

PDO (without PHP 7+ features)

Traditional function syntax

❌ Avoid:

Null coalescing operator (??)

Scalar type declarations

Arrow functions

Return type hints

Strict types

Short array syntax if unsure ([]) → use array()

Namespaces if not structured properly

Check:

All includes correct

No deprecated PHP 7+ syntax

No fatal errors

No undefined indexes

Proper error handling

SQL injection protection (prepared statements)

Clean logic separation

PHASE 4 — DATABASE SCAN

Confirm correct database name

Verify:

Table structure

Column types

Indexes

Foreign key relationships

Ensure:

No orphan records

No duplicate primary keys

No broken foreign references

Test:

Insert

Update

Delete

Fetch

Make sure:

Queries match actual column names

No mismatch in data types

No unsafe raw SQL

PHASE 5 — PROBLEM IDENTIFICATION

If an issue is found:

Trace full data flow:
UI → PHP → SQL → Return → Display

Identify root cause:

Logic issue?

Validation issue?

SQL issue?

State inconsistency?

Session issue?

DO NOT patch blindly.

Fix only root cause.

PHASE 6 — SAFE FIX IMPLEMENTATION

When fixing:

Do not rewrite entire files unless necessary.

Refactor into smaller reusable functions.

Remove duplicated logic.

Simplify long code blocks.

Make functions readable and modular.

Keep file length manageable.

Use consistent naming conventions.

Ensure:

No new conflicts introduced

No feature regression

No functionality removed accidentally

PHASE 7 — STRUCTURE OPTIMIZATION

Reorganize system if needed:

✔ Separate:

Database connection

Logic processing

UI rendering

Utility functions

✔ Create:

Reusable helper functions

Common config file

Centralized DB connection

✔ Ensure:

Easy to edit

Easy to understand

Not overly long

Clean file structure

Logical folder organization

PHASE 8 — FINAL VERIFICATION

After fixes:

Test entire system from:

Frontend

Backend

Database

Verify:

All CRUD working

No console errors

No PHP warnings

No SQL errors

All workflows intact

Re-test edge cases.

Confirm:
✔ Everything working correctly
✔ No broken features
✔ No compatibility issues
✔ Fully PHP 5.6.3 compatible
✔ System safe and stable

🔐 SAFETY RULES (NON-NEGOTIABLE)

Never edit production database without backup.

Never mass delete without WHERE condition.

Never modify DB schema without review.

Always analyze before touching code.

Always verify after changes.

💡 Optional Add-On Prompt Version (Short Version)

If you want shorter reusable version:

Fully scan and understand the entire system first before editing anything. Analyze frontend, backend, and database structure. Identify dependencies and workflows. Ensure no conflicts or broken logic. Fix issues safely at root cause only. Maintain PHP 5.6.3 compatibility. Refactor code to be modular, readable, reusable, and easy to maintain. Avoid long messy files. Verify everything after changes. Ensure no regression and full system stability.