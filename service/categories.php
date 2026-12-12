<?php
/**
 * Dizoora ERP - Service Categories
 *
 * Add, rename and delete the groups that hold your services.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
svc_ensure_schema($pdo);
$csrfToken = generateCSRFToken();
$userId = (int)($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security check failed. Try again.');
        header('Location: categories.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    try {
        if ($action === 'add' || $action === 'edit') {
            if ($name === '') {
                throw new RuntimeException('Enter a category name.');
            }

            $stmt = $pdo->prepare('SELECT COUNT(*) FROM service_categories WHERE business_id = ? AND name = ? AND id <> ?');
            $stmt->execute([$businessId, $name, $id]);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException('A category with this name already exists.');
            }

            if ($action === 'add') {
                $pdo->prepare('INSERT INTO service_categories (business_id, name, description) VALUES (?, ?, ?)')
                    ->execute([$businessId, $name, $description !== '' ? $description : null]);
                setFlash('success', 'Category "' . sanitize($name) . '" added.');
            } else {
                $pdo->prepare('UPDATE service_categories SET name = ?, description = ? WHERE id = ? AND business_id = ?')
                    ->execute([$name, $description !== '' ? $description : null, $id, $businessId]);
                setFlash('success', 'Category updated.');
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM services WHERE category_id = ? AND business_id = ?');
            $stmt->execute([$id, $businessId]);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException('This category still holds services. Move or delete those services first.');
            }
            $pdo->prepare('DELETE FROM service_categories WHERE id = ? AND business_id = ?')->execute([$id, $businessId]);
            setFlash('success', 'Category deleted.');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: categories.php');
    exit();
}

$stmt = $pdo->prepare("SELECT c.*,
        (SELECT COUNT(*) FROM services s WHERE s.category_id = c.id AND s.business_id = c.business_id) AS service_count
    FROM service_categories c
    WHERE c.business_id = ?
    ORDER BY c.name ASC");
$stmt->execute([$businessId]);
$categories = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM services WHERE business_id = ? AND (category_id IS NULL OR category_id = 0)");
$stmt->execute([$businessId]);
$uncategorized = (int)$stmt->fetchColumn();

$totalCategories = count($categories);
$usedCategories = 0;
foreach ($categories as $cat) {
    if ((int)$cat['service_count'] > 0) {
        $usedCategories++;
    }
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="service_ui.css?v=<?php echo filemtime(__DIR__ . '/service_ui.css'); ?>">

<div class="svc-page">

<div class="page-header">
    <div>
        <h1 class="page-title">Service Categories</h1>
        <p class="page-subtitle">Group your services, for example IT, Support or Design</p>
    </div>
    <div class="page-actions">
        <a href="services.php" class="btn btn-secondary">Open Services</a>
        <button type="button" class="btn btn-primary" onclick="openCategoryModal()">+ Add Category</button>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div><div class="stat-title">Total Categories</div><div class="stat-value"><?php echo $totalCategories; ?></div></div>
    </div>
    <div class="stat-card">
        <div><div class="stat-title">In Use</div><div class="stat-value"><?php echo $usedCategories; ?></div></div>
    </div>
    <div class="stat-card">
        <div><div class="stat-title">Empty</div><div class="stat-value"><?php echo $totalCategories - $usedCategories; ?></div></div>
    </div>
    <div class="stat-card">
        <div><div class="stat-title">Services Without Category</div><div class="stat-value"><?php echo $uncategorized; ?></div></div>
    </div>
</div>

<div class="card" style="padding: 10px 12px; margin-bottom: 10px;">
    <input type="text" id="tableSearchInput" class="form-control" placeholder="Search category name or description..." style="max-width: 420px;">
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Services</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($categories)): ?>
                    <tr><td colspan="4">
                        <div class="empty-note">
                            No categories yet. Add your first category, then assign services to it.<br><br>
                            <button type="button" class="btn btn-primary btn-sm" onclick="openCategoryModal()">Add Category</button>
                        </div>
                    </td></tr>
                <?php else: ?>
                    <?php foreach ($categories as $c): ?>
                        <?php $count = (int)$c['service_count']; ?>
                        <tr>
                            <td><strong><?php echo sanitize($c['name']); ?></strong></td>
                            <td style="color: #475569;"><?php echo $c['description'] !== null && $c['description'] !== '' ? sanitize($c['description']) : '<span style="color:#94A3B8;">No description</span>'; ?></td>
                            <td>
                                <?php if ($count > 0): ?>
                                    <span class="badge badge-success"><?php echo $count; ?> service(s)</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary">Empty</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <?php $viewRows = [
                                    ['Category', $c['name']],
                                    ['Description', $c['description'] ?? ''],
                                    ['Services', $count . ' service(s)'],
                                ]; ?>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="viewRecord('Category details', <?php echo htmlspecialchars(json_encode($viewRows, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>)">View</button>
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='openEditModal(<?php echo htmlspecialchars(json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, "UTF-8"); ?>)'>Edit</button>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this category?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" <?php echo $count > 0 ? 'disabled title="Category has services"' : ''; ?>>Delete</button>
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
                    <input type="text" name="name" id="categoryName" class="form-control" maxlength="100" placeholder="e.g. IT Support" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Description</label>
                    <textarea name="description" id="categoryDescription" class="form-control" rows="3" placeholder="What belongs in this category"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeCategoryModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Category</button>
            </div>
        </form>
    </div>
</div>

</div><!-- /.svc-page -->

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

function openEditModal(c) {
    document.getElementById('categoryModalTitle').innerText = 'Edit Category';
    document.getElementById('categoryAction').value = 'edit';
    document.getElementById('categoryId').value = c.id;
    document.getElementById('categoryName').value = c.name;
    document.getElementById('categoryDescription').value = c.description || '';
    document.getElementById('categoryModal').classList.add('show');
}

function closeCategoryModal() {
    document.getElementById('categoryModal').classList.remove('show');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
