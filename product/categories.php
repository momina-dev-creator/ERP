<?php
/**
 * Dizoora ERP - Product Categories
 *
 * Create, rename and remove the groups that products are filed under.
 * A category cannot be deleted while a product still uses it.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: categories.php');
        exit();
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $id = (int)($_POST['id'] ?? 0);

        if ($name === '') {
            setFlash('danger', 'Category name is required.');
            header('Location: categories.php');
            exit();
        }
        if (mb_strlen($name) > 100) {
            setFlash('danger', 'Category name must be 100 characters or less.');
            header('Location: categories.php');
            exit();
        }

        // A name must be unique inside one business.
        $dupe = $pdo->prepare("SELECT id FROM categories WHERE business_id = ? AND LOWER(name) = LOWER(?) AND id <> ?");
        $dupe->execute([$businessId, $name, $id]);
        if ($dupe->fetchColumn()) {
            setFlash('warning', 'A category named "' . $name . '" already exists.');
            header('Location: categories.php');
            exit();
        }

        try {
            if ($action === 'add') {
                $stmt = $pdo->prepare("INSERT INTO categories (business_id, name, description) VALUES (?, ?, ?)");
                $stmt->execute([$businessId, $name, $description]);
                setFlash('success', 'Category "' . $name . '" added.');
            } else {
                if ($id <= 0) {
                    setFlash('danger', 'Category not found.');
                } else {
                    $stmt = $pdo->prepare("UPDATE categories SET name = ?, description = ? WHERE id = ? AND business_id = ?");
                    $stmt->execute([$name, $description, $id, $businessId]);
                    setFlash('success', 'Category renamed to "' . $name . '".');
                }
            }
        } catch (PDOException $e) {
            setFlash('danger', 'Could not save the category.');
        }

        header('Location: categories.php');
        exit();
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);

        $stmt = $pdo->prepare("SELECT name FROM categories WHERE id = ? AND business_id = ?");
        $stmt->execute([$id, $businessId]);
        $category = $stmt->fetch();

        if (!$category) {
            setFlash('danger', 'Category not found.');
            header('Location: categories.php');
            exit();
        }

        $inUse = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ? AND business_id = ?");
        $inUse->execute([$id, $businessId]);
        $productCount = (int)$inUse->fetchColumn();

        if ($productCount > 0) {
            setFlash('warning', 'Cannot delete "' . $category['name'] . '". ' . $productCount . ' product(s) still use it. Move them to another category first.');
            header('Location: categories.php');
            exit();
        }

        $pdo->prepare("DELETE FROM categories WHERE id = ? AND business_id = ?")->execute([$id, $businessId]);
        setFlash('success', 'Category "' . $category['name'] . '" deleted.');
        header('Location: categories.php');
        exit();
    }

    header('Location: categories.php');
    exit();
}

$stmt = $pdo->prepare("
    SELECT c.id, c.name, c.description,
           COUNT(p.id) AS product_count,
           COALESCE(SUM(p.stock_quantity), 0) AS stock_units,
           COALESCE(SUM(p.stock_quantity * p.cost_price), 0) AS stock_value
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id AND p.business_id = c.business_id
    WHERE c.business_id = ?
    GROUP BY c.id, c.name, c.description
    ORDER BY c.name ASC
");
$stmt->execute([$businessId]);
$categories = $stmt->fetchAll();

$totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE business_id = " . (int)$businessId)->fetchColumn();
$uncategorized = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE business_id = " . (int)$businessId . " AND category_id IS NULL")->fetchColumn();

$categorizedTotal = 0;
$emptyCategories = 0;
foreach ($categories as $c) {
    $categorizedTotal += (int)$c['product_count'];
    if ((int)$c['product_count'] === 0) {
        $emptyCategories++;
    }
}

$pageTitle = 'Product Categories';
include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-teal">

<div class="page-header">
    <div>
        <h1 class="page-title">Product Categories</h1>
        <p class="page-subtitle">Group products for faster search and clearer reports</p>
    </div>
    <div class="page-actions">
        <a href="products.php" class="btn btn-secondary">Back to Products</a>
        <button type="button" class="btn btn-primary" onclick="openCategoryModal()">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add Category
        </button>
    </div>
</div>

<?php echo displayFlash(); ?>

<?php if ($uncategorized > 0): ?>
    <div class="alert alert-warning">
        <div class="alert-icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </div>
        <div class="alert-content">
            <?php echo number_format($uncategorized); ?> product(s) have no category yet.
            Open <a href="products.php">Products</a> and edit them to pick a category.
        </div>
    </div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card c-teal">
        <div>
            <div class="stat-title">Total Categories</div>
            <div class="stat-value"><?php echo number_format(count($categories)); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
        </div>
    </div>
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Products Categorized</div>
            <div class="stat-value"><?php echo number_format($categorizedTotal); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Empty Categories</div>
            <div class="stat-value"><?php echo number_format($emptyCategories); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
        </div>
    </div>
    <div class="stat-card c-rose">
        <div>
            <div class="stat-title">Products Without Category</div>
            <div class="stat-value"><?php echo number_format($uncategorized); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom: 20px;">
    <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
        <input type="text" id="tableSearchInput" class="form-control" placeholder="Search category name or description..." style="max-width: 380px;">
        <div style="font-size: 0.9rem; color: var(--text-secondary);">
            <?php echo number_format(count($categories)); ?> categories, <?php echo number_format($totalProducts); ?> products in total
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Products</th>
                    <th>Stock Units</th>
                    <th>Stock Value (Cost)</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($categories)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 40px; color: var(--text-muted);">
                            <strong style="display:block; margin-bottom:6px; color: var(--text-secondary);">No categories yet</strong>
                            Add your first category, then assign products to it.<br><br>
                            <button type="button" class="btn btn-primary btn-sm" onclick="openCategoryModal()">Add Category</button>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($categories as $c): ?>
                        <?php $count = (int)$c['product_count']; ?>
                        <tr>
                            <td><strong><?php echo sanitize($c['name']); ?></strong></td>
                            <td style="max-width: 380px; color: var(--text-secondary); font-size: 0.9rem;">
                                <?php echo $c['description'] !== null && $c['description'] !== '' ? sanitize($c['description']) : '<span style="color: var(--text-muted);">No description</span>'; ?>
                            </td>
                            <td>
                                <?php if ($count > 0): ?>
                                    <span class="badge badge-success"><?php echo $count; ?> product(s)</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary">Empty</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo number_format((int)$c['stock_units']); ?></td>
                            <td><strong class="money"><?php echo formatCurrency($c['stock_value']); ?></strong></td>
                            <td style="text-align: right; white-space: nowrap;">
                                <?php $viewRows = [
                                    ['Category name', $c['name']],
                                    ['Description', $c['description'] ?? ''],
                                    ['Products', $count . ' product(s)'],
                                    ['Stock units', number_format((int)$c['stock_units'])],
                                    ['Stock value (cost)', formatCurrency($c['stock_value'])],
                                ]; ?>
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='viewRecord("Category details", <?php echo htmlspecialchars(json_encode($viewRows, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, "UTF-8"); ?>)'>View</button>
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='openEditCategoryModal(<?php echo htmlspecialchars(json_encode($c), ENT_QUOTES, "UTF-8"); ?>)'>Edit</button>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this category?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" <?php echo $count > 0 ? 'disabled title="Category has products"' : ''; ?>>Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="categoryModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="categoryModalTitle">Add Category</h3>
            <button type="button" class="modal-close" onclick="closeCategoryModal()">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="categoryAction" value="add">
                <input type="hidden" name="id" id="categoryId" value="">

                <div class="form-group">
                    <label class="form-label">Category Name *</label>
                    <input type="text" name="name" id="categoryName" class="form-control" maxlength="100" placeholder="e.g. Electronics" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Description</label>
                    <textarea name="description" id="categoryDescription" class="form-control" rows="3" placeholder="Short note about what belongs in this category"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeCategoryModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Category</button>
            </div>
        </form>
    </div>
</div>

<script>
function openCategoryModal() {
    document.getElementById('categoryModalTitle').innerText = 'Add Category';
    document.getElementById('categoryAction').value = 'add';
    document.getElementById('categoryId').value = '';
    document.getElementById('categoryName').value = '';
    document.getElementById('categoryDescription').value = '';
    document.getElementById('categoryModal').classList.add('show');
    document.getElementById('categoryName').focus();
}

function openEditCategoryModal(category) {
    document.getElementById('categoryModalTitle').innerText = 'Edit Category';
    document.getElementById('categoryAction').value = 'edit';
    document.getElementById('categoryId').value = category.id;
    document.getElementById('categoryName').value = category.name;
    document.getElementById('categoryDescription').value = category.description || '';
    document.getElementById('categoryModal').classList.add('show');
    document.getElementById('categoryName').focus();
}

function closeCategoryModal() {
    document.getElementById('categoryModal').classList.remove('show');
}
</script>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
