<?php
/**
 * Dizoora ERP - Profit & Loss Statement
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$settings = finance_settings($pdo, $businessId);

[$from, $to] = finance_period();
$report = finance_pl_summary($pdo, $businessId, $from, $to);
$margin = $report['total_income'] > 0 ? ($report['net'] / $report['total_income']) * 100 : 0.0;

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('pl'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Profit &amp; Loss</h1>
        <p class="page-subtitle">Income and expenses from <?php echo date('M d, Y', strtotime($from)); ?> to <?php echo date('M d, Y', strtotime($to)); ?></p>
    </div>
    <div>
        <button type="button" class="btn btn-secondary" onclick="window.print()">Print</button>
    </div>
</div>

<div class="fin-print-head">
    <h1><?php echo sanitize($_SESSION['business_name'] ?? 'Business'); ?></h1>
    <p>Profit &amp; Loss · <?php echo date('M d, Y', strtotime($from)); ?> to <?php echo date('M d, Y', strtotime($to)); ?></p>
</div>

<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Revenue</div>
            <div class="stat-value"><?php echo formatCurrency($report['total_income']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Total Expenses</div>
            <div class="stat-value"><?php echo formatCurrency($report['total_expense']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
    <div class="stat-card <?php echo $report['net'] >= 0 ? 'c-emerald' : 'c-rose'; ?>">
        <div>
            <div class="stat-title">Net Profit</div>
            <div class="stat-value <?php echo $report['net'] >= 0 ? 'is-pos' : 'is-neg'; ?>"><?php echo formatCurrency($report['net']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Net Margin</div>
            <div class="stat-value <?php echo $margin >= 0 ? 'is-pos' : 'is-neg'; ?>"><?php echo number_format($margin, 1); ?>%</div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="card-toolbar no-print">
        <form action="profit_loss.php" method="GET" class="fin-filter">
            <div class="form-group">
                <label class="form-label">From</label>
                <input type="date" name="from" class="form-control" value="<?php echo $from; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">To</label>
                <input type="date" name="to" class="form-control" value="<?php echo $to; ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Apply</button>
        </form>
        <span class="badge badge-info">Tax excluded</span>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Account</th>
                    <th class="fin-num">Amount</th>
                    <th class="fin-num">% of revenue</th>
                </tr>
            </thead>
            <tbody>
                <tr class="fin-section-row"><td colspan="3">Income</td></tr>
                <?php foreach ($report['income'] as $row): ?>
                    <tr>
                        <td><code><?php echo sanitize($row['account']['code']); ?></code> <?php echo sanitize($row['account']['name']); ?></td>
                        <td class="fin-num"><?php echo formatCurrency($row['amount']); ?></td>
                        <td class="fin-num fin-muted"><?php echo $report['total_income'] > 0 ? number_format(($row['amount'] / $report['total_income']) * 100, 1) : '0.0'; ?>%</td>
                    </tr>
                <?php endforeach; ?>
                <tr class="fin-subtotal-row">
                    <td>Total income</td>
                    <td class="fin-num"><?php echo formatCurrency($report['total_income']); ?></td>
                    <td class="fin-num">100.0%</td>
                </tr>

                <tr class="fin-section-row"><td colspan="3">Expenses</td></tr>
                <?php foreach ($report['expenses'] as $row): ?>
                    <tr>
                        <td><code><?php echo sanitize($row['account']['code']); ?></code> <?php echo sanitize($row['account']['name']); ?></td>
                        <td class="fin-num"><?php echo formatCurrency($row['amount']); ?></td>
                        <td class="fin-num fin-muted"><?php echo $report['total_income'] > 0 ? number_format(($row['amount'] / $report['total_income']) * 100, 1) : '0.0'; ?>%</td>
                    </tr>
                <?php endforeach; ?>
                <tr class="fin-subtotal-row">
                    <td>Total expenses</td>
                    <td class="fin-num"><?php echo formatCurrency($report['total_expense']); ?></td>
                    <td class="fin-num fin-muted"><?php echo $report['total_income'] > 0 ? number_format(($report['total_expense'] / $report['total_income']) * 100, 1) : '0.0'; ?>%</td>
                </tr>

                <tr class="fin-total-row">
                    <td>Net profit</td>
                    <td class="fin-num <?php echo $report['net'] < 0 ? 'fin-neg' : 'fin-pos'; ?>"><?php echo formatCurrency($report['net']); ?></td>
                    <td class="fin-num <?php echo $report['net'] < 0 ? 'fin-neg' : 'fin-pos'; ?>"><?php echo number_format($margin, 1); ?>%</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<div class="fin-note">
    Only posted journal entries are counted. If old documents are missing here, run the import on the finance overview page.
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
