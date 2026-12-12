<?php
/**
 * Dizoora ERP - Product Enterprise Dashboard
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
require_once __DIR__ . '/../includes/roles.php';
$role = current_role();
if (!in_array($role, ['owner', 'manager'], true)) {
    require __DIR__ . '/../includes/role_dashboard.php';
    exit();
}

// Calculate Statistics (scoped to current business)
$stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE business_id = ?");
$stmt->execute([$businessId]);
$totalSales = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM purchases WHERE business_id = ?");
$stmt->execute([$businessId]);
$totalPurchases = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE business_id = ?");
$stmt->execute([$businessId]);
$totalProducts = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE business_id = ? AND stock_quantity <= min_stock_level");
$stmt->execute([$businessId]);
$lowStockCount = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ?");
$stmt->execute([$businessId]);
$totalExpenses = $stmt->fetchColumn();

$netProfit = $totalSales - ($totalPurchases + $totalExpenses);

// Real monthly series for the last 6 months
$salesSeries = getMonthlySeries($pdo, 'sales', 'sale_date', 'total_amount');
$purchaseSeries = getMonthlySeries($pdo, 'purchases', 'purchase_date', 'total_amount');

// Top products by revenue
$stmtTop = $pdo->prepare("SELECT p.name, COALESCE(SUM(si.subtotal), 0) AS revenue
    FROM sale_items si JOIN products p ON p.id = si.product_id
    WHERE p.business_id = ?
    GROUP BY p.id, p.name ORDER BY revenue DESC LIMIT 5");
$stmtTop->execute([$businessId]);
$topProducts = $stmtTop->fetchAll();

// Sales value per category (second charts row)
$stmt = $pdo->prepare("SELECT COALESCE(c.name, 'Uncategorized') AS label, ROUND(SUM(si.subtotal), 2) AS value
    FROM sale_items si
    JOIN sales s ON s.id = si.sale_id
    JOIN products p ON p.id = si.product_id
    LEFT JOIN categories c ON c.id = p.category_id AND c.business_id = p.business_id
    WHERE s.business_id = ? AND s.voided_at IS NULL
    GROUP BY label ORDER BY value DESC LIMIT 6");
$stmt->execute([$businessId]);
$salesByCategory = $stmt->fetchAll();

// Stock value per category
$stmt = $pdo->prepare("SELECT COALESCE(c.name, 'Uncategorized') AS label, ROUND(SUM(p.stock_quantity * p.cost_price), 2) AS value
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id AND c.business_id = p.business_id
    WHERE p.business_id = ?
    GROUP BY label HAVING value > 0 ORDER BY value DESC LIMIT 6");
$stmt->execute([$businessId]);
$stockByCategory = $stmt->fetchAll();

$expenseSeries = getMonthlySeries($pdo, 'expenses', 'expense_date', 'amount');

// Extra insights: customer revenue, supplier spend, units sold, payment mix, stock levels.
$stmt = $pdo->prepare("SELECT COALESCE(c.name, 'Walk-in Client') AS label, ROUND(SUM(s.total_amount), 2) AS value
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id AND c.business_id = s.business_id
    WHERE s.business_id = ? AND s.voided_at IS NULL
    GROUP BY c.id, c.name ORDER BY value DESC LIMIT 6");
$stmt->execute([$businessId]);
$revenueByCustomer = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT COALESCE(sup.name, 'Unknown supplier') AS label, ROUND(SUM(p.total_amount), 2) AS value
    FROM purchases p
    LEFT JOIN suppliers sup ON sup.id = p.supplier_id AND sup.business_id = p.business_id
    WHERE p.business_id = ? AND p.voided_at IS NULL
    GROUP BY sup.id, sup.name ORDER BY value DESC LIMIT 6");
$stmt->execute([$businessId]);
$purchasesBySupplier = $stmt->fetchAll();

$unitKeys = [];
for ($i = 5; $i >= 0; $i--) {
    $unitKeys[] = date('Y-m', strtotime(date('Y-m-01') . " -$i month"));
}
$stmt = $pdo->prepare("SELECT DATE_FORMAT(s.sale_date, '%Y-%m') AS ym, COALESCE(SUM(si.quantity), 0) AS total
    FROM sale_items si JOIN sales s ON s.id = si.sale_id
    WHERE s.business_id = ? AND s.voided_at IS NULL AND s.sale_date >= ?
    GROUP BY ym");
$stmt->execute([$businessId, $unitKeys[0] . '-01']);
$unitMap = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$unitSeries = ['labels' => $salesSeries['labels'], 'values' => []];
foreach ($unitKeys as $k) {
    $unitSeries['values'][] = (int)($unitMap[$k] ?? 0);
}

$stmt = $pdo->prepare("SELECT COALESCE(SUM(paid_amount), 0) AS paid,
        COALESCE(SUM(total_amount - paid_amount), 0) AS due
    FROM sales WHERE business_id = ? AND voided_at IS NULL");
$stmt->execute([$businessId]);
$paymentMix = $stmt->fetch();

$stmt = $pdo->prepare('SELECT name AS label, stock_quantity AS value FROM products
    WHERE business_id = ? AND stock_quantity > 0 ORDER BY stock_quantity DESC LIMIT 6');
$stmt->execute([$businessId]);
$stockByProduct = $stmt->fetchAll();

$chartPalette = ['#0EA5E9', '#8B5CF6', '#F59E0B', '#10B981', '#F43F5E', '#14B8A6'];

// Fetch Low Stock Items
$stmtLowStock = $pdo->prepare("SELECT p.*, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.business_id = ? AND p.stock_quantity <= p.min_stock_level ORDER BY p.stock_quantity ASC LIMIT 5");
$stmtLowStock->execute([$businessId]);
$lowStockItems = $stmtLowStock->fetchAll();

// Fetch Recent Sales
$stmtSales = $pdo->prepare("SELECT s.*, cust.name as customer_name FROM sales s LEFT JOIN customers cust ON s.customer_id = cust.id WHERE s.business_id = ? ORDER BY s.id DESC LIMIT 5");
$stmtSales->execute([$businessId]);
$recentSales = $stmtSales->fetchAll();

// Setup progress: units, categories, products and the first sale.
$stmt = $pdo->prepare("SELECT COUNT(*) FROM units WHERE business_id = ?");
$stmt->execute([$businessId]);
$setupUnits = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE business_id = ?");
$stmt->execute([$businessId]);
$setupCategories = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM sales WHERE business_id = ?");
$stmt->execute([$businessId]);
$setupSales = (int)$stmt->fetchColumn();

$setupDone = 0;
if ($setupUnits > 0) { $setupDone++; }
if ($setupCategories > 0) { $setupDone++; }
if ((int)$totalProducts > 0) { $setupDone++; }
if ($setupSales > 0) { $setupDone++; }
$setupPercent = (int)round(($setupDone / 4) * 100);

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

include __DIR__ . '/../includes/header.php';
?>

<div class="dash">

<div class="page-header">
    <div>
        <h1 class="page-title">Product Enterprise Overview</h1>
        <p class="page-subtitle">Inventory levels, sales performance &amp; financial analytics</p>
    </div>

    <div class="qa-bar">
        <a href="products.php" class="qa-chip">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add Product
        </a>
        <a href="purchases_create.php" class="qa-chip">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
            New Purchase
        </a>
        <a href="inventory.php" class="qa-chip">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/></svg>
            Adjust Stock
        </a>
        <a href="expenses.php" class="qa-chip">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            Log Expense
        </a>
        <a href="sales_create.php" class="btn btn-primary btn-sm">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            New Sale Order
        </a>
    </div>
</div>

<?php if ($setupPercent < 100): ?>
<div class="card setup-banner">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap;">
        <div style="min-width:220px; flex:1;">
            <h3 class="card-title" style="margin:0 0 4px 0;">Finish your setup</h3>
            <p style="margin:0 0 8px 0; font-size:0.9rem; color:var(--text-muted);">
                <?php echo $setupDone; ?> of 4 basics done: units, categories, products and the first sale.
            </p>
            <div class="setup-progress"><span style="width: <?php echo $setupPercent; ?>%;"></span></div>
        </div>
        <a href="setup.php" class="btn btn-primary btn-sm">Open Setup Guide</a>
    </div>
</div>
<?php endif; ?>

<!-- Stats Cards Grid -->
<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Gross Sales</div>
            <div class="stat-value"><?php echo formatCurrency($totalSales); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>

    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Purchases</div>
            <div class="stat-value"><?php echo formatCurrency($totalPurchases); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        </div>
    </div>

    <div class="stat-card <?php echo ($netProfit >= 0) ? 'c-emerald' : 'c-rose'; ?>">
        <div>
            <div class="stat-title">Net Profit</div>
            <div class="stat-value <?php echo ($netProfit >= 0) ? 'is-pos' : 'is-neg'; ?>"><?php echo formatCurrency($netProfit); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
        </div>
    </div>

    <div class="stat-card c-teal">
        <div>
            <div class="stat-title">Products In Catalog</div>
            <div class="stat-value"><?php echo number_format($totalProducts); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        </div>
    </div>

    <div class="stat-card <?php echo ($lowStockCount > 0) ? 'c-amber' : 'c-emerald'; ?>">
        <div>
            <div class="stat-title">Low Stock Alert</div>
            <div class="stat-value"><?php echo number_format($lowStockCount); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </div>
    </div>
</div>

<!-- Charts row -->
<div class="dashboard-grid three">
    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Sales vs Purchases &middot; last 6 months</h3>
            <div class="chart-legend">
                <span><i style="--dot: var(--c-cyan)"></i>Sales</span>
                <span><i style="--dot: var(--c-violet)"></i>Purchases</span>
            </div>
        </div>
        <div class="chart-container">
            <canvas id="productTrendsChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Cash Flow Mix</h3>
        </div>
        <div class="chart-container donut">
            <canvas id="productMixChart"></canvas>
        </div>
        <div class="legend-list">
            <div class="legend-row"><span><i class="legend-dot" style="--dot: var(--c-cyan)"></i>Sales</span><strong><?php echo formatCurrency($totalSales); ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: var(--c-violet)"></i>Purchases</span><strong><?php echo formatCurrency($totalPurchases); ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: var(--c-amber)"></i>Expenses</span><strong><?php echo formatCurrency($totalExpenses); ?></strong></div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Top Products by Revenue</h3>
        </div>
        <div class="chart-container">
            <canvas id="productTopChart"></canvas>
        </div>
    </div>
</div>

<!-- Second charts row -->
<div class="dashboard-grid three">
    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Sales by Category</h3>
        </div>
        <div class="chart-container donut">
            <canvas id="productCategoryChart"></canvas>
        </div>
        <div class="legend-list">
            <?php if (empty($salesByCategory)): ?>
                <div class="legend-row"><span>No sales recorded yet</span><strong>&mdash;</strong></div>
            <?php else: ?>
                <?php foreach ($salesByCategory as $i => $row): ?>
                    <div class="legend-row">
                        <span><i class="legend-dot" style="--dot: <?php echo $chartPalette[$i % 6]; ?>"></i><?php echo sanitize($row['label']); ?></span>
                        <strong><?php echo formatCurrency($row['value']); ?></strong>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Stock Value by Category</h3>
        </div>
        <div class="chart-container">
            <canvas id="productStockValueChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Expenses &middot; last 6 months</h3>
            <div class="chart-legend">
                <span><i style="--dot: #F59E0B"></i>Expenses</span>
            </div>
        </div>
        <div class="chart-container">
            <canvas id="productExpenseChart"></canvas>
        </div>
    </div>
</div>

<!-- Extra insights -->
<div class="dashboard-grid three">
    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Revenue by Customer</h3>
        </div>
        <div class="chart-container">
            <canvas id="productCustomerChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Purchases by Supplier</h3>
        </div>
        <div class="chart-container">
            <canvas id="productSupplierChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Units Sold &middot; last 6 months</h3>
            <div class="chart-legend">
                <span><i style="--dot: var(--c-cyan)"></i>Units</span>
            </div>
        </div>
        <div class="chart-container">
            <canvas id="productUnitsChart"></canvas>
        </div>
    </div>
</div>

<div class="grid-2col">
    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Payment Status Mix</h3>
        </div>
        <div class="chart-container donut">
            <canvas id="productPaymentChart"></canvas>
        </div>
        <div class="legend-list">
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #10B981"></i>Paid</span><strong><?php echo formatCurrency($paymentMix['paid']); ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #F43F5E"></i>Outstanding</span><strong><?php echo formatCurrency($paymentMix['due']); ?></strong></div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Stock Quantity by Product</h3>
        </div>
        <div class="chart-container">
            <canvas id="productStockChart"></canvas>
        </div>
    </div>
</div>

<!-- Bottom Grid: Low Stock Alert & Recent Sales -->
<div class="grid-2col">

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Low Stock Warning</h3>
            <a href="inventory.php" class="card-link">View All Stock &rarr;</a>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>SKU</th>
                        <th>Current Stock</th>
                        <th>Min Level</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($lowStockItems)): ?>
                        <tr><td colspan="4" style="text-align: center; color: var(--text-muted);">All product inventory levels are optimal.</td></tr>
                    <?php else: ?>
                        <?php foreach ($lowStockItems as $item): ?>
                            <tr>
                                <td><strong><?php echo sanitize($item['name']); ?></strong></td>
                                <td><code><?php echo sanitize($item['sku']); ?></code></td>
                                <td><span class="badge badge-danger"><?php echo $item['stock_quantity'] . ' ' . $item['unit']; ?></span></td>
                                <td><?php echo $item['min_stock_level']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Recent Sales Orders</h3>
            <a href="sales.php" class="card-link">View All Sales &rarr;</a>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Customer</th>
                        <th>Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentSales)): ?>
                        <tr><td colspan="4" style="text-align: center; color: var(--text-muted);">No sales orders recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentSales as $sale): ?>
                            <tr>
                                <td><code><?php echo sanitize($sale['invoice_no']); ?></code></td>
                                <td><?php echo sanitize($sale['customer_name'] ?? 'Walk-in Client'); ?></td>
                                <td><strong><?php echo formatCurrency($sale['total_amount']); ?></strong></td>
                                <td><?php echo renderStatusBadge($sale['payment_status']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

</div><!-- /.dash -->

<script>
document.addEventListener('DOMContentLoaded', () => {
    const css = getComputedStyle(document.querySelector('.app-layout'));
    const cyan = css.getPropertyValue('--c-cyan').trim() || '#0EA5E9';

    DizooraCharts.drawLineChart('productTrendsChart',
        <?php echo json_encode($salesSeries['labels'], $jsonFlags); ?>,
        <?php echo json_encode($salesSeries['values']); ?>,
        <?php echo json_encode($purchaseSeries['values']); ?>,
        { name: 'Sales', name2: 'Purchases', color: cyan, color2: '#8B5CF6' }
    );

    DizooraCharts.drawDonutChart('productMixChart', [
        { label: 'Sales',     value: <?php echo (float)$totalSales; ?>,     color: cyan },
        { label: 'Purchases', value: <?php echo (float)$totalPurchases; ?>, color: '#8B5CF6' },
        { label: 'Expenses',  value: <?php echo (float)$totalExpenses; ?>,  color: '#F59E0B' }
    ], { currency: true, centerLabel: 'Total flow' });

    DizooraCharts.drawHBarChart('productTopChart', [
        <?php foreach ($topProducts as $i => $tp): ?>
        { label: <?php echo json_encode($tp['name'], $jsonFlags); ?>, value: <?php echo (float)$tp['revenue']; ?> },
        <?php endforeach; ?>
    ], { currency: true, empty: 'No sales recorded yet' });

    DizooraCharts.drawDonutChart('productCategoryChart', [
        <?php foreach ($salesByCategory as $i => $row): ?>
        { label: <?php echo json_encode($row['label'], $jsonFlags); ?>, value: <?php echo (float)$row['value']; ?>, color: '<?php echo $chartPalette[$i % 6]; ?>' },
        <?php endforeach; ?>
    ], { currency: true, centerLabel: 'Sales' });

    DizooraCharts.drawHBarChart('productStockValueChart', [
        <?php foreach ($stockByCategory as $i => $row): ?>
        { label: <?php echo json_encode($row['label'], $jsonFlags); ?>, value: <?php echo (float)$row['value']; ?>, color: '<?php echo $chartPalette[$i % 6]; ?>' },
        <?php endforeach; ?>
    ], { currency: true, empty: 'No stock on hand' });

    DizooraCharts.drawLineChart('productExpenseChart',
        <?php echo json_encode($expenseSeries['labels'], $jsonFlags); ?>,
        <?php echo json_encode($expenseSeries['values']); ?>,
        null,
        { name: 'Expenses', color: '#F59E0B' }
    );

    DizooraCharts.drawHBarChart('productCustomerChart', [
        <?php foreach ($revenueByCustomer as $i => $row): ?>
        { label: <?php echo json_encode($row['label'], $jsonFlags); ?>, value: <?php echo (float)$row['value']; ?>, color: '<?php echo $chartPalette[$i % 6]; ?>' },
        <?php endforeach; ?>
    ], { currency: true, empty: 'No sales recorded yet' });

    DizooraCharts.drawHBarChart('productSupplierChart', [
        <?php foreach ($purchasesBySupplier as $i => $row): ?>
        { label: <?php echo json_encode($row['label'], $jsonFlags); ?>, value: <?php echo (float)$row['value']; ?>, color: '<?php echo $chartPalette[$i % 6]; ?>' },
        <?php endforeach; ?>
    ], { currency: true, empty: 'No purchases recorded yet' });

    DizooraCharts.drawBarChart('productUnitsChart',
        <?php echo json_encode($unitSeries['labels'], $jsonFlags); ?>,
        [
            { name: 'Units sold', color: cyan, data: <?php echo json_encode($unitSeries['values']); ?> }
        ],
        { currency: false }
    );

    DizooraCharts.drawDonutChart('productPaymentChart', [
        { label: 'Paid',        value: <?php echo (float)$paymentMix['paid']; ?>, color: '#10B981' },
        { label: 'Outstanding', value: <?php echo (float)$paymentMix['due']; ?>,  color: '#F43F5E' }
    ], { currency: true, centerLabel: 'Total billed' });

    DizooraCharts.drawHBarChart('productStockChart', [
        <?php foreach ($stockByProduct as $i => $row): ?>
        { label: <?php echo json_encode($row['label'], $jsonFlags); ?>, value: <?php echo (int)$row['value']; ?>, color: '<?php echo $chartPalette[$i % 6]; ?>' },
        <?php endforeach; ?>
    ], { currency: false, empty: 'No stock on hand' });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
