# Category Restriction Runbook

This runbook enforces allowed pre-order categories to only:

- Meat
- Fish
- Vegetables

Script: `restrict_categories.php`

## Safety Model

1. Dry-run is default (no DB write).
2. Full pre-scan report is generated first.
3. Execute mode runs in a single DB transaction.
4. Non-allowed items are archived (`status = 0`) and reassigned to Vegetables (`category_id = 3`) to prevent orphaned category references.
5. Non-allowed categories are removed only after item reassignment.
6. Final integrity checks must pass before commit.

## Commands

Dry-run analysis only:

```bash
php restrict_categories.php
```

Explicit dry-run:

```bash
php restrict_categories.php --dry-run
```

Execute cleanup:

```bash
php restrict_categories.php --execute
```

## Output Reports

Reports are written to `reports/`:

- `database_cleanup_report_YYYYMMDD_HHMMSS.txt`
- `database_cleanup_report_YYYYMMDD_HHMMSS.json`

These include:

- Allowed categories
- Detected categories
- Categories to remove
- Archived items
- Removed categories
- Remaining categories
- System status

## Notes

- Script is CLI-only.
- Script targets the `preorder` database via current `config/database.php`.
- If execution fails, transaction is rolled back automatically.
