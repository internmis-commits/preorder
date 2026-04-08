<?php
/**
 * Item Catalog — List all pre-order items
 * PHP 5.6.3 Compatible
 */
require_once dirname(__FILE__) . '/../../../config/session.php';
require_once dirname(__FILE__) . '/../../../includes/auth_check.php';
require_admin();

require_once dirname(__FILE__) . '/../../../config/database.php';
require_once dirname(__FILE__) . '/../../../includes/functions.php';

// --- Fetch data ---
$items      = get_all_items_admin($conn);
$categories = get_active_categories($conn);
$units      = get_active_units($conn);
$suppliers  = get_all_suppliers($conn);

$page_title   = 'Item Catalog';
$current_role  = get_current_user_type();
$current_user  = get_current_user_name();
$active_page   = 'admin_items';

require_once dirname(__FILE__) . '/../../../includes/header.php';
require_once dirname(__FILE__) . '/../../../includes/sidebar.php';
?>

<!-- Flash Messages -->
<?php echo render_flash_messages(); ?>

<!-- Page Heading -->
<h1 class="mt-4">
    <i class="fas fa-boxes-stacked me-2"></i>Item Catalog
</h1>
<ol class="breadcrumb mb-4">
    <li class="breadcrumb-item"><a href="../dashboard.php">Dashboard</a></li>
    <li class="breadcrumb-item active">Item Catalog</li>
</ol>

<!-- Add Item Button -->
<div class="mb-3">
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addItemModal">
        <i class="fas fa-plus me-1"></i> Add New Item
    </button>
    <span class="text-muted ms-2 small"><?php echo count($items); ?> items total</span>
</div>

<!-- Items Table -->
<div class="card mb-4">
    <div class="card-header">
        <i class="fas fa-table me-1"></i> All Pre-Order Items
    </div>
    <div class="card-body">
        <table id="itemsTable" class="table table-hover table-bordered">
            <thead class="table-light">
                <tr>
                    <th>Item Code</th>
                    <th>Item Name</th>
                    <th>Category</th>
                    <th>Unit</th>
                    <th>Supplier</th>
                    <th>Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <tr>
                    <td><?php echo esc($item['item_code']); ?></td>
                    <td class="fw-bold"><?php echo esc($item['item_name']); ?></td>
                    <td><?php echo category_badge($item['category_name'] ? $item['category_name'] : 'Unknown'); ?></td>
                    <td><?php echo esc($item['unit_abbr'] ? $item['unit_abbr'] : $item['unit_name']); ?></td>
                    <td><?php echo esc($item['supplier_name'] ? $item['supplier_name'] : '-'); ?></td>
                    <td>
                        <?php if ($item['status'] == 1): ?>
                            <span class="badge bg-success">Active</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <button class="btn btn-sm btn-outline-primary me-1 btn-edit-item" title="Edit"
                                data-bs-toggle="modal" data-bs-target="#editItemModal"
                                data-id="<?php echo (int)$item['id']; ?>"
                                data-name="<?php echo esc($item['item_name']); ?>"
                                data-category="<?php echo (int)$item['category_id']; ?>"
                                data-unit="<?php echo (int)$item['unit_id']; ?>"
                                data-supplier="<?php echo (int)$item['supplier_id']; ?>"
                                data-description="<?php echo esc($item['description']); ?>">
                            <i class="fas fa-edit"></i>
                        </button>
                        <?php if ($item['status'] == 1): ?>
                        <form method="post" action="process.php" class="d-inline"
                              onsubmit="return confirm('Deactivate this item?');">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="action" value="toggle" />
                            <input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>" />
                            <input type="hidden" name="new_status" value="0" />
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Deactivate">
                                <i class="fas fa-ban"></i>
                            </button>
                        </form>
                        <?php else: ?>
                        <form method="post" action="process.php" class="d-inline">
                            <?php echo csrf_token_field(); ?>
                            <input type="hidden" name="action" value="toggle" />
                            <input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>" />
                            <input type="hidden" name="new_status" value="1" />
                            <button type="submit" class="btn btn-sm btn-outline-success" title="Activate">
                                <i class="fas fa-check"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ===== ADD ITEM MODAL ===== -->
<div class="modal fade" id="addItemModal" tabindex="-1" aria-labelledby="addItemModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="process.php">
                <?php echo csrf_token_field(); ?>
                <input type="hidden" name="action" value="add" />
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="addItemModalLabel">
                        <i class="fas fa-plus-circle me-1"></i> Add New Item
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Item Name</label>
                        <input type="text" class="form-control" name="item_name" placeholder="e.g., Kasim" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Category</label>
                        <select class="form-select" name="category_id" required>
                            <option value="">-- Select --</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo (int)$cat['id']; ?>"><?php echo esc($cat['category_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Unit</label>
                        <select class="form-select" name="unit_id" required>
                            <option value="">-- Select --</option>
                            <?php foreach ($units as $u): ?>
                            <option value="<?php echo (int)$u['id']; ?>"><?php echo esc($u['unit_name']); ?> (<?php echo esc($u['unit_abbr']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Supplier (Optional)</label>
                        <select class="form-select" name="supplier_id">
                            <option value="">-- None --</option>
                            <?php foreach ($suppliers as $sup): ?>
                            <option value="<?php echo (int)$sup['id']; ?>"><?php echo esc($sup['supplier_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Description (Optional)</label>
                        <textarea class="form-control" name="description" rows="2" placeholder="Brief description..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> Save Item
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ===== EDIT ITEM MODAL ===== -->
<div class="modal fade" id="editItemModal" tabindex="-1" aria-labelledby="editItemModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="process.php">
                <?php echo csrf_token_field(); ?>
                <input type="hidden" name="action" value="edit" />
                <input type="hidden" name="item_id" id="edit_item_id" />
                <div class="modal-header bg-warning">
                    <h5 class="modal-title" id="editItemModalLabel">
                        <i class="fas fa-edit me-1"></i> Edit Item
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Item Name</label>
                        <input type="text" class="form-control" name="item_name" id="edit_item_name" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Category</label>
                        <select class="form-select" name="category_id" id="edit_category_id" required>
                            <option value="">-- Select --</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo (int)$cat['id']; ?>"><?php echo esc($cat['category_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Unit</label>
                        <select class="form-select" name="unit_id" id="edit_unit_id" required>
                            <option value="">-- Select --</option>
                            <?php foreach ($units as $u): ?>
                            <option value="<?php echo (int)$u['id']; ?>"><?php echo esc($u['unit_name']); ?> (<?php echo esc($u['unit_abbr']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Supplier (Optional)</label>
                        <select class="form-select" name="supplier_id" id="edit_supplier_id">
                            <option value="">-- None --</option>
                            <?php foreach ($suppliers as $sup): ?>
                            <option value="<?php echo (int)$sup['id']; ?>"><?php echo esc($sup['supplier_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Description (Optional)</label>
                        <textarea class="form-control" name="description" id="edit_description" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-save me-1"></i> Update Item
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- DataTable Init + Edit Modal JS -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // DataTable
    var table = document.getElementById('itemsTable');
    if (table && typeof simpleDatatables !== 'undefined') {
        new simpleDatatables.DataTable(table, { perPage: 10, searchable: true, sortable: true });
    }
    // Populate edit modal from data-attributes
    var editBtns = document.querySelectorAll('.btn-edit-item');
    for (var i = 0; i < editBtns.length; i++) {
        editBtns[i].addEventListener('click', function() {
            document.getElementById('edit_item_id').value       = this.getAttribute('data-id');
            document.getElementById('edit_item_name').value     = this.getAttribute('data-name');
            document.getElementById('edit_category_id').value   = this.getAttribute('data-category');
            document.getElementById('edit_unit_id').value       = this.getAttribute('data-unit');
            document.getElementById('edit_supplier_id').value   = this.getAttribute('data-supplier') || '';
            document.getElementById('edit_description').value   = this.getAttribute('data-description') || '';
        });
    }
});
</script>

<?php require_once dirname(__FILE__) . '/../../../includes/footer.php'; ?>
