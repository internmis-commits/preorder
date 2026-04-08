<?php
/**
 * Price History — View price change history per item
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_accounting();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// --- All active items for dropdown ---
$all_items = get_all_items_admin($conn);

// --- GET params ---
$selected_item_id = isset($_GET['item_id']) ? (int)$_GET['item_id'] : 0;
$limit            = isset($_GET['limit'])   ? (int)$_GET['limit']   : 20;
if ($limit <= 0 || $limit > 200) {
    $limit = 20;
}

$history      = array();
$selected_item = null;

$item_filter_options = array();
foreach ($all_items as $itm) {
    $item_label = '[' . $itm['item_code'] . '] ' . $itm['item_name'];
    if ((int)$itm['status'] === 0) {
        $item_label .= ' (Inactive)';
    }
    $item_filter_options[] = array(
        'id' => (int)$itm['id'],
        'label' => $item_label
    );
}

if ($selected_item_id > 0) {
    // Verify item exists
    foreach ($all_items as $itm) {
        if ((int)$itm['id'] === $selected_item_id) {
            $selected_item = $itm;
            break;
        }
    }
    if ($selected_item) {
        $history = get_item_price_history($conn, $selected_item_id, $limit);
    }
}

$selected_item_label = '';
if ($selected_item) {
    $selected_item_label = '[' . $selected_item['item_code'] . '] ' . $selected_item['item_name'];
    if ((int)$selected_item['status'] === 0) {
        $selected_item_label .= ' (Inactive)';
    }
}

$page_title   = 'Price History';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'acct_price_history';

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-history me-2"></i>Price History
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../../accounting/dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item"><a href="set_prices.php">Pricing</a></li>
    <li class="breadcrumb-item active">Price History</li>
</ol>

<!-- Filter Form -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div><i class="fas fa-filter me-1"></i> Filter</div>
        <a href="export_price_history.php?scope=global" class="btn btn-success btn-sm">
            <i class="fas fa-file-excel me-1"></i> Export All Price History
        </a>
    </div>
    <div class="card-body">
        <form method="get" action="price_history.php" class="row g-3 align-items-end" id="priceHistoryFilterForm">
            <div class="col-md-6">
                <label for="item_search" class="form-label">Item</label>
                <input type="hidden" name="item_id" id="item_id" value="<?php echo (int)$selected_item_id; ?>">
                <div class="position-relative">
                    <div class="input-group">
                        <input type="text"
                               id="item_search"
                               class="form-control"
                               placeholder="Type or select an item"
                               autocomplete="off"
                               value="<?php echo esc($selected_item_label); ?>">
                        <button type="button"
                                class="btn btn-outline-secondary"
                                id="btnToggleItemSearch"
                                title="Show all items"
                                aria-label="Show all items">
                            <i class="fas fa-chevron-down"></i>
                        </button>
                    </div>
                    <div id="itemSuggestions"
                         class="list-group position-absolute top-100 start-0 w-100 shadow-sm d-none"
                         style="z-index: 1050; max-height: 240px; overflow-y: auto;"></div>
                </div>
            </div>
            <div class="col-md-3">
                <label for="limit" class="form-label">Show last</label>
                <select name="limit" id="limit" class="form-select">
                    <?php foreach (array(10, 20, 50, 100, 200) as $lv): ?>
                        <option value="<?php echo $lv; ?>" <?php echo ($limit === $lv) ? 'selected' : ''; ?>>
                            <?php echo $lv; ?> records
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-search me-1"></i> View History
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($selected_item_id > 0): ?>

    <?php if (!$selected_item): ?>
        <div class="alert alert-warning">Item not found.</div>
    <?php elseif (empty($history)): ?>
        <div class="alert alert-info">
            No price records found for <strong><?php echo esc($selected_item['item_name']); ?></strong>.
        </div>
    <?php else: ?>
        <!-- Summary bar -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">
                <i class="fas fa-tag me-1 text-primary"></i>
                <?php echo esc($selected_item['item_name']); ?>
                <span class="text-muted fw-normal small">(<?php echo esc($selected_item['item_code']); ?>)</span>
            </h5>
            <span class="badge bg-secondary"><?php echo count($history); ?> record(s)</span>
        </div>

        <!-- Price History Table -->
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-table me-1"></i> Price Change Log
            </div>
            <div class="card-body p-3">
                <a href="export_price_history.php?scope=item&amp;item_id=<?php echo (int)$selected_item_id; ?>&amp;limit=<?php echo (int)$limit; ?>"
                   id="btnItemHistoryExport"
                   class="btn btn-success btn-sm d-none">
                    <i class="fas fa-file-excel me-1"></i> Export to Excel
                </a>
                <table id="historyTable" class="table table-hover table-bordered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Cycle</th>
                            <th>Cycle Start</th>
                            <th class="text-end">Price</th>
                            <th>Date Set</th>
                            <th>Set By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $history_count = count($history);
                        for ($idx = 0; $idx < $history_count; $idx++):
                            $row = $history[$idx];
                            $row_num = $idx + 1;
                            $is_latest = ($idx === 0);
                            $price_change = '';
                            $next_older_row = ($idx + 1 < $history_count) ? $history[$idx + 1] : null;
                            if ($next_older_row !== null) {
                                if ((float)$row['price'] > (float)$next_older_row['price']) {
                                    $price_change = '<i class="fas fa-arrow-up text-success ms-1" title="Higher than next entry"></i>';
                                } elseif ((float)$row['price'] < (float)$next_older_row['price']) {
                                    $price_change = '<i class="fas fa-arrow-down text-danger ms-1" title="Lower than next entry"></i>';
                                }
                            }
                        ?>
                        <tr <?php echo $is_latest ? 'class="table-primary fw-bold"' : ''; ?>>
                            <td><?php echo $row_num; ?></td>
                            <td><?php echo esc($row['cycle_code']); ?></td>
                            <td><?php echo esc($row['start_date']); ?></td>
                            <td class="text-end">
                                <?php echo format_peso($row['price']); ?>
                                <?php echo $price_change; ?>
                            </td>
                            <td><?php echo esc($row['date_set'] ? $row['date_set'] : '—'); ?></td>
                            <td class="text-muted small"><?php echo !empty($row['set_by_name']) ? esc($row['set_by_name']) : '—'; ?></td>
                        </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <p class="text-muted small">
            <i class="fas fa-info-circle me-1"></i>
            Rows shown newest-first. <strong>Highlighted row</strong> is the most recent price entry.
            Arrows indicate price change relative to the next-older entry.
        </p>

    <?php endif; ?>

<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var table = document.getElementById('historyTable');
    var exportBtn = document.getElementById('btnItemHistoryExport');
    var itemInput = document.getElementById('item_search');
    var itemHidden = document.getElementById('item_id');
    var itemSuggestions = document.getElementById('itemSuggestions');
    var toggleItemBtn = document.getElementById('btnToggleItemSearch');
    var filterForm = document.getElementById('priceHistoryFilterForm');
    var itemOptions = <?php echo json_encode($item_filter_options); ?>;

    function findParentByClass(node, className) {
        while (node) {
            if (node.classList && node.classList.contains(className)) {
                return node;
            }
            node = node.parentNode;
        }
        return null;
    }

    function hideItemSuggestions() {
        if (!itemSuggestions) {
            return;
        }
        itemSuggestions.classList.add('d-none');
        itemSuggestions.innerHTML = '';
    }

    function renderItemSuggestions(query, showAll) {
        if (!itemSuggestions) {
            return;
        }

        var normalized = (query || '').toLowerCase().replace(/^\s+|\s+$/g, '');
        var matches = [];
        var i;

        for (i = 0; i < itemOptions.length; i++) {
            if (showAll || normalized === '' || itemOptions[i].label.toLowerCase().indexOf(normalized) !== -1) {
                matches.push(itemOptions[i]);
            }
        }

        itemSuggestions.innerHTML = '';
        if (!matches.length) {
            hideItemSuggestions();
            return;
        }

        for (i = 0; i < matches.length; i++) {
            var optionBtn = document.createElement('button');
            optionBtn.type = 'button';
            optionBtn.className = 'list-group-item list-group-item-action';
            optionBtn.setAttribute('data-id', matches[i].id);
            optionBtn.textContent = matches[i].label;
            itemSuggestions.appendChild(optionBtn);
        }

        itemSuggestions.classList.remove('d-none');
    }

    function selectItemOption(id, label) {
        if (itemHidden) {
            itemHidden.value = id;
        }
        if (itemInput) {
            itemInput.value = label;
        }
        hideItemSuggestions();
    }

    function parseDateSetValue(value) {
        if (!value || value === '—') {
            return 0;
        }
        var normalized = String(value).replace(' ', 'T');
        var parsed = new Date(normalized);
        return isNaN(parsed.getTime()) ? 0 : parsed.getTime();
    }

    function sortHistoryTableByDateDesc(tableEl) {
        if (!tableEl || !tableEl.tBodies || !tableEl.tBodies.length) {
            return;
        }

        var tbody = tableEl.tBodies[0];
        var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
        rows.sort(function(a, b) {
            var aCells = a.querySelectorAll('td');
            var bCells = b.querySelectorAll('td');
            var aTime = aCells[4] ? parseDateSetValue(aCells[4].textContent.trim()) : 0;
            var bTime = bCells[4] ? parseDateSetValue(bCells[4].textContent.trim()) : 0;
            return bTime - aTime;
        });

        for (var i = 0; i < rows.length; i++) {
            var firstCell = rows[i].querySelector('td:first-child');
            if (firstCell) {
                firstCell.textContent = (i + 1);
            }
            if (i === 0) {
                rows[i].classList.add('table-primary', 'fw-bold');
            } else {
                rows[i].classList.remove('table-primary', 'fw-bold');
            }
            tbody.appendChild(rows[i]);
        }
    }

    if (itemInput && itemHidden && itemSuggestions) {
        itemInput.addEventListener('input', function() {
            itemHidden.value = '';
            if (this.value === '') {
                hideItemSuggestions();
                return;
            }
            renderItemSuggestions(this.value, false);
        });

        itemInput.addEventListener('focus', function() {
            renderItemSuggestions(this.value, this.value === '');
        });

        itemInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                var firstSuggestion = itemSuggestions.querySelector('.list-group-item');
                if (firstSuggestion) {
                    e.preventDefault();
                    selectItemOption(firstSuggestion.getAttribute('data-id'), firstSuggestion.textContent);
                }
            }
            if (e.key === 'Escape') {
                hideItemSuggestions();
            }
        });

        itemInput.addEventListener('blur', function() {
            setTimeout(function() {
                hideItemSuggestions();
            }, 150);
        });

        itemSuggestions.addEventListener('mousedown', function(e) {
            var target = e.target.closest('.list-group-item');
            if (!target) {
                return;
            }
            e.preventDefault();
            selectItemOption(target.getAttribute('data-id'), target.textContent);
            itemInput.focus();
        });

        if (toggleItemBtn) {
            toggleItemBtn.addEventListener('click', function() {
                if (!itemSuggestions.classList.contains('d-none')) {
                    hideItemSuggestions();
                    return;
                }
                itemInput.focus();
                renderItemSuggestions(itemInput.value, true);
            });
        }

        if (filterForm) {
            filterForm.addEventListener('submit', function(e) {
                if (!itemHidden.value) {
                    e.preventDefault();
                    alert('Please select an item from the list.');
                    itemInput.focus();
                }
            });
        }

        document.addEventListener('click', function(e) {
            var wrapper = itemInput.closest('.col-md-6');
            if (wrapper && !wrapper.contains(e.target)) {
                hideItemSuggestions();
            }
        });
    }

    if (table && typeof simpleDatatables !== 'undefined') {
        sortHistoryTableByDateDesc(table);
        new simpleDatatables.DataTable(table, { perPage: <?php echo (int)$limit; ?>, searchable: false, sortable: true });

        if (exportBtn) {
            var wrapper = findParentByClass(table, 'datatable-wrapper');
            var topBar = wrapper ? wrapper.querySelector('.datatable-top') : null;
            var dropdown = topBar ? topBar.querySelector('.datatable-dropdown') : null;
            if (topBar) {
                exportBtn.classList.remove('d-none');
                topBar.classList.add('d-flex', 'justify-content-between', 'align-items-center', 'flex-wrap', 'gap-2');

                if (dropdown) {
                    var leftControls = document.createElement('div');
                    leftControls.className = 'd-flex align-items-center flex-wrap gap-2';
                    topBar.insertBefore(leftControls, topBar.firstChild);
                    leftControls.appendChild(dropdown);
                    leftControls.appendChild(exportBtn);
                } else {
                    topBar.appendChild(exportBtn);
                }
            }
        }
    }
});
</script>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
