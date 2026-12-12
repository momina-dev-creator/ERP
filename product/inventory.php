<?php
/**
 * Dizoora ERP - Stock overview
 *
 * On-hand quantities and stock value for every product, with the
 * reorder list. Adjustments and the full movement log have their own pages.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$businessId = (int)$businessId;

require_once __DIR__ . '/module_helper.php';

$q            = trim((string)($_GET['q'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');

$where  = ['p.business_id = ?'];
$params = [$businessId];

if ($q !== '') {
    $where[]  = '(p.name LIKE ? OR p.sku LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($statusFilter === 'low') {
    $where[] = 'p.stock_quantity > 0 AND p.stock_quantity <= p.min_stock_level';
} elseif ($statusFilter === 'out') {
    $where[] = 'p.stock_quantity <= 0';
} elseif ($statusFilter === 'ok') {
    $where[] = 'p.stock_quantity > p.min_stock_level';
}

$stmt = $pdo->prepare("SELECT p.*, c.name AS category_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY (p.stock_quantity - p.min_stock_level) ASC, p.name ASC");
$stmt->execute($params);
$products = $stmt->fetchAll();

// Alternative (larger) unit per product, for the on-hand breakdown.
$productAltUnits = [];
$stmt = $pdo->prepare("SELECT pu.product_id, pu.conversion_factor, u.short_name
    FROM product_units pu
    JOIN units u ON u.id = pu.unit_id
    JOIN products p ON p.id = pu.product_id
    WHERE p.business_id = ?
    ORDER BY pu.conversion_factor DESC");
$stmt->execute([$businessId]);
foreach ($stmt->fetchAll() as $row) {
    $pid = (int)$row['product_id'];
    if (!isset($productAltUnits[$pid])) {
        $productAltUnits[$pid] = $row;
    }
}

// Totals over all products of this business, not only the filtered rows.
$stmt = $pdo->prepare("SELECT COUNT(*) AS skus,
        COALESCE(SUM(stock_quantity), 0) AS units,
        COALESCE(SUM(stock_quantity * cost_price), 0) AS cost_value,
        COALESCE(SUM(GREATEST(stock_quantity, 0) * selling_price), 0) AS sale_value,
        SUM(CASE WHEN stock_quantity <= 0 THEN 1 ELSE 0 END) AS out_count,
        SUM(CASE WHEN stock_quantity > 0 AND stock_quantity <= min_stock_level THEN 1 ELSE 0 END) AS low_count
    FROM products WHERE business_id = ?");
$stmt->execute([$businessId]);
$totals = $stmt->fetch();
$reorder = (int)$totals['out_count'] + (int)$totals['low_count'];

$hasFilter = $q !== '' || $statusFilter !== '';

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-teal">

<?php sp_nav('inventory', 'list'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Stock Overview</h1>
        <p class="page-subtitle">What is on hand, what it is worth and what needs a new order</p>
    </div>
    <div class="btn-row">
        <a href="inventory_ledger.php" class="btn btn-secondary">Movement Log</a>
        <a href="inventory_adjust.php" class="btn btn-primary">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Adjust Stock
        </a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">SKUs Tracked</div>
            <div class="stat-value"><?php echo number_format((int)$totals['skus']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-teal">
        <div>
            <div class="stat-title">Units On Hand</div>
            <div class="stat-value"><?php echo number_format((int)$totals['units']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Stock Value at Cost</div>
            <div class="stat-value"><?php echo formatCurrency($totals['cost_value']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
    <div class="stat-card <?php echo $reorder > 0 ? 'c-amber' : 'c-violet'; ?>">
        <div>
            <div class="stat-title">Needs Reorder</div>
            <div class="stat-value"><?php echo number_format($reorder); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="card-toolbar">
        <h3 class="card-heading">Warehouse Stock</h3>
        <span class="badge badge-info"><?php echo number_format((int)$totals['out_count']); ?> out · <?php echo number_format((int)$totals['low_count']); ?> low · <?php echo formatCurrency($totals['sale_value']); ?> at selling price</span>
    </div>

    <form action="inventory.php" method="GET" class="mod-filter">
        <div class="form-group">
            <label class="form-label">Search</label>
            <input type="text" name="q" class="form-control" placeholder="Product or SKU" value="<?php echo sanitize($q); ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Stock Status</label>
            <select name="status" class="form-control">
                <option value="">All</option>
                <option value="ok" <?php echo $statusFilter === 'ok' ? 'selected' : ''; ?>>In stock</option>
                <option value="low" <?php echo $statusFilter === 'low' ? 'selected' : ''; ?>>Low stock</option>
                <option value="out" <?php echo $statusFilter === 'out' ? 'selected' : ''; ?>>Out of stock</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Filter</button>
        <?php if ($hasFilter): ?>
            <a href="inventory.php" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product</th>
                    <th>Category</th>
                    <th class="num">On Hand</th>
                    <th class="num">Min</th>
                    <th class="num">Unit Cost</th>
                    <th class="num">Stock Value</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="9">
                            <?php echo $hasFilter ? 'No product matches this filter.' : 'No products yet. Add products first.'; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products as $p): ?>
                        <?php
                        $qty = (int)$p['stock_quantity'];
                        $min = (int)$p['min_stock_level'];
                        $cost = (float)$p['cost_price'];
                        if ($qty <= 0) {
                            $status = '<span class="badge badge-danger">Out of Stock</span>';
                            $qtyClass = 'is-out';
                        } elseif ($qty <= $min) {
                            $status = '<span class="badge badge-warning">Low Stock</span>';
                            $qtyClass = 'is-low';
                        } else {
                            $status = '<span class="badge badge-success">In Stock</span>';
                            $qtyClass = 'is-ok';
                        }
                        ?>
                        <tr>
                            <td><code><?php echo sanitize($p['sku']); ?></code></td>
                            <td><strong><?php echo sanitize($p['name']); ?></strong></td>
                            <td><?php echo sanitize($p['category_name'] ?? '—'); ?></td>
                            <td class="num">
                                <strong class="qty-figure <?php echo $qtyClass; ?>"><?php echo number_format($qty); ?> <?php echo sanitize($p['unit']); ?></strong>
                                <?php if (isset($productAltUnits[(int)$p['id']]) && $qty > 0): ?>
                                    <?php
                                    $alt = $productAltUnits[(int)$p['id']];
                                    $factor = (float)$alt['conversion_factor'];
                                    ?>
                                    <?php if ($factor > 1): ?>
                                        <?php $altCount = (int)floor($qty / $factor); $rem = $qty - ($altCount * $factor); ?>
                                        <?php if ($altCount > 0): ?>
                                            <div class="muted" style="font-size:.72rem;">
                                                = <?php echo number_format($altCount); ?> <?php echo sanitize($alt['short_name']); ?><?php echo $rem > 0 ? ' + ' . $rem . ' ' . sanitize($p['unit']) : ''; ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?php echo number_format($min); ?></td>
                            <td class="num"><?php echo formatCurrency($cost); ?></td>
                            <td class="num"><?php echo formatCurrency(max(0, $qty) * $cost); ?></td>
                            <td><?php echo $status; ?></td>
                            <td style="text-align: right;">
                                <div class="btn-row" style="justify-content: flex-end;">
                                    <a href="inventory_adjust.php?product_id=<?php echo (int)$p['id']; ?>" class="btn btn-secondary btn-sm">Adjust</a>
                                    <a href="inventory_ledger.php?product_id=<?php echo (int)$p['id']; ?>" class="btn btn-secondary btn-sm">Ledger</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card" style="margin-top:10px;">
    <p class="muted" style="margin:0;font-size:.82rem;">
        Sales remove stock and purchases add stock automatically. Use Adjust Stock for damage, loss or a physical count. Every movement is listed on the Movement Log page.
    </p>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
