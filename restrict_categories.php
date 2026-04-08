<?php
/**
 * restrict_categories.php
 *
 * Enforces allowed pre-order categories to: Meat, Fish, Vegetables.
 *
 * Default mode is dry-run (pre-scan only, no data changes).
 * Execute mode applies safe archival/reassignment and category cleanup.
 *
 * Usage:
 *   php restrict_categories.php
 *   php restrict_categories.php --dry-run
 *   php restrict_categories.php --execute
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

if (php_sapi_name() !== 'cli') {
    echo "This script must be run from CLI.\n";
    exit(1);
}

$ALLOWED = array(
    1 => 'Meat',
    2 => 'Fish',
    3 => 'Vegetables'
);
$ALLOWED_LOWER = array('meat', 'fish', 'vegetables');
$FALLBACK_CATEGORY_ID = 3; // Vegetables

$argvList = isset($_SERVER['argv']) ? $_SERVER['argv'] : array();
$execute = in_array('--execute', $argvList, true);
$dryRun = !$execute;

$startedAt = date('Y-m-d H:i:s');
$timestampTag = date('Ymd_His');
$reportDir = __DIR__ . '/reports';
$reportFile = $reportDir . '/database_cleanup_report_' . $timestampTag . '.txt';
$jsonReportFile = $reportDir . '/database_cleanup_report_' . $timestampTag . '.json';

if (!is_dir($reportDir)) {
    @mkdir($reportDir, 0777, true);
}

function out($line) {
    echo $line . "\n";
}

function q_all($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if ($result === false) {
        return array();
    }

    $rows = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_free_result($result);
    return $rows;
}

function q_one($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if ($result === false) {
        return null;
    }
    $row = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    return $row;
}

function q_exec($conn, $sql) {
    $ok = mysqli_query($conn, $sql);
    if ($ok === false) {
        throw new Exception('SQL error: ' . mysqli_error($conn) . ' | Query: ' . $sql);
    }
    return $ok;
}

function esc_sql($conn, $s) {
    return mysqli_real_escape_string($conn, $s);
}

function normalize_name($name) {
    return strtolower(trim($name));
}

function build_code_dependency_scan($rootPath) {
    $matches = array();
    $targets = array('po_categories', 'category_id', 'category_name', 'get_active_categories', 'selectCategory');

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($rootPath, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($it as $fileInfo) {
        if (!$fileInfo->isFile()) {
            continue;
        }

        $path = $fileInfo->getPathname();
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, array('php', 'js', 'sql', 'md'), true)) {
            continue;
        }

        if (strpos($path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR) !== false) {
            continue;
        }

        $content = @file_get_contents($path);
        if ($content === false || $content === '') {
            continue;
        }

        $found = array();
        foreach ($targets as $token) {
            if (stripos($content, $token) !== false) {
                $found[] = $token;
            }
        }

        if (!empty($found)) {
            $matches[] = array(
                'file' => str_replace($rootPath . DIRECTORY_SEPARATOR, '', $path),
                'tokens' => $found
            );
        }
    }

    return $matches;
}

function get_schema_scan($conn) {
    $dbNameRow = q_one($conn, 'SELECT DATABASE() AS db_name');
    $dbName = $dbNameRow ? $dbNameRow['db_name'] : '';

    $tablesWithCategoryColumns = q_all(
        $conn,
        "SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = '" . esc_sql($conn, $dbName) . "'
           AND (COLUMN_NAME LIKE '%category%' OR COLUMN_NAME IN ('category_id', 'item_id'))
         ORDER BY TABLE_NAME, ORDINAL_POSITION"
    );

    $foreignKeys = q_all(
        $conn,
        "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME, CONSTRAINT_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = '" . esc_sql($conn, $dbName) . "'
           AND REFERENCED_TABLE_NAME IS NOT NULL
           AND (
                REFERENCED_TABLE_NAME IN ('po_categories', 'po_items')
                OR COLUMN_NAME IN ('category_id', 'item_id')
           )
         ORDER BY TABLE_NAME, COLUMN_NAME"
    );

    return array(
        'database' => $dbName,
        'category_related_columns' => $tablesWithCategoryColumns,
        'foreign_keys' => $foreignKeys
    );
}

function get_reference_counts_for_item($conn, $itemId) {
    $itemId = (int)$itemId;
    $tables = array(
        array('table' => 'po_preorder_items', 'column' => 'item_id', 'label' => 'order records'),
        array('table' => 'po_prices', 'column' => 'item_id', 'label' => 'price history'),
        array('table' => 'po_supplier_order_items', 'column' => 'item_id', 'label' => 'supplier order records')
    );

    $counts = array();
    $total = 0;

    foreach ($tables as $cfg) {
        $row = q_one(
            $conn,
            "SELECT COUNT(*) AS cnt FROM `" . $cfg['table'] . "` WHERE `" . $cfg['column'] . "` = " . $itemId
        );
        $cnt = $row ? (int)$row['cnt'] : 0;
        $counts[$cfg['table']] = $cnt;
        $total += $cnt;
    }

    return array(
        'counts' => $counts,
        'total' => $total,
        'is_referenced' => $total > 0
    );
}

function collect_current_state($conn, $allowedLower) {
    $categories = q_all(
        $conn,
        "SELECT id, category_name, description, status, sort_order, date_created
         FROM po_categories
         ORDER BY id"
    );

    $items = q_all(
        $conn,
        "SELECT i.id, i.item_code, i.item_name, i.category_id, i.status, i.description,
                c.category_name
         FROM po_items i
         LEFT JOIN po_categories c ON c.id = i.category_id
         ORDER BY i.id"
    );

    $detected = array();
    $toRemove = array();
    $missingAllowed = array();

    foreach ($categories as $cat) {
        $detected[] = $cat['category_name'];
        $normalized = normalize_name($cat['category_name']);
        if (!in_array($normalized, $allowedLower, true)) {
            $toRemove[] = $cat;
        }
    }

    $presentAllowed = array();
    foreach ($categories as $cat) {
        $presentAllowed[] = normalize_name($cat['category_name']);
    }

    foreach (array('meat', 'fish', 'vegetables') as $required) {
        if (!in_array($required, $presentAllowed, true)) {
            $missingAllowed[] = $required;
        }
    }

    $keepItems = array();
    $markItems = array();
    foreach ($items as $item) {
        $normalized = normalize_name($item['category_name']);
        if (in_array($normalized, $allowedLower, true)) {
            $keepItems[] = $item;
        } else {
            $markItems[] = $item;
        }
    }

    return array(
        'categories' => $categories,
        'items' => $items,
        'detected_category_names' => $detected,
        'categories_to_remove' => $toRemove,
        'missing_allowed_categories' => $missingAllowed,
        'keep_items' => $keepItems,
        'mark_items' => $markItems
    );
}

function append_archive_note($oldDesc, $oldCategory) {
    $note = '[ARCHIVED ' . date('Y-m-d') . ' from ' . $oldCategory . ' by category cleanup]';
    $oldDesc = trim((string)$oldDesc);
    if ($oldDesc === '') {
        return $note;
    }
    if (strpos($oldDesc, $note) !== false) {
        return $oldDesc;
    }
    return $oldDesc . ' ' . $note;
}

function ensure_canonical_categories($conn, $allowedMap, &$actions) {
    $existing = q_all($conn, "SELECT id, category_name FROM po_categories ORDER BY id");
    $idToName = array();
    $nameToId = array();

    foreach ($existing as $row) {
        $id = (int)$row['id'];
        $norm = normalize_name($row['category_name']);
        $idToName[$id] = $row['category_name'];
        if (!isset($nameToId[$norm])) {
            $nameToId[$norm] = $id;
        }
    }

    $maxIdRow = q_one($conn, "SELECT COALESCE(MAX(id), 0) AS max_id FROM po_categories");
    $tmpId = $maxIdRow ? ((int)$maxIdRow['max_id'] + 1000) : 1000;

    foreach ($allowedMap as $targetId => $targetName) {
        $targetNorm = normalize_name($targetName);

        if (isset($idToName[(int)$targetId])) {
            $occupiedNorm = normalize_name($idToName[(int)$targetId]);
            if ($occupiedNorm !== $targetNorm) {
                q_exec($conn, "UPDATE po_categories SET id = " . (int)$tmpId . " WHERE id = " . (int)$targetId);
                q_exec($conn, "UPDATE po_items SET category_id = " . (int)$tmpId . " WHERE category_id = " . (int)$targetId);
                $actions[] = "Moved blocking category ID " . (int)$targetId . " to temporary ID " . (int)$tmpId;
                $idToName[(int)$tmpId] = $idToName[(int)$targetId];
                unset($idToName[(int)$targetId]);
                $tmpId++;
            }
        }

        $existingRow = q_one(
            $conn,
            "SELECT id FROM po_categories WHERE LOWER(TRIM(category_name)) = '" . esc_sql($conn, $targetNorm) . "' ORDER BY id LIMIT 1"
        );

        if ($existingRow) {
            $sourceId = (int)$existingRow['id'];
            if ($sourceId !== (int)$targetId) {
                q_exec($conn, "UPDATE po_categories SET id = " . (int)$targetId . " WHERE id = " . (int)$sourceId);
                q_exec($conn, "UPDATE po_items SET category_id = " . (int)$targetId . " WHERE category_id = " . (int)$sourceId);
                $actions[] = "Remapped category '" . $targetName . "' from ID " . $sourceId . " to ID " . (int)$targetId;
            }

            q_exec(
                $conn,
                "UPDATE po_categories
                 SET category_name = '" . esc_sql($conn, $targetName) . "',
                     status = 1,
                     sort_order = " . (int)$targetId . "
                 WHERE id = " . (int)$targetId
            );
        } else {
            q_exec(
                $conn,
                "INSERT INTO po_categories (id, category_name, description, status, sort_order, date_created)
                 VALUES (" . (int)$targetId . ", '" . esc_sql($conn, $targetName) . "',
                         'Auto-created required category', 1, " . (int)$targetId . ", NOW())"
            );
            $actions[] = "Created missing required category '" . $targetName . "' with ID " . (int)$targetId;
        }

        $dupes = q_all(
            $conn,
            "SELECT id FROM po_categories
             WHERE LOWER(TRIM(category_name)) = '" . esc_sql($conn, $targetNorm) . "'
               AND id <> " . (int)$targetId
        );

        foreach ($dupes as $dup) {
            $dupId = (int)$dup['id'];
            q_exec($conn, "UPDATE po_items SET category_id = " . (int)$targetId . " WHERE category_id = " . $dupId);
            q_exec($conn, "DELETE FROM po_categories WHERE id = " . $dupId);
            $actions[] = "Merged duplicate category ID " . $dupId . " into ID " . (int)$targetId;
        }
    }

    q_exec($conn, "ALTER TABLE po_categories AUTO_INCREMENT = 4");
}

function run_integrity_checks($conn) {
    $checks = array();

    $checks['orphan_item_category_refs'] = (int)(q_one(
        $conn,
        "SELECT COUNT(*) AS cnt
         FROM po_items i
         LEFT JOIN po_categories c ON c.id = i.category_id
         WHERE c.id IS NULL"
    )['cnt']);

    $checks['null_category_values'] = (int)(q_one(
        $conn,
        "SELECT COUNT(*) AS cnt FROM po_items WHERE category_id IS NULL"
    )['cnt']);

    $checks['remaining_categories_count'] = (int)(q_one(
        $conn,
        "SELECT COUNT(*) AS cnt FROM po_categories"
    )['cnt']);

    $remainingNames = q_all(
        $conn,
        "SELECT id, category_name FROM po_categories ORDER BY id"
    );
    $checks['remaining_categories'] = $remainingNames;

    return $checks;
}

function build_report_text($report) {
    $lines = array();

    $lines[] = 'Database Cleanup Report';
    $lines[] = 'Generated At: ' . $report['meta']['generated_at'];
    $lines[] = 'Mode: ' . $report['meta']['mode'];
    $lines[] = '';

    $lines[] = 'Allowed Categories:';
    foreach ($report['analysis']['allowed_categories'] as $cat) {
        $lines[] = '- ' . $cat;
    }
    $lines[] = '';

    $lines[] = 'Detected Categories:';
    foreach ($report['analysis']['detected_categories'] as $cat) {
        $lines[] = '- ' . $cat;
    }
    $lines[] = '';

    $lines[] = 'Categories to Remove:';
    if (empty($report['analysis']['categories_to_remove'])) {
        $lines[] = '- (none)';
    } else {
        foreach ($report['analysis']['categories_to_remove'] as $cat) {
            $lines[] = '- ' . $cat['category_name'] . ' (id=' . $cat['id'] . ')';
        }
    }
    $lines[] = '';

    $lines[] = 'Missing Required Categories (before validation):';
    if (empty($report['analysis']['missing_allowed_categories'])) {
        $lines[] = '- (none)';
    } else {
        foreach ($report['analysis']['missing_allowed_categories'] as $cat) {
            $lines[] = '- ' . $cat;
        }
    }
    $lines[] = '';

    $lines[] = 'Temporary Item Removal List:';
    if (empty($report['analysis']['item_removal_candidates'])) {
        $lines[] = '- (none)';
    } else {
        foreach ($report['analysis']['item_removal_candidates'] as $item) {
            $lines[] = '- ' . $item['item_name'] . ' (id=' . $item['id'] . ', category=' . $item['category_name'] . ', referenced=' . ($item['referenced'] ? 'yes' : 'no') . ')';
        }
    }
    $lines[] = '';

    $lines[] = 'Dependency Scan Summary:';
    $lines[] = '- Category-related DB columns: ' . count($report['analysis']['schema_scan']['category_related_columns']);
    $lines[] = '- Category/item foreign keys: ' . count($report['analysis']['schema_scan']['foreign_keys']);
    $lines[] = '- Backend/API/Frontend files referencing categories: ' . count($report['analysis']['code_dependencies']);
    $lines[] = '';

    $lines[] = 'Archived Items:';
    if (empty($report['execution']['archived_items'])) {
        $lines[] = '- (none)';
    } else {
        foreach ($report['execution']['archived_items'] as $item) {
            $lines[] = '- ' . $item['item_name'] . ' (id=' . $item['id'] . ', old_category=' . $item['old_category'] . ', referenced=' . ($item['referenced'] ? 'yes' : 'no') . ')';
        }
    }
    $lines[] = '';

    $lines[] = 'Removed Categories:';
    if (empty($report['execution']['removed_categories'])) {
        $lines[] = '- (none)';
    } else {
        foreach ($report['execution']['removed_categories'] as $cat) {
            $lines[] = '- ' . $cat['category_name'] . ' (id=' . $cat['id'] . ')';
        }
    }
    $lines[] = '';

    $lines[] = 'Remaining Categories:';
    foreach ($report['post_check']['remaining_categories'] as $cat) {
        $lines[] = '- ' . $cat['id'] . ' | ' . $cat['category_name'];
    }
    $lines[] = '';

    $lines[] = 'System Status: ' . $report['meta']['system_status'];

    return implode("\n", $lines) . "\n";
}

$report = array(
    'meta' => array(
        'generated_at' => date('Y-m-d H:i:s'),
        'mode' => $dryRun ? 'DRY-RUN' : 'EXECUTE',
        'system_status' => 'PENDING'
    ),
    'analysis' => array(
        'allowed_categories' => array_values($ALLOWED),
        'detected_categories' => array(),
        'categories_to_remove' => array(),
        'missing_allowed_categories' => array(),
        'items_keep_count' => 0,
        'items_mark_for_removal_count' => 0,
        'item_removal_candidates' => array(),
        'schema_scan' => array(),
        'code_dependencies' => array()
    ),
    'execution' => array(
        'actions' => array(),
        'archived_items' => array(),
        'removed_categories' => array(),
        'error' => null
    ),
    'post_check' => array(
        'orphan_item_category_refs' => null,
        'null_category_values' => null,
        'remaining_categories_count' => null,
        'remaining_categories' => array()
    )
);

try {
    out('=== Category Restriction Task ===');
    out('Start time: ' . $startedAt);
    out('Mode: ' . ($dryRun ? 'DRY-RUN (analysis only)' : 'EXECUTE (will modify database)'));
    out('');

    // 1) Pre-scan phase (no modification)
    $state = collect_current_state($conn, $ALLOWED_LOWER);
    $report['analysis']['detected_categories'] = $state['detected_category_names'];
    $report['analysis']['categories_to_remove'] = $state['categories_to_remove'];
    $report['analysis']['missing_allowed_categories'] = $state['missing_allowed_categories'];
    $report['analysis']['items_keep_count'] = count($state['keep_items']);
    $report['analysis']['items_mark_for_removal_count'] = count($state['mark_items']);

    foreach ($state['mark_items'] as $item) {
        $refs = get_reference_counts_for_item($conn, $item['id']);
        $report['analysis']['item_removal_candidates'][] = array(
            'id' => (int)$item['id'],
            'item_code' => $item['item_code'],
            'item_name' => $item['item_name'],
            'category_id' => (int)$item['category_id'],
            'category_name' => $item['category_name'] ? $item['category_name'] : 'UNKNOWN',
            'referenced' => $refs['is_referenced'],
            'reference_counts' => $refs['counts']
        );
    }

    $report['analysis']['schema_scan'] = get_schema_scan($conn);
    $report['analysis']['code_dependencies'] = build_code_dependency_scan(__DIR__);

    out('Allowed categories: Meat, Fish, Vegetables');
    out('Detected categories: ' . count($report['analysis']['detected_categories']));
    out('Categories to remove: ' . count($report['analysis']['categories_to_remove']));
    out('Items to keep: ' . $report['analysis']['items_keep_count']);
    out('Items marked for removal/archive: ' . $report['analysis']['items_mark_for_removal_count']);
    out('');

    if ($dryRun) {
        $post = run_integrity_checks($conn);
        $report['post_check'] = $post;
        $report['meta']['system_status'] = 'OK (DRY-RUN ONLY)';

        $txt = build_report_text($report);
        file_put_contents($reportFile, $txt);
        file_put_contents($jsonReportFile, json_encode($report, JSON_PRETTY_PRINT));

        out('Dry-run complete. No database changes made.');
        out('Report saved: ' . $reportFile);
        out('JSON report: ' . $jsonReportFile);
        exit(0);
    }

    // 2) Execution phase (transaction)
    db_begin_transaction($conn);

    // Ensure required categories exist and are canonical IDs 1..3
    ensure_canonical_categories($conn, $ALLOWED, $report['execution']['actions']);

    $disallowed = q_all(
        $conn,
        "SELECT id, category_name
         FROM po_categories
         WHERE LOWER(TRIM(category_name)) NOT IN ('meat', 'fish', 'vegetables')
         ORDER BY id"
    );

    if (!empty($disallowed)) {
        $idList = array();
        foreach ($disallowed as $cat) {
            $idList[] = (int)$cat['id'];
        }

        $itemsToArchive = q_all(
            $conn,
            "SELECT i.id, i.item_name, i.item_code, i.category_id, i.status, i.description,
                    c.category_name
             FROM po_items i
             LEFT JOIN po_categories c ON c.id = i.category_id
             WHERE i.category_id IN (" . implode(',', $idList) . ")
             ORDER BY i.id"
        );

        foreach ($itemsToArchive as $item) {
            $refs = get_reference_counts_for_item($conn, $item['id']);
            $oldCategory = $item['category_name'] ? $item['category_name'] : 'UNKNOWN';
            $newDesc = append_archive_note($item['description'], $oldCategory);

            q_exec(
                $conn,
                "UPDATE po_items
                 SET status = 0,
                     category_id = " . (int)$FALLBACK_CATEGORY_ID . ",
                     description = '" . esc_sql($conn, $newDesc) . "',
                     date_updated = NOW()
                 WHERE id = " . (int)$item['id']
            );

            $report['execution']['archived_items'][] = array(
                'id' => (int)$item['id'],
                'item_code' => $item['item_code'],
                'item_name' => $item['item_name'],
                'old_category' => $oldCategory,
                'new_category_id' => (int)$FALLBACK_CATEGORY_ID,
                'referenced' => $refs['is_referenced'],
                'reference_counts' => $refs['counts']
            );
        }

        foreach ($disallowed as $cat) {
            $rowCnt = q_one($conn, "SELECT COUNT(*) AS cnt FROM po_items WHERE category_id = " . (int)$cat['id']);
            $remaining = $rowCnt ? (int)$rowCnt['cnt'] : 0;
            if ($remaining > 0) {
                throw new Exception('Category ID ' . (int)$cat['id'] . ' still has ' . $remaining . ' item references.');
            }

            q_exec($conn, "DELETE FROM po_categories WHERE id = " . (int)$cat['id']);
            $report['execution']['removed_categories'][] = array(
                'id' => (int)$cat['id'],
                'category_name' => $cat['category_name']
            );
        }
    }

    // Lock final category definitions and order
    q_exec($conn, "UPDATE po_categories SET category_name = 'Meat', status = 1, sort_order = 1 WHERE id = 1");
    q_exec($conn, "UPDATE po_categories SET category_name = 'Fish', status = 1, sort_order = 2 WHERE id = 2");
    q_exec($conn, "UPDATE po_categories SET category_name = 'Vegetables', status = 1, sort_order = 3 WHERE id = 3");

    // Remove anything beyond canonical 3 as final safeguard
    $leftover = q_all(
        $conn,
        "SELECT id, category_name FROM po_categories WHERE id NOT IN (1,2,3) ORDER BY id"
    );
    foreach ($leftover as $cat) {
        $cnt = q_one($conn, "SELECT COUNT(*) AS cnt FROM po_items WHERE category_id = " . (int)$cat['id']);
        if ($cnt && (int)$cnt['cnt'] > 0) {
            throw new Exception('Unexpected leftover category with items: ' . $cat['category_name']);
        }
        q_exec($conn, "DELETE FROM po_categories WHERE id = " . (int)$cat['id']);
        $report['execution']['removed_categories'][] = array(
            'id' => (int)$cat['id'],
            'category_name' => $cat['category_name']
        );
    }

    $post = run_integrity_checks($conn);
    $report['post_check'] = $post;

    // Final validation: exactly three required categories with expected IDs.
    $okFinal = (
        (int)$post['orphan_item_category_refs'] === 0 &&
        (int)$post['null_category_values'] === 0 &&
        (int)$post['remaining_categories_count'] === 3
    );

    $expected = array(
        array('id' => 1, 'category_name' => 'Meat'),
        array('id' => 2, 'category_name' => 'Fish'),
        array('id' => 3, 'category_name' => 'Vegetables')
    );

    if ($okFinal) {
        for ($i = 0; $i < 3; $i++) {
            if (!isset($post['remaining_categories'][$i])) {
                $okFinal = false;
                break;
            }
            $actual = $post['remaining_categories'][$i];
            if ((int)$actual['id'] !== (int)$expected[$i]['id'] || normalize_name($actual['category_name']) !== normalize_name($expected[$i]['category_name'])) {
                $okFinal = false;
                break;
            }
        }
    }

    if (!$okFinal) {
        throw new Exception('Final integrity check failed: categories are not exactly [1=Meat, 2=Fish, 3=Vegetables].');
    }

    db_commit($conn);
    $report['meta']['system_status'] = 'OK';

    $txt = build_report_text($report);
    file_put_contents($reportFile, $txt);
    file_put_contents($jsonReportFile, json_encode($report, JSON_PRETTY_PRINT));

    out('Execution complete. Database updated successfully.');
    out('Report saved: ' . $reportFile);
    out('JSON report: ' . $jsonReportFile);
    exit(0);
} catch (Exception $e) {
    if ($execute) {
        db_rollback($conn);
    }

    $report['execution']['error'] = $e->getMessage();
    $report['meta']['system_status'] = 'FAILED';

    $txt = build_report_text($report) . "\nError: " . $e->getMessage() . "\n";
    @file_put_contents($reportFile, $txt);
    @file_put_contents($jsonReportFile, json_encode($report, JSON_PRETTY_PRINT));

    out('ERROR: ' . $e->getMessage());
    out('Rollback complete (if execute mode was used).');
    out('Failure report saved: ' . $reportFile);
    exit(1);
}
