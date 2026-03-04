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
    // Pre-Order Form: Add Item to Order
    // ============================================================
    document.addEventListener('DOMContentLoaded', function() {
        var addBtn = document.getElementById('btnAddItem');
        var orderTableBody = document.getElementById('orderTableBody');
        var emptyMsg = document.getElementById('emptyOrderMsg');
        var itemSelect = document.getElementById('selectItem');
        var qtyInput = document.getElementById('inputQuantity');
        var itemCountBadge = document.getElementById('itemCount');

        if (!addBtn || !orderTableBody || !itemSelect || !qtyInput) return;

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

        function renumberRows() {
            var rows = orderTableBody.querySelectorAll('tr.order-item-row');
            for (var i = 0; i < rows.length; i++) {
                rows[i].querySelector('td:first-child').textContent = (i + 1);
            }
        }

        addBtn.addEventListener('click', function() {
            var itemId = itemSelect.value;
            var itemText = itemSelect.options[itemSelect.selectedIndex].text;
            var unit = itemSelect.options[itemSelect.selectedIndex].getAttribute('data-unit') || 'pcs';
            var qty = parseFloat(qtyInput.value);

            if (!itemId || isNaN(qty) || qty <= 0) {
                alert('Please select an item and enter a valid quantity.');
                return;
            }

            // Check for duplicate item
            var existing = orderTableBody.querySelector('tr.order-item-row[data-item-id="' + itemId + '"]');
            if (existing) {
                alert('This item is already in your order. Remove it first to change the quantity.');
                return;
            }

            // Count current rows for numbering
            var rowCount = orderTableBody.querySelectorAll('tr.order-item-row').length + 1;

            // Create new row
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

            // Reset form
            itemSelect.selectedIndex = 0;
            qtyInput.value = '';
            // Reset unit label
            var unitLabel = document.getElementById('unitLabel');
            if (unitLabel) unitLabel.textContent = 'unit';
        });

        // Update unit label when item changes
        itemSelect.addEventListener('change', function() {
            var unitLabel = document.getElementById('unitLabel');
            if (unitLabel) {
                var selected = itemSelect.options[itemSelect.selectedIndex];
                unitLabel.textContent = selected.getAttribute('data-unit') || 'unit';
            }
        });

        // Initial count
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
    // Pre-Order Form: Category filter for items
    // ============================================================
    document.addEventListener('DOMContentLoaded', function() {
        var categorySelect = document.getElementById('selectCategory');
        var itemSelect = document.getElementById('selectItem');

        if (categorySelect && itemSelect) {
            categorySelect.addEventListener('change', function() {
                var selectedCat = this.value;
                var options = itemSelect.querySelectorAll('option');

                for (var i = 0; i < options.length; i++) {
                    var cat = options[i].getAttribute('data-category');
                    if (!selectedCat || cat === selectedCat || !cat) {
                        options[i].style.display = '';
                        options[i].disabled = false;
                    } else {
                        options[i].style.display = 'none';
                        options[i].disabled = true;
                    }
                }
                // Reset item selection
                itemSelect.selectedIndex = 0;
            });
        }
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
