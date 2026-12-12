<?php
/**
 * Dizoora ERP - Report library
 *
 * Lists every report by name. Each report opens on its own page with
 * filters, print and Excel export.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

require_once __DIR__ . '/module_helper.php';
require_once __DIR__ . '/report_definitions.php';

$pdo = getDBConnection('product');
$businessId = (int)$businessId;
sp_ensure_schema($pdo);

$salesCount = (int)$pdo->query('SELECT COUNT(*) FROM sales WHERE business_id = ' . $businessId . ' AND voided_at IS NULL')->fetchColumn();
$today = date('Y-m-d');
$todaySales = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE business_id = $businessId AND voided_at IS NULL AND sale_date = '$today'")->fetchColumn();
$openBalance = (float)$pdo->query("SELECT COALESCE(SUM(total_amount - paid_amount - COALESCE((SELECT SUM(total_amount) FROM sales_returns r WHERE r.sale_id = sales.id), 0)), 0)
    FROM sales WHERE business_id = $businessId AND voided_at IS NULL")->fetchColumn();
$lowStock = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE business_id = ' . $businessId . ' AND stock_quantity <= min_stock_level')->fetchColumn();

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-cyan">

<div class="page-header">
    <div>
        <h1 class="page-title">Reports</h1>
        <p class="page-subtitle">Choose a report. Each one has its own filters, print view and Excel export.</p>
    </div>
    <div class="btn-row">
        <a href="../finance/trial_balance.php" class="btn btn-secondary">Finance reports</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-cyan"><div><div class="stat-title">Sales Invoices</div><div class="stat-value"><?php echo number_format($salesCount); ?></div></div></div>
    <div class="stat-card c-emerald"><div><div class="stat-title">Sales Today</div><div class="stat-value"><?php echo formatCurrency($todaySales); ?></div></div></div>
    <div class="stat-card c-rose"><div><div class="stat-title">Customer Balance</div><div class="stat-value"><?php echo formatCurrency($openBalance); ?></div></div></div>
    <div class="stat-card c-amber"><div><div class="stat-title">Items To Reorder</div><div class="stat-value"><?php echo number_format($lowStock); ?></div></div></div>
</div>

<?php foreach (product_report_groups() as $group => $reports): ?>
    <h3 class="card-heading" style="margin:16px 0 8px;"><?php echo sanitize($group); ?></h3>
    <div class="report-grid">
        <?php foreach ($reports as $key => $report): ?>
            <a class="report-tile" href="report_view.php?report=<?php echo urlencode($key); ?>">
                <div class="report-tile-icon">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/></svg>
                </div>
                <div class="report-tile-body">
                    <span class="report-tile-name"><?php echo sanitize($report['title']); ?></span>
                    <span class="report-tile-desc"><?php echo sanitize($report['desc']); ?></span>
                </div>
                <span class="report-tile-go">Open &rarr;</span>
            </a>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
