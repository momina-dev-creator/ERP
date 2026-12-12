<?php
/**
 * Dizoora ERP - Products Catalog Management
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/module_helper.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
sp_ensure_schema($pdo);
sp_ensure_default_units($pdo, (int)$businessId);
$csrfToken = generateCSRFToken();

// Handle Actions: Add, Edit, Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security validation failed.');
        header('Location: products.php');
        exit();
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $sku = trim($_POST['sku'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $categoryId = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
        $costPrice = (float)($_POST['cost_price'] ?? 0);
        $sellingPrice = (float)($_POST['selling_price'] ?? 0);
        $stockQuantity = (int)($_POST['stock_quantity'] ?? 0);
        $minStockLevel = (int)($_POST['min_stock_level'] ?? 5);
        $baseUnitId = !empty($_POST['base_unit_id']) ? (int)$_POST['base_unit_id'] : null;

        // The unit must belong to this business.
        $unit = '';
        if ($baseUnitId) {
            $uStmt = $pdo->prepare("SELECT short_name FROM units WHERE id = ? AND (business_id = ? OR business_id IS NULL)");
            $uStmt->execute([$baseUnitId, $businessId]);
            $unit = (string)($uStmt->fetchColumn() ?: '');
        }

        if (empty($sku) || empty($name)) {
            setFlash('danger', 'SKU and Product Name are required.');
        } elseif ($baseUnitId === null || $unit === '') {
            setFlash('danger', 'Base unit is required. Pick a unit such as pcs or box before you save.');
        } else {
            try {
                if ($action === 'add') {
                    $stmt = $pdo->prepare("INSERT INTO products (business_id, sku, name, category_id, cost_price, selling_price, stock_quantity, min_stock_level, unit, base_unit_id) VALUES (:business_id, :sku, :name, :category_id, :cost_price, :selling_price, :stock_quantity, :min_stock_level, :unit, :base_unit_id)");
                    $stmt->execute([
                        ':business_id' => $businessId,
                        ':sku' => $sku,
                        ':name' => $name,
                        ':category_id' => $categoryId,
                        ':cost_price' => $costPrice,
                        ':selling_price' => $sellingPrice,
                        ':stock_quantity' => $stockQuantity,
                        ':min_stock_level' => $minStockLevel,
                        ':unit' => $unit,
                        ':base_unit_id' => $baseUnitId
                    ]);
                    $savedProductId = (int)$pdo->lastInsertId();
                    setFlash('success', 'Product "' . sanitize($name) . '" added successfully.');
                } else {
                    $id = (int)$_POST['id'];
                    $stmt = $pdo->prepare("UPDATE products SET sku = :sku, name = :name, category_id = :category_id, cost_price = :cost_price, selling_price = :selling_price, stock_quantity = :stock_quantity, min_stock_level = :min_stock_level, unit = :unit, base_unit_id = :base_unit_id WHERE id = :id AND business_id = :business_id");
                    $stmt->execute([
                        ':sku' => $sku,
                        ':name' => $name,
                        ':category_id' => $categoryId,
                        ':cost_price' => $costPrice,
                        ':selling_price' => $sellingPrice,
                        ':stock_quantity' => $stockQuantity,
                        ':min_stock_level' => $minStockLevel,
                        ':unit' => $unit,
                        ':base_unit_id' => $baseUnitId,
                        ':id' => $id,
                        ':business_id' => $businessId
                    ]);
                    $savedProductId = $id;
                    setFlash('success', 'Product updated successfully.');
                }

                // Save alternative units
                $pdo->prepare("DELETE FROM product_units WHERE product_id = ?")->execute([$savedProductId]);
                $altUnitIds = $_POST['alt_unit_id'] ?? [];
                $altFactors = $_POST['alt_conversion_factor'] ?? [];
                if (is_array($altUnitIds) && is_array($altFactors)) {
                    $insAlt = $pdo->prepare("INSERT INTO product_units (product_id, unit_id, conversion_factor) VALUES (:pid, :uid, :factor)");
                    foreach ($altUnitIds as $idx => $altUid) {
                        $altUid = (int)$altUid;
                        $factor = (float)($altFactors[$idx] ?? 0);
                        if ($altUid > 0 && $altUid !== $baseUnitId && $factor > 0) {
                            $insAlt->execute([':pid' => $savedProductId, ':uid' => $altUid, ':factor' => $factor]);
                        }
                    }
                }
            } catch (PDOException $e) {
                setFlash('danger', 'Error: ' . $e->getMessage());
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM products WHERE id = :id AND business_id = :business_id");
                $stmt->execute([':id' => $id, ':business_id' => $businessId]);
                setFlash('success', 'Product deleted from catalog.');
            } catch (PDOException $e) {
                setFlash('danger', 'Cannot delete product linked to sales or purchases.');
            }
        }
    }

    header('Location: products.php');
    exit();
}

// Fetch Products, Categories & Units (scoped to current business)
$stmtCat = $pdo->prepare("SELECT * FROM categories WHERE business_id = ? ORDER BY name ASC");
$stmtCat->execute([$businessId]);
$categories = $stmtCat->fetchAll();

$stmtUnits = $pdo->prepare("SELECT * FROM units WHERE business_id = ? ORDER BY name ASC");
$stmtUnits->execute([$businessId]);
$units = $stmtUnits->fetchAll();

$stmtProd = $pdo->prepare("SELECT p.*, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.business_id = ? ORDER BY p.id DESC");
$stmtProd->execute([$businessId]);
$products = $stmtProd->fetchAll();

$productUnitsMap = [];
$puRows = $pdo->query("SELECT pu.*, u.name as unit_name, u.short_name FROM product_units pu JOIN units u ON pu.unit_id = u.id")->fetchAll();
foreach ($puRows as $pu) {
    $productUnitsMap[(int)$pu['product_id']][] = $pu;
}

// KPI summaries (derived from the rows loaded above)
$prodLow = 0; $prodOut = 0; $prodValue = 0.0;
foreach ($products as $p) {
    $q = (int)$p['stock_quantity'];
    if ($q <= 0) { $prodOut++; } elseif ($q <= (int)$p['min_stock_level']) { $prodLow++; }
    $prodValue += $q * (float)$p['cost_price'];
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-teal">

<div class="page-header">
    <div>
        <h1 class="page-title">Products Catalog</h1>
        <p class="page-subtitle">Manage commercial SKUs, pricing models, categories, and inventory metrics</p>
    </div>

    <div class="page-actions">
        <a href="categories.php" class="btn btn-secondary">Manage Categories</a>
        <button class="btn btn-primary" data-modal-target="addProductModal">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add New Product
        </button>
    </div>
</div>

<?php echo displayFlash(); ?>

<!-- KPI summary -->
<div class="stats-grid">
    <div class="stat-card c-teal">
        <div>
            <div class="stat-title">Products In Catalog</div>
            <div class="stat-value"><?php echo number_format(count($products)); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Low Stock</div>
            <div class="stat-value"><?php echo number_format($prodLow); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </div>
    </div>
    <div class="stat-card c-rose">
        <div>
            <div class="stat-title">Out Of Stock</div>
            <div class="stat-value"><?php echo number_format($prodOut); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        </div>
    </div>
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Stock Value (Cost)</div>
            <div class="stat-value"><?php echo formatCurrency($prodValue); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
        <input type="text" id="tableSearchInput" class="form-control" placeholder="Search by SKU, product name or category..." style="max-width: 380px;">
        <div style="font-size: 0.9rem; color: var(--text-secondary);">
            Showing <strong><?php echo count($products); ?></strong> total products in warehouse
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product Name</th>
                    <th>Category</th>
                    <th>Cost Price</th>
                    <th>Selling Price</th>
                    <th>Current Stock</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr><td colspan="8" style="text-align: center; color: var(--text-muted); padding: 30px;">No products found in catalog. Add your first product.</td></tr>
                <?php else: ?>
                    <?php foreach ($products as $p): ?>
                        <tr>
                            <td><code><?php echo sanitize($p['sku']); ?></code></td>
                            <td><strong><?php echo sanitize($p['name']); ?></strong></td>
                            <td><span class="badge badge-secondary"><?php echo sanitize($p['category_name'] ?? 'Uncategorized'); ?></span></td>
                            <td><?php echo formatCurrency($p['cost_price']); ?></td>
                            <td><strong class="money"><?php echo formatCurrency($p['selling_price']); ?></strong></td>
                            <td><strong><?php echo $p['stock_quantity'] . ' ' . sanitize($p['unit']); ?></strong></td>
                            <td>
                                <?php 
                                if ($p['stock_quantity'] <= 0) {
                                    echo renderStatusBadge('Out of Stock');
                                } elseif ($p['stock_quantity'] <= $p['min_stock_level']) {
                                    echo renderStatusBadge('Pending');
                                } else {
                                    echo renderStatusBadge('Active');
                                }
                                ?>
                            </td>
                            <td style="text-align: right;">
                                <?php $viewRows = [
                                    ['SKU', $p['sku']],
                                    ['Product name', $p['name']],
                                    ['Category', $p['category_name'] ?? 'Uncategorized'],
                                    ['Cost price', formatCurrency($p['cost_price'])],
                                    ['Selling price', formatCurrency($p['selling_price'])],
                                    ['Stock on hand', $p['stock_quantity'] . ' ' . ($p['unit'] ?: 'pcs')],
                                    ['Minimum level', $p['min_stock_level']],
                                ]; ?>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="viewRecord('Product details', <?php echo htmlspecialchars(json_encode($viewRows, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>)">View</button>
                                <button class="btn btn-secondary btn-sm" onclick="editProduct(<?php echo htmlspecialchars(json_encode($p)); ?>)">Edit</button>
                                <form action="products.php" method="POST" style="display: inline;" onsubmit="return confirm('Delete this product?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $p['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Product Modal -->
<div class="modal-backdrop" id="addProductModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="modalTitle">Add New Product</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form action="products.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="productId" value="">

                <div class="form-group">
                    <label class="form-label">Product SKU / Barcode *</label>
                    <input type="text" name="sku" id="sku" class="form-control" placeholder="e.g. PRD-9001" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Product Name *</label>
                    <input type="text" name="name" id="name" class="form-control" placeholder="e.g. Enterprise Router Pro" required>
                </div>

                <div class="form-group">
                    <label class="form-label" style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                        <span>Category</span>
                        <a href="categories.php" style="font-size:0.8rem; font-weight:600;">+ Add / manage categories</a>
                    </label>
                    <select name="category_id" id="category_id" class="form-control">
                        <option value="">Select Category</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($categories)): ?>
                        <p style="font-size:0.8rem; color:#B45309; margin:6px 0 0 0;">
                            No categories yet. <a href="categories.php">Add a category</a> first, then pick it here.
                        </p>
                    <?php endif; ?>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label">Cost Price (PKR)</label>
                        <input type="number" step="0.01" name="cost_price" id="cost_price" class="form-control" value="0.00">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Selling Price (PKR)</label>
                        <input type="number" step="0.01" name="selling_price" id="selling_price" class="form-control" value="0.00">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label">Initial Stock</label>
                        <input type="number" name="stock_quantity" id="stock_quantity" class="form-control" value="0">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Min Alert Level</label>
                        <input type="number" name="min_stock_level" id="min_stock_level" class="form-control" value="5">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Base Unit *</label>
                        <select name="base_unit_id" id="base_unit_id" class="form-control" required>
                            <option value="">-- Select Base Unit --</option>
                            <?php foreach ($units as $u): ?>
                                <option value="<?php echo (int)$u['id']; ?>"><?php echo sanitize($u['name'] . ' (' . $u['short_name'] . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group" style="margin-top: 12px; border-top: 1px solid var(--border-color, #e2e8f0); padding-top: 12px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <label class="form-label" style="margin:0;">Alternative Units (e.g., 1 Box = 12 Base Units)</label>
                        <button type="button" class="btn btn-sm btn-secondary" onclick="addAltUnitRow()">+ Add Alt Unit</button>
                    </div>
                    <div id="altUnitsContainer"></div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Product</button>
            </div>
        </form>
    </div>
</div>

<script>
function editProduct(p) {
    document.getElementById('modalTitle').innerText = 'Edit Product';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('productId').value = p.id;
    document.getElementById('sku').value = p.sku;
    document.getElementById('name').value = p.name;
    document.getElementById('category_id').value = p.category_id || '';
    document.getElementById('cost_price').value = p.cost_price;
    document.getElementById('selling_price').value = p.selling_price;
    document.getElementById('stock_quantity').value = p.stock_quantity;
    document.getElementById('min_stock_level').value = p.min_stock_level;
    document.getElementById('base_unit_id').value = p.base_unit_id || '';
    renderAltUnits(productUnitsMap[p.id] || []);

    document.getElementById('addProductModal').classList.add('show');
}

const allUnits = <?php echo json_encode($units); ?>;
const productUnitsMap = <?php echo json_encode($productUnitsMap); ?>;

function addAltUnitRow(unitId = '', factor = '') {
    const container = document.getElementById('altUnitsContainer');
    const row = document.createElement('div');
    row.style.cssText = 'display:flex; gap:8px; align-items:center; margin-bottom:8px;';

    let options = '<option value="">-- Unit --</option>';
    allUnits.forEach(u => {
        const selected = (String(u.id) === String(unitId)) ? 'selected' : '';
        options += `<option value="${u.id}" ${selected}>${u.name} (${u.short_name})</option>`;
    });

    row.innerHTML = `
        <select name="alt_unit_id[]" class="form-control" style="flex:1;" required>${options}</select>
        <span style="font-size:0.85rem; white-space:nowrap;">=</span>
        <input type="number" step="0.0001" min="0.0001" name="alt_conversion_factor[]" class="form-control" style="width:120px;" placeholder="e.g. 12" value="${factor}" required>
        <span style="font-size:0.85rem; white-space:nowrap;">base</span>
        <button type="button" class="btn btn-sm btn-danger" onclick="this.parentElement.remove()">&times;</button>
    `;
    container.appendChild(row);
}

function renderAltUnits(list) {
    const container = document.getElementById('altUnitsContainer');
    container.innerHTML = '';
    if (Array.isArray(list)) {
        list.forEach(item => addAltUnitRow(item.unit_id, item.conversion_factor));
    }
}
</script>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
