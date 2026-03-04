🔧 FIX THIS SYSTEM — SAFE SCAN, ANALYZE, PLAN, AND FIX PROTOCOL

You are required to fix this system safely and correctly.

Do NOT immediately modify anything.

Follow the process strictly in this exact order:

1️⃣ SCAN (READ-ONLY MODE FIRST)

Fully scan and understand the entire system before editing.

Analyze:

Frontend (UI, forms, tables, JS behavior)

Backend (PHP files, logic, includes, sessions)

Database (tables, columns, relationships, queries)

Identify:

How data flows (UI → PHP → Database → Return → Display)

File dependencies

Shared functions

Critical workflows

Entry points

Confirm:

No missing files

No broken includes

No circular references

No undefined variables

No duplicate logic

No incorrect database references

Do NOT edit anything yet.

2️⃣ ANALYZE PROBLEMS

If errors or inconsistencies are found:

Trace the full flow of the issue:

UI → Request → PHP → SQL → Response → UI

Identify the root cause only:

Logic issue?

Validation issue?

SQL mismatch?

Session problem?

Data inconsistency?

Structural issue?

Do NOT patch blindly.
Do NOT guess.
Do NOT apply temporary fixes.

3️⃣ PLAN FIX BEFORE TOUCHING CODE

Before modifying any file:

Clearly determine:

Which file needs change

Which exact lines need change

Why the issue happens

How to fix without affecting other components

How to prevent regression

Ensure the fix:

Will not break working features

Will not introduce new conflicts

Will not duplicate logic

Will not remove existing functionality

Only proceed once the fix is logically safe.

4️⃣ IMPLEMENT FIX SAFELY

When fixing:

Modify only necessary lines

Avoid rewriting whole files unless absolutely required

Keep code clean and readable

Remove duplicated logic

Simplify overly complex blocks

Maintain consistent naming

Keep structure organized

Ensure:

No conflicts introduced

No broken workflows

No removed features

No unintended side effects

Code must be:

Clean

Modular

Readable

Maintainable

5️⃣ VERIFY COMPLETE SYSTEM

After implementing fixes:

Test entire system:

All forms submit correctly

All CRUD operations work

No PHP errors or warnings

No JS console errors

No SQL errors

Search and filters working

All workflows intact

Re-test edge cases:

Empty input

Invalid input

Session expiration

Duplicate entries

6️⃣ FINAL CONFIRMATION

Confirm:

✔ System works correctly
✔ No broken features
✔ No conflicts
✔ No regression
✔ Clean and organized code
✔ Stable and safe

🔐 NON-NEGOTIABLE RULES

Never mass delete without WHERE clause

Never modify database structure without review

Never introduce unsafe SQL

Never break existing working logic

Always analyze before editing

Always verify after fixing

If needed, prioritize stability over aggressive refactoring.

The goal is:
Make the system fully working, clean, conflict-free, and stable — without breaking anything.


