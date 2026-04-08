/**
 * Burlington Pre-Order System — Custom JavaScript
 * Phase 2: Dynamic Employee Module
 *
 * ES5 for max browser compat (no arrow functions, no let/const, no template literals).
 */

(function() {
    'use strict';

    // ============================================================
    // Initialize Simple DataTables on any table with data-datatable
    // ============================================================
    document.addEventListener('DOMContentLoaded', function() {
        var tables = document.querySelectorAll('[data-datatable]');
        for (var i = 0; i < tables.length; i++) {
            if (typeof simpleDatatables !== 'undefined') {
                new simpleDatatables.DataTable(tables[i], {
                    perPage: 25,
                    labels: {
                        placeholder: 'Search...'
                    }
                });
            }
        }
    });

    // ============================================================
    // Pre-Order Form: Searchable Category/Item Dropdowns + Add Item
    // ============================================================
    document.addEventListener('DOMContentLoaded', function() {
        var addBtn = document.getElementById('btnAddItem');
        var orderTableBody = document.getElementById('orderTableBody');
        var emptyMsg = document.getElementById('emptyOrderMsg');
        var categorySelect = document.getElementById('selectCategory');
        var itemSelect = document.getElementById('selectItem');
        var categorySearch = document.getElementById('categorySearch');
        var itemSearch = document.getElementById('itemSearch');
        var categorySuggestions = document.getElementById('categorySuggestions');
        var itemSuggestions = document.getElementById('itemSuggestions');
        var toggleCategoryBtn = document.getElementById('btnToggleCategory');
        var toggleItemBtn = document.getElementById('btnToggleItem');
        var qtyInput = document.getElementById('inputQuantity');
        var unitLabel = document.getElementById('unitLabel');
        var itemCountBadge = document.getElementById('itemCount');

        if (!addBtn || !orderTableBody || !itemSelect || !qtyInput || !categorySelect || !categorySearch || !itemSearch) {
            return;
        }

        function dispatchChange(el) {
            var event;
            if (typeof Event === 'function') {
                event = new Event('change', { bubbles: true });
            } else {
                event = document.createEvent('HTMLEvents');
                event.initEvent('change', true, false);
            }
            el.dispatchEvent(event);
        }

        function updateItemCount() {
            var count = orderTableBody.querySelectorAll('tr.order-item-row').length;
            if (itemCountBadge) itemCountBadge.textContent = count;
            if (emptyMsg) {
                if (count === 0) {
                    emptyMsg.classList.remove('d-none');
                    emptyMsg.style.display = '';
                } else {
                    emptyMsg.classList.add('d-none');
                    emptyMsg.style.display = 'none';
                }
            }
        }

        function hideSuggestions(container) {
            if (!container) return;
            container.classList.add('d-none');
            container.innerHTML = '';
        }

        function getVisibleOptions(selectEl) {
            var results = [];
            var options = selectEl.options;
            for (var i = 0; i < options.length; i++) {
                if (!options[i].value || options[i].disabled) {
                    continue;
                }
                results.push(options[i]);
            }
            return results;
        }

        function selectSuggestion(selectEl, inputEl, container, value) {
            selectEl.value = value;
            inputEl.value = selectEl.options[selectEl.selectedIndex].text;
            hideSuggestions(container);
            dispatchChange(selectEl);
        }

        function renderSuggestions(selectEl, inputEl, container, query, showAll) {
            var normalized = (query || '').toLowerCase().replace(/^\s+|\s+$/g, '');
            var options = getVisibleOptions(selectEl);
            var matches = [];
            var i;

            for (i = 0; i < options.length; i++) {
                var searchText = options[i].text.toLowerCase();
                if (showAll || normalized === '' || searchText.indexOf(normalized) !== -1) {
                    matches.push(options[i]);
                }
            }

            container.innerHTML = '';
            if (matches.length === 0) {
                hideSuggestions(container);
                return;
            }

            for (i = 0; i < matches.length; i++) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'list-group-item list-group-item-action';
                btn.setAttribute('data-value', matches[i].value);
                btn.textContent = matches[i].text;
                btn.addEventListener('click', function() {
                    selectSuggestion(selectEl, inputEl, container, this.getAttribute('data-value'));
                });
                container.appendChild(btn);
            }

            container.classList.remove('d-none');
        }

        function clearSelection(selectEl, inputEl, container) {
            selectEl.selectedIndex = 0;
            inputEl.value = '';
            hideSuggestions(container);
            dispatchChange(selectEl);
        }

        function wireSearchableDropdown(config) {
            var inputEl = config.input;
            var selectEl = config.select;
            var container = config.container;
            var toggleBtn = config.toggle;
            var showAllOnFocus = !!config.showAllOnFocus;
            var wrapperEl = config.wrapper;

            inputEl.addEventListener('input', function() {
                if (this.value === '') {
                    clearSelection(selectEl, inputEl, container);
                    return;
                }
                renderSuggestions(selectEl, inputEl, container, this.value, false);
            });

            inputEl.addEventListener('focus', function() {
                if (showAllOnFocus || this.value !== '') {
                    renderSuggestions(selectEl, inputEl, container, this.value, showAllOnFocus && this.value === '');
                }
            });

            inputEl.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    var firstSuggestion = container.querySelector('.list-group-item');
                    if (firstSuggestion) {
                        e.preventDefault();
                        firstSuggestion.click();
                    }
                }
                if (e.key === 'Escape') {
                    hideSuggestions(container);
                }
            });

            inputEl.addEventListener('blur', function() {
                setTimeout(function() {
                    var activeEl = document.activeElement;
                    if (wrapperEl && activeEl && wrapperEl.contains(activeEl)) {
                        return;
                    }
                    hideSuggestions(container);
                }, 150);
            });

            container.addEventListener('mousedown', function(e) {
                var target = e.target.closest('.list-group-item');
                if (!target) {
                    return;
                }
                e.preventDefault();
                selectSuggestion(selectEl, inputEl, container, target.getAttribute('data-value'));
                inputEl.focus();
            });

            if (toggleBtn) {
                toggleBtn.addEventListener('click', function() {
                    if (!container.classList.contains('d-none')) {
                        hideSuggestions(container);
                        return;
                    }
                    inputEl.focus();
                    renderSuggestions(selectEl, inputEl, container, inputEl.value, true);
                });
            }
        }

        function applyCategoryFilter() {
            var selectedCat = categorySelect.value;
            var options = itemSelect.querySelectorAll('option');
            var i;

            for (i = 0; i < options.length; i++) {
                var cat = options[i].getAttribute('data-category');
                if (!options[i].value || !selectedCat || cat === selectedCat) {
                    options[i].style.display = '';
                    options[i].disabled = false;
                } else {
                    options[i].style.display = 'none';
                    options[i].disabled = true;
                }
            }

            itemSelect.selectedIndex = 0;
            itemSearch.value = '';
            hideSuggestions(itemSuggestions);
            if (unitLabel) {
                unitLabel.textContent = 'unit';
            }
        }

        wireSearchableDropdown({
            input: categorySearch,
            select: categorySelect,
            container: categorySuggestions,
            toggle: toggleCategoryBtn,
            wrapper: categorySearch.closest('.mb-3'),
            showAllOnFocus: true
        });

        wireSearchableDropdown({
            input: itemSearch,
            select: itemSelect,
            container: itemSuggestions,
            toggle: toggleItemBtn,
            wrapper: itemSearch.closest('.mb-3'),
            showAllOnFocus: true
        });

        categorySelect.addEventListener('change', function() {
            applyCategoryFilter();
        });

        itemSelect.addEventListener('change', function() {
            var selected = itemSelect.options[itemSelect.selectedIndex];
            if (selected && selected.value) {
                itemSearch.value = selected.text;
                if (unitLabel) {
                    unitLabel.textContent = selected.getAttribute('data-unit') || 'unit';
                }
            } else if (unitLabel) {
                unitLabel.textContent = 'unit';
            }
        });

        addBtn.addEventListener('click', function() {
            var selectedOption = itemSelect.options[itemSelect.selectedIndex];
            var itemId = itemSelect.value;
            var itemText = selectedOption ? selectedOption.text : '';
            var unit = selectedOption ? (selectedOption.getAttribute('data-unit') || 'pcs') : 'pcs';
            var qty = parseFloat(qtyInput.value);

            if (!itemId || isNaN(qty) || qty <= 0) {
                alert('Please select an item and enter a valid quantity.');
                return;
            }

            var existing = orderTableBody.querySelector('tr.order-item-row[data-item-id="' + itemId + '"]');
            if (existing) {
                alert('This item is already in your order. Remove it first to change the quantity.');
                return;
            }

            var rowCount = orderTableBody.querySelectorAll('tr.order-item-row').length + 1;
            var row = document.createElement('tr');
            row.className = 'order-item-row';
            row.setAttribute('data-item-id', itemId);
            row.setAttribute('data-qty', qty.toFixed(1));
            row.innerHTML = '<td>' + rowCount + '</td>' +
                '<td>' + itemText + '</td>' +
                '<td class="text-end">' + qty.toFixed(1) + '</td>' +
                '<td>' + unit + '</td>' +
                '<td class="text-center">' +
                '<button type="button" class="btn btn-outline-danger btn-sm remove-item">' +
                '<i class="fas fa-times"></i></button></td>';

            orderTableBody.appendChild(row);
            updateItemCount();

            itemSelect.selectedIndex = 0;
            itemSearch.value = '';
            hideSuggestions(itemSuggestions);
            qtyInput.value = '';
            if (unitLabel) {
                unitLabel.textContent = 'unit';
            }
        });

        document.addEventListener('click', function(e) {
            if (!categorySearch.closest('.mb-3').contains(e.target)) {
                hideSuggestions(categorySuggestions);
            }
            if (!itemSearch.closest('.mb-3').contains(e.target)) {
                hideSuggestions(itemSuggestions);
            }
        });

        applyCategoryFilter();
        updateItemCount();
    });

    // ============================================================
    // Pre-Order Form: Remove Item from Order
    // ============================================================
    document.addEventListener('click', function(e) {
        var removeBtn = e.target.closest('.remove-item');
        if (removeBtn) {
            var row = removeBtn.closest('tr');
            var tbody = row.parentNode;
            row.remove();

            // Renumber remaining rows
            var rows = tbody.querySelectorAll('tr.order-item-row');
            for (var i = 0; i < rows.length; i++) {
                rows[i].querySelector('td:first-child').textContent = (i + 1);
            }

            // Update count and empty state
            var itemCountBadge = document.getElementById('itemCount');
            if (itemCountBadge) itemCountBadge.textContent = rows.length;
            var emptyMsg = document.getElementById('emptyOrderMsg');
            if (rows.length === 0 && emptyMsg) {
                emptyMsg.classList.remove('d-none');
                emptyMsg.style.display = '';
            }
        }
    });

    // ============================================================
    // Pre-Order Form: Populate hidden fields before submit
    // ============================================================
    document.addEventListener('DOMContentLoaded', function() {
        var form = document.getElementById('preorderForm');
        if (!form) return;

        form.addEventListener('submit', function(e) {
            var orderTableBody = document.getElementById('orderTableBody');
            var hiddenContainer = document.getElementById('hiddenItemFields');
            if (!orderTableBody || !hiddenContainer) return;

            var rows = orderTableBody.querySelectorAll('tr.order-item-row');
            if (rows.length === 0) {
                e.preventDefault();
                alert('Please add at least one item to your order.');
                return;
            }

            // Clear old hidden fields
            hiddenContainer.innerHTML = '';

            // Build hidden inputs from table rows
            for (var i = 0; i < rows.length; i++) {
                var itemId = rows[i].getAttribute('data-item-id');
                // Get quantity from data-qty attribute or from the cell text
                var qty = rows[i].getAttribute('data-qty');
                if (!qty) {
                    // Fallback: read from third cell (index 2 = Qty column)
                    var cells = rows[i].querySelectorAll('td');
                    qty = cells[2] ? cells[2].textContent.trim() : '0';
                }

                var inputId = document.createElement('input');
                inputId.type = 'hidden';
                inputId.name = 'item_id[]';
                inputId.value = itemId;
                hiddenContainer.appendChild(inputId);

                var inputQty = document.createElement('input');
                inputQty.type = 'hidden';
                inputQty.name = 'quantity[]';
                inputQty.value = qty;
                hiddenContainer.appendChild(inputQty);
            }
        });
    });

    // ============================================================
    // Pricing Page: Copy Last Week's Prices
    // ============================================================
    document.addEventListener('DOMContentLoaded', function() {
        var copyPricesBtn = document.getElementById('btnCopyLastPrices');
        if (copyPricesBtn) {
            copyPricesBtn.addEventListener('click', function() {
                var priceInputs = document.querySelectorAll('.price-input');
                for (var i = 0; i < priceInputs.length; i++) {
                    var lastPrice = priceInputs[i].getAttribute('data-last-price');
                    if (lastPrice && !priceInputs[i].value) {
                        priceInputs[i].value = lastPrice;
                    }
                }
            });
        }
    });

    // ============================================================
    // Confirm dialogs for destructive actions
    // ============================================================
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('[data-confirm]');
        if (btn) {
            var message = btn.getAttribute('data-confirm') || 'Are you sure?';
            if (!confirm(message)) {
                e.preventDefault();
                e.stopPropagation();
            }
        }
    });

    // ============================================================
    // Toast notification helper
    // ============================================================
    window.showToast = function(message, type) {
        type = type || 'success';
        var toastContainer = document.getElementById('toastContainer');
        if (!toastContainer) {
            toastContainer = document.createElement('div');
            toastContainer.id = 'toastContainer';
            toastContainer.style.cssText = 'position: fixed; top: 1rem; right: 1rem; z-index: 9999;';
            document.body.appendChild(toastContainer);
        }

        var bgClass = type === 'success' ? 'bg-success' :
                       type === 'error' ? 'bg-danger' :
                       type === 'warning' ? 'bg-warning' : 'bg-info';

        var toast = document.createElement('div');
        toast.className = 'toast show align-items-center text-white ' + bgClass + ' border-0 mb-2';
        toast.setAttribute('role', 'alert');
        toast.innerHTML = '<div class="d-flex"><div class="toast-body">' + message + '</div>' +
            '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';

        toastContainer.appendChild(toast);

        // Auto-remove after 3 seconds
        setTimeout(function() {
            toast.classList.remove('show');
            setTimeout(function() {
                toast.remove();
            }, 300);
        }, 3000);
    };

})();
