<?php
/**
 * Dizoora ERP - Notifications
 *
 * One place for stock, receivable and purchase alerts.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';

platform_ensure_tables($pdo);
$alerts = platform_alerts($pdo, $businessId, $businessType);
$total = count($alerts['out']) + count($alerts['low']) + count($alerts['overdue']) + $alerts['pending_po'];

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-amber">

<?php platform_nav('notifications'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Notifications</h1>
        <p class="page-subtitle">Stock, receivables and purchase orders that need a decision</p>
    </div>
    <div class="btn-row">
        <a href="index.php" class="btn btn-secondary">Platform Overview</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-rose">
        <div>
            <div class="stat-title">Out of Stock</div>
            <div class="stat-value"><?php echo number_format(count($alerts['out'])); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Low Stock</div>
            <div class="stat-value"><?php echo number_format(count($alerts['low'])); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </div>
    </div>
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Overdue Invoices</div>
            <div class="stat-value"><?php echo number_format(count($alerts['overdue'])); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
    </div>
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Stale Pending Orders</div>
            <div class="stat-value"><?php echo number_format($alerts['pending_po']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        </div>
    </div>
</div>

<?php if ($total === 0): ?>
    <div class="card">
        <p class="muted" style="margin:0;">Nothing needs attention now. Stock levels, receivables and purchase orders are in order.</p>
    </div>
<?php endif; ?>

<div class="doc-layout">
    <div class="card">
        <div class="card-toolbar">
            <h3 class="card-heading">Stock Warnings</h3>
            <span class="badge badge-warning"><?php echo count($alerts['out']) + count($alerts['low']); ?> item(s)</span>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Product</th>
                        <th class="num">On Hand</th>
                        <th class="num">Min</th>
                        <th>State</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($alerts['out']) && empty($alerts['low'])): ?>
                        <tr><td colspan="5">Every product is above its minimum level.</td></tr>
                    <?php else: ?>
                        <?php foreach (array_merge($alerts['out'], $alerts['low']) as $item): ?>
                            <tr>
                                <td><code><?php echo sanitize($item['sku']); ?></code></td>
                                <td><strong><?php echo sanitize($item['name']); ?></strong></td>
                                <td class="num <?php echo (int)$item['stock_quantity'] <= 0 ? 'neg' : ''; ?>">
                                    <?php echo number_format((int)$item['stock_quantity']) . ' ' . sanitize($item['unit']); ?>
                                </td>
                                <td class="num"><?php echo number_format((int)$item['min_stock_level']); ?></td>
                                <td>
                                    <?php echo (int)$item['stock_quantity'] <= 0
                                        ? '<span class="badge badge-danger">Out</span>'
                                        : '<span class="badge badge-warning">Low</span>'; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="doc-side">
        <div class="card">
            <h3 class="card-heading">Overdue Receivables</h3>
            <?php if (empty($alerts['overdue'])): ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0 0;">No customer balance older than 30 days.</p>
            <?php else: ?>
                <div class="sum-list">
                    <?php foreach ($alerts['overdue'] as $invoice): ?>
                        <div class="sum-row">
                            <span>
                                <?php echo sanitize($invoice['customer_name'] ?? 'Walk-in Client'); ?>
                                <div class="muted" style="font-size:.72rem;">
                                    <?php echo sanitize($invoice['invoice_no']); ?> ·
                                    <?php echo date('M d, Y', strtotime($invoice['sale_date'])); ?>
                                </div>
                            </span>
                            <span class="neg"><?php echo formatCurrency((float)$invoice['total_amount'] - (float)$invoice['paid_amount']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h3 class="card-heading">Where to Act</h3>
            <div class="sum-list">
                <div class="sum-row"><span>Stock levels</span><a href="../product/inventory.php">Open stock</a></div>
                <div class="sum-row"><span>Receivables</span><a href="../finance/receivables.php">Open receivables</a></div>
                <div class="sum-row"><span>Purchase orders</span><a href="../product/purchases.php">Open purchases</a></div>
            </div>
        </div>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
