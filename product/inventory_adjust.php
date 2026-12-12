<?php
/**
 * Dizoora ERP - Stock adjustment
 *
 * Adds, removes or sets the stock of one product. Every change is written
 * to the movement log and posted to the ledger.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$businessId = (int)$businessId;
$userId = (int)($_SESSION['user_id'] ?? 0);

require_once __DIR__ . '/module_helper.php';
finance_settings($pdo, $businessId);
sp_ensure_schema($pdo);

$csrfToken = generateCSRFToken();
$productId = (int)($_GET['product_id'] ?? $_POST['product_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: inventory_adjust.php');
        exit();
    }

    try {
        $result = sp_adjust_stock(
            $pdo,
            $businessId,
            $userId,
            (int)($_POST['product_id'] ?? 0),
            (string)($_POST['mode'] ?? 'In'),
            (int)($_POST['quantity'] ?? 0),
            (string)($_POST['reason'] ?? '')
        );
        setFlash('success', 'Stock updated. New quantity: ' . number_format($result['new_qty']) . '. Journal posted for ' . formatCurrency($result['value']) . '.');
        header('Location: inventory_ledger.php?product_id=' . (int)($_POST['product_id'] ?? 0));
        exit();
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        header('Location: inventory_adjust.php?product_id=' . (int)($_POST['product_id'] ?? 0));
        exit();
    }
}

$stmt = $pdo->prepare("SELECT p.*, c.name AS category_name
    FROM products p LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.business_id = ? ORDER BY p.name ASC");
$stmt->execute([$businessId]);
$products = $stmt->fetchAll();

$selected = null;
foreach ($products as $p) {
    if ((int)$p['id'] === $productId) {
        $selected = $p;
        break;
    }
}

$stmt = $pdo->prepare("SELECT l.*, p.name AS product_name, p.sku, p.cost_price
    FROM stock_logs l JOIN products p ON p.id = l.product_id
    WHERE p.business_id = ?
    ORDER BY l.id DESC LIMIT 10");
$stmt->execute([$businessId]);
$recent = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-teal">

<?php sp_nav('inventory', 'adjust'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Adjust Stock</h1>
        <p class="page-subtitle">Record a stock gain, a loss or the result of a physical count</p>
    </div>
    <div class="btn-row">
        <a href="inventory.php" class="btn btn-secondary">&larr; Back to Stock</a>
        <a href="inventory_ledger.php" class="btn btn-secondary">Movement Log</a>
    </div>
</div>

<div class="doc-layout">

    <div class="card">
        <h3 class="card-heading" style="margin-bottom:10px;">Stock Adjustment</h3>

        <form action="inventory_adjust.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

            <div class="form-group">
                <label class="form-label">Product *</label>
                <select name="product_id" class="form-control" required>
                    <option value="">Select product</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?php echo (int)$p['id']; ?>" <?php echo (int)$p['id'] === $productId ? 'selected' : ''; ?>>
                            <?php echo sanitize($p['name']) . ' [' . sanitize($p['sku']) . '] — ' . number_format((int)$p['stock_quantity']) . ' ' . sanitize($p['unit']) . ' on hand'; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-grid-3">
                <div class="form-group">
                    <label class="form-label">Movement *</label>
                    <select name="mode" class="form-control" required>
                        <option value="In">Add stock (+)</option>
                        <option value="Out">Remove stock (−)</option>
                        <option value="Set">Set exact count</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Quantity *</label>
                    <input type="number" name="quantity" class="form-control" min="0" value="1" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Value</label>
                    <input type="text" class="form-control is-computed" value="Quantity × unit cost" readonly>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Reason *</label>
                <input type="text" name="reason" class="form-control" placeholder="Damage, loss, stock count, return to supplier" required>
            </div>

            <div class="btn-row" style="justify-content: flex-end;">
                <a href="inventory.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Adjustment</button>
            </div>
        </form>

        <div class="muted" style="margin-top:10px;font-size:.78rem;">
            A gain debits Inventory and credits Operating Expenses. A loss debits Operating Expenses and credits Inventory. The value uses the current unit cost.
        </div>
    </div>

    <div class="doc-side">
        <?php if ($selected): ?>
            <div class="card">
                <h3 class="card-heading"><?php echo sanitize($selected['name']); ?></h3>
                <div class="sum-list">
                    <div class="sum-row"><span>SKU</span><span><?php echo sanitize($selected['sku']); ?></span></div>
                    <div class="sum-row"><span>Category</span><span><?php echo sanitize($selected['category_name'] ?? '—'); ?></span></div>
                    <div class="sum-row"><span>On hand</span><span><?php echo number_format((int)$selected['stock_quantity']) . ' ' . sanitize($selected['unit']); ?></span></div>
                    <div class="sum-row"><span>Min level</span><span><?php echo number_format((int)$selected['min_stock_level']); ?></span></div>
                    <div class="sum-row"><span>Unit cost</span><span><?php echo formatCurrency($selected['cost_price']); ?></span></div>
                    <div class="sum-row"><span>Stock value</span><span><?php echo formatCurrency((int)$selected['stock_quantity'] * (float)$selected['cost_price']); ?></span></div>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <h3 class="card-heading">Recent Movements</h3>
            <?php if (empty($recent)): ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0 0;">No stock movement recorded yet.</p>
            <?php else: ?>
                <div class="sum-list">
                    <?php foreach ($recent as $log): ?>
                        <div class="sum-row">
                            <span>
                                <?php echo sanitize($log['product_name']); ?>
                                <div class="muted" style="font-size:.72rem;">
                                    <?php echo date('M d, Y H:i', strtotime($log['created_at'])); ?>
                                    · <?php echo sanitize($log['reason'] ?: $log['type']); ?>
                                </div>
                            </span>
                            <span class="<?php echo $log['type'] === 'Out' ? 'neg' : 'pos'; ?>">
                                <?php echo ($log['type'] === 'Out' ? '−' : ($log['type'] === 'In' ? '+' : '=')) . number_format((int)$log['quantity']); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
