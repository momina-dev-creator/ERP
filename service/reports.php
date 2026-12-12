<?php
/**
 * Dizoora ERP - Service report library
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
$businessId = (int)$businessId;

require_once __DIR__ . '/report_definitions.php';

$stmt = $pdo->prepare("SELECT COUNT(*) AS invoices, COALESCE(SUM(amount), 0) AS billed, COALESCE(SUM(paid_amount), 0) AS paid
    FROM invoices WHERE business_id = ? AND voided_at IS NULL");
$stmt->execute([$businessId]);
$invoiceSummary = $stmt->fetch();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM service_orders WHERE business_id = ?');
$stmt->execute([$businessId]);
$orderCount = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ?');
$stmt->execute([$businessId]);
$expenseTotal = (float)$stmt->fetchColumn();

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-teal">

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
    <div class="stat-card c-cyan"><div><div class="stat-title">Invoices</div><div class="stat-value"><?php echo number_format((int)$invoiceSummary['invoices']); ?></div></div></div>
    <div class="stat-card c-emerald"><div><div class="stat-title">Billed</div><div class="stat-value"><?php echo formatCurrency($invoiceSummary['billed']); ?></div></div></div>
    <div class="stat-card c-rose"><div><div class="stat-title">Balance</div><div class="stat-value"><?php echo formatCurrency((float)$invoiceSummary['billed'] - (float)$invoiceSummary['paid']); ?></div></div></div>
    <div class="stat-card c-amber"><div><div class="stat-title">Service Orders</div><div class="stat-value"><?php echo number_format($orderCount); ?></div></div></div>
</div>

<?php foreach (service_report_groups() as $group => $reports): ?>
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

<p class="muted" style="font-size:.76rem;margin-top:14px;">Total expenses recorded: <?php echo formatCurrency($expenseTotal); ?></p>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
