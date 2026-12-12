<?php
/**
 * Dizoora ERP - Stock movement log
 *
 * Every in, out and adjustment, from sales, purchases and manual counts.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$businessId = (int)$businessId;

require_once __DIR__ . '/module_helper.php';

$productId = (int)($_GET['product_id'] ?? 0);
$type      = (string)($_GET['type'] ?? '');
$from      = trim((string)($_GET['from'] ?? ''));
$to        = trim((string)($_GET['to'] ?? ''));

$where  = ['p.business_id = ?'];
$params = [$businessId];

if ($productId > 0) {
    $where[]  = 'l.product_id = ?';
    $params[] = $productId;
}
if (in_array($type, ['In', 'Out', 'Adjustment'], true)) {
    $where[]  = 'l.type = ?';
    $params[] = $type;
}
if ($from !== '' && strtotime($from)) {
    $where[]  = 'l.created_at >= ?';
    $params[] = date('Y-m-d 00:00:00', strtotime($from));
}
if ($to !== '' && strtotime($to)) {
    $where[]  = 'l.created_at <= ?';
    $params[] = date('Y-m-d 23:59:59', strtotime($to));
}

$sql = "SELECT l.*, p.name AS product_name, p.sku, p.unit, p.cost_price
    FROM stock_logs l
    JOIN products p ON p.id = l.product_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY l.id DESC
    LIMIT 300";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$totalIn = 0;
$totalOut = 0;
$totalValue = 0.0;
foreach ($logs as $log) {
    if ($log['type'] === 'Out') {
        $totalOut += (int)$log['quantity'];
    } elseif ($log['type'] === 'In') {
        $totalIn += (int)$log['quantity'];
    }
    $totalValue += (int)$log['quantity'] * (float)$log['cost_price'];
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

$hasFilter = $productId > 0 || $type !== '' || $from !== '' || $to !== '';

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-teal">

<?php sp_nav('inventory', 'ledger'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Stock Movement Log</h1>
        <p class="page-subtitle">Every stock change with its reason and value</p>
    </div>
    <div class="btn-row">
        <a href="inventory.php" class="btn btn-secondary">&larr; Back to Stock</a>
        <a href="inventory_adjust.php<?php echo $selected ? '?product_id=' . (int)$selected['id'] : ''; ?>" class="btn btn-primary">Adjust Stock</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Movements</div>
            <div class="stat-value"><?php echo number_format(count($logs)); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 6H3"/><path d="M21 12H3"/><path d="M21 18H3"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Units In</div>
            <div class="stat-value"><?php echo number_format($totalIn); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-rose">
        <div>
            <div class="stat-title">Units Out</div>
            <div class="stat-value"><?php echo number_format($totalOut); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 18 13.5 8.5 8.5 13.5 1 6"/><polyline points="17 18 23 18 23 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-teal">
        <div>
            <div class="stat-title">Value at Cost</div>
            <div class="stat-value"><?php echo formatCurrency($totalValue); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
</div>

<?php if ($selected): ?>
    <div class="card" style="margin-bottom:10px;">
        <div class="sum-list" style="margin:0;">
            <div class="sum-row"><span>Product</span><span><?php echo sanitize($selected['name']) . ' [' . sanitize($selected['sku']) . ']'; ?></span></div>
            <div class="sum-row"><span>On hand now</span><span><?php echo number_format((int)$selected['stock_quantity']) . ' ' . sanitize($selected['unit']); ?></span></div>
            <div class="sum-row"><span>Min level</span><span><?php echo number_format((int)$selected['min_stock_level']); ?></span></div>
            <div class="sum-row"><span>Stock value</span><span><?php echo formatCurrency((int)$selected['stock_quantity'] * (float)$selected['cost_price']); ?></span></div>
        </div>
    </div>
<?php endif; ?>

<div class="card" style="padding: 0;">
    <div class="card-toolbar">
        <h3 class="card-heading">Movement History</h3>
        <span class="badge badge-info">Latest 300 entries</span>
    </div>

    <form action="inventory_ledger.php" method="GET" class="mod-filter">
        <div class="form-group">
            <label class="form-label">Product</label>
            <select name="product_id" class="form-control">
                <option value="">All products</option>
                <?php foreach ($products as $p): ?>
                    <option value="<?php echo (int)$p['id']; ?>" <?php echo (int)$p['id'] === $productId ? 'selected' : ''; ?>>
                        <?php echo sanitize($p['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Type</label>
            <select name="type" class="form-control">
                <option value="">All</option>
                <option value="In" <?php echo $type === 'In' ? 'selected' : ''; ?>>Stock in</option>
                <option value="Out" <?php echo $type === 'Out' ? 'selected' : ''; ?>>Stock out</option>
                <option value="Adjustment" <?php echo $type === 'Adjustment' ? 'selected' : ''; ?>>Adjustment</option>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">From</label>
            <input type="date" name="from" class="form-control" value="<?php echo sanitize($from); ?>">
        </div>
        <div class="form-group">
            <label class="form-label">To</label>
            <input type="date" name="to" class="form-control" value="<?php echo sanitize($to); ?>">
        </div>
        <button type="submit" class="btn btn-primary">Filter</button>
        <?php if ($hasFilter): ?>
            <a href="inventory_ledger.php" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Type</th>
                    <th class="num">Qty</th>
                    <th class="num">Value at Cost</th>
                    <th>Reason</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="7">
                            <?php echo $hasFilter ? 'No movement matches this filter.' : 'No stock movement recorded yet. Sales, purchases and adjustments appear here.'; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <?php $sign = $log['type'] === 'Out' ? '-' : ($log['type'] === 'In' ? '+' : '='); ?>
                        <tr>
                            <td><?php echo date('M d, Y H:i', strtotime($log['created_at'])); ?></td>
                            <td><strong><?php echo sanitize($log['product_name']); ?></strong></td>
                            <td><code><?php echo sanitize($log['sku']); ?></code></td>
                            <td>
                                <?php if ($log['type'] === 'In'): ?>
                                    <span class="badge badge-success">Stock In</span>
                                <?php elseif ($log['type'] === 'Out'): ?>
                                    <span class="badge badge-danger">Stock Out</span>
                                <?php else: ?>
                                    <span class="badge badge-info">Adjustment</span>
                                <?php endif; ?>
                            </td>
                            <td class="num <?php echo $log['type'] === 'Out' ? 'neg' : 'pos'; ?>">
                                <strong><?php echo $sign . number_format((int)$log['quantity']); ?></strong>
                            </td>
                            <td class="num"><?php echo formatCurrency((int)$log['quantity'] * (float)$log['cost_price']); ?></td>
                            <td><?php echo sanitize($log['reason'] ?: '—'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="4">Total</td>
                        <td class="num"><?php echo '+' . number_format($totalIn) . ' / -' . number_format($totalOut); ?></td>
                        <td class="num"><?php echo formatCurrency($totalValue); ?></td>
                        <td></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
