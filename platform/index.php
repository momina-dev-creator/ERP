<?php
/**
 * Dizoora ERP - Platform overview
 *
 * System status, record counts and the state of every platform feature.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';

platform_ensure_tables($pdo);

$status = platform_migration_status($pdo);
$pending = 0;
foreach ($status as $row) {
    if ($row['applied_at'] === null) {
        $pending++;
    }
}

$count = static function (PDO $pdo, string $sql, array $params): int {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
};

$counts = [
    'products' => platform_table_exists($pdo, 'products') ? $count($pdo, 'SELECT COUNT(*) FROM products WHERE business_id = ?', [$businessId]) : 0,
    'customers' => platform_column_exists($pdo, 'customers', 'business_id')
        ? $count($pdo, 'SELECT COUNT(*) FROM customers WHERE business_id = ?', [$businessId])
        : $count($pdo, 'SELECT COUNT(*) FROM customers', []),
    'sales' => platform_table_exists($pdo, 'sales') ? $count($pdo, 'SELECT COUNT(*) FROM sales WHERE business_id = ?', [$businessId]) : 0,
    'purchases' => platform_table_exists($pdo, 'purchases') ? $count($pdo, 'SELECT COUNT(*) FROM purchases WHERE business_id = ?', [$businessId]) : 0,
    'payments' => platform_table_exists($pdo, 'finance_payments') ? $count($pdo, 'SELECT COUNT(*) FROM finance_payments WHERE business_id = ?', [$businessId]) : 0,
    'journals' => platform_table_exists($pdo, 'finance_journals') ? $count($pdo, 'SELECT COUNT(*) FROM finance_journals WHERE business_id = ?', [$businessId]) : 0,
    'tokens' => $count($pdo, 'SELECT COUNT(*) FROM platform_api_tokens WHERE business_id = ?', [$businessId]),
    'files' => $count($pdo, 'SELECT COUNT(*) FROM platform_attachments WHERE business_id = ?', [$businessId]),
];

$alerts = platform_alerts($pdo, $businessId, $businessType);
$alertTotal = count($alerts['out']) + count($alerts['low']) + count($alerts['overdue']) + $alerts['pending_po'];

$features = [
    ['PDF invoice', 'Ready', 'Product', 'pdf.php'],
    ['CSV export', 'Ready', 'All', 'export.php'],
    ['CSV import', 'Ready', 'All', 'import.php'],
    ['JSON API', $counts['tokens'] > 0 ? $counts['tokens'] . ' token(s)' : 'No token yet', 'All', 'api.php'],
    ['Notifications', $alertTotal . ' alert(s)', 'All', 'notifications.php'],
    ['Attachments', $counts['files'] . ' file(s)', 'Product', 'attachments.php'],
    ['Migrations', $pending === 0 ? 'Up to date' : $pending . ' pending', 'All', 'migrations.php'],
    ['Documentation', 'In app', 'All', 'docs.php'],
];

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-violet">

<?php platform_nav('overview'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Platform</h1>
        <p class="page-subtitle">System status, data counts and the tools that run the workspace</p>
    </div>
    <div class="btn-row">
        <a href="notifications.php" class="btn btn-secondary"><?php echo $alertTotal; ?> Alert(s)</a>
        <a href="docs.php" class="btn btn-primary">Documentation</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Schema Version</div>
            <div class="stat-value">v<?php echo count($status); ?><?php echo $pending > 0 ? ' (' . $pending . ' pending)' : ''; ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
        </div>
    </div>
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Workspace</div>
            <div class="stat-value" style="font-size:1.05rem;"><?php echo $businessType === 'product' ? 'Product' : 'Service'; ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">PHP Version</div>
            <div class="stat-value" style="font-size:1.05rem;"><?php echo PHP_VERSION; ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Open Alerts</div>
            <div class="stat-value"><?php echo number_format($alertTotal); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        </div>
    </div>
</div>

<div class="doc-layout">
    <div class="card" style="padding:0;">
        <div class="card-toolbar">
            <h3 class="card-heading">Platform Features</h3>
            <span class="badge badge-info"><?php echo count($features); ?> areas</span>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Feature</th>
                        <th>State</th>
                        <th>Workspace</th>
                        <th style="text-align:right;">Open</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($features as $feature): ?>
                        <tr>
                            <td><strong><?php echo sanitize($feature[0]); ?></strong></td>
                            <td><?php echo sanitize($feature[1]); ?></td>
                            <td><?php echo sanitize($feature[2]); ?></td>
                            <td style="text-align:right;"><a href="<?php echo $feature[3]; ?>" class="btn btn-secondary btn-sm">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="doc-side">
        <div class="card">
            <h3 class="card-heading">Business Data</h3>
            <div class="sum-list">
                <?php foreach ($counts as $label => $value): ?>
                    <div class="sum-row"><span><?php echo ucfirst($label); ?></span><span><?php echo number_format($value); ?></span></div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card">
            <h3 class="card-heading">Quick Links</h3>
            <div class="sum-list">
                <div class="sum-row"><span>Sales invoices</span><a href="../product/sales.php">Open</a></div>
                <div class="sum-row"><span>Purchase orders</span><a href="../product/purchases.php">Open</a></div>
                <div class="sum-row"><span>Stock</span><a href="../product/inventory.php">Open</a></div>
                <div class="sum-row"><span>Accounting</span><a href="../finance/dashboard.php">Open</a></div>
            </div>
        </div>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
