<?php
/**
 * Dizoora ERP - Balance Sheet
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$settings = finance_settings($pdo, $businessId);
$asOf = finance_as_of();

$sheet = finance_balance_sheet($pdo, $businessId, $asOf);
$difference = $sheet['total_assets'] - ($sheet['total_liabilities'] + $sheet['total_equity']);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('bs'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Balance Sheet</h1>
        <p class="page-subtitle">Assets, liabilities and equity as of <?php echo date('M d, Y', strtotime($asOf)); ?></p>
    </div>
    <div>
        <button type="button" class="btn btn-secondary" onclick="window.print()">Print</button>
    </div>
</div>

<div class="fin-print-head">
    <h1><?php echo sanitize($_SESSION['business_name'] ?? 'Business'); ?></h1>
    <p>Balance Sheet · as of <?php echo date('M d, Y', strtotime($asOf)); ?></p>
</div>

<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Total Assets</div>
            <div class="stat-value"><?php echo formatCurrency($sheet['total_assets']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Total Liabilities</div>
            <div class="stat-value"><?php echo formatCurrency($sheet['total_liabilities']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Total Equity</div>
            <div class="stat-value"><?php echo formatCurrency($sheet['total_equity']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </div>
    </div>
    <div class="stat-card <?php echo abs($difference) < 0.005 ? 'c-teal' : 'c-rose'; ?>">
        <div>
            <div class="stat-title">Books Status</div>
            <div class="stat-value <?php echo abs($difference) < 0.005 ? 'is-pos' : 'is-neg'; ?>">
                <?php echo abs($difference) < 0.005 ? 'Balanced' : 'Gap ' . formatCurrency(abs($difference)); ?>
            </div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0; margin-bottom: 10px;">
    <div class="card-toolbar no-print">
        <form action="balance_sheet.php" method="GET" class="fin-filter">
            <div class="form-group">
                <label class="form-label">As of</label>
                <input type="date" name="as_of" class="form-control" value="<?php echo $asOf; ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Apply</button>
        </form>
        <span class="badge badge-secondary">All time</span>
    </div>
</div>

<div class="fin-grid-2">

    <div class="card" style="padding: 0;">
        <div class="card-toolbar"><h3 class="card-heading">Assets</h3></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr><th>Account</th><th class="fin-num">Amount</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($sheet['assets'])): ?>
                        <tr><td colspan="2" class="fin-empty">No asset balances yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sheet['assets'] as $row): ?>
                            <tr>
                                <td><code><?php echo sanitize($row['account']['code']); ?></code> <?php echo sanitize($row['account']['name']); ?></td>
                                <td class="fin-num <?php echo $row['amount'] < 0 ? 'fin-neg' : ''; ?>"><?php echo formatCurrency($row['amount']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr class="fin-total-row">
                        <td>Total assets</td>
                        <td class="fin-num"><?php echo formatCurrency($sheet['total_assets']); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="padding: 0;">
        <div class="card-toolbar"><h3 class="card-heading">Liabilities &amp; Equity</h3></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr><th>Account</th><th class="fin-num">Amount</th></tr>
                </thead>
                <tbody>
                    <tr class="fin-section-row"><td colspan="2">Liabilities</td></tr>
                    <?php if (empty($sheet['liabilities'])): ?>
                        <tr><td colspan="2" class="fin-empty">No liabilities recorded.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sheet['liabilities'] as $row): ?>
                            <tr>
                                <td><code><?php echo sanitize($row['account']['code']); ?></code> <?php echo sanitize($row['account']['name']); ?></td>
                                <td class="fin-num"><?php echo formatCurrency($row['amount']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr class="fin-subtotal-row">
                        <td>Total liabilities</td>
                        <td class="fin-num"><?php echo formatCurrency($sheet['total_liabilities']); ?></td>
                    </tr>

                    <tr class="fin-section-row"><td colspan="2">Equity</td></tr>
                    <?php foreach ($sheet['equity'] as $row): ?>
                        <tr>
                            <td><code><?php echo sanitize($row['account']['code']); ?></code> <?php echo sanitize($row['account']['name']); ?></td>
                            <td class="fin-num"><?php echo formatCurrency($row['amount']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td>Current earnings (profit to date)</td>
                        <td class="fin-num <?php echo $sheet['net_profit'] < 0 ? 'fin-neg' : 'fin-pos'; ?>"><?php echo formatCurrency($sheet['net_profit']); ?></td>
                    </tr>
                    <tr class="fin-subtotal-row">
                        <td>Total equity</td>
                        <td class="fin-num"><?php echo formatCurrency($sheet['total_equity']); ?></td>
                    </tr>

                    <tr class="fin-total-row">
                        <td>Liabilities + equity</td>
                        <td class="fin-num"><?php echo formatCurrency($sheet['total_liabilities'] + $sheet['total_equity']); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

</div>

<div class="fin-note">
    Profit to date is added to equity so the sheet stays in balance. Close the year to move it into Retained Earnings with a journal entry.
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
