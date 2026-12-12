<?php
/**
 * Dizoora ERP - Accounts Receivable Ageing
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';
$settings = finance_settings($pdo, $businessId);

$aging = finance_aging($pdo, $businessId, $businessType, 'receivable');
$totals = $aging['totals'];
$overdue = $totals['b30'] + $totals['b60'] + $totals['b90'];
$totalDue = (float)($totals['total'] ?? 0.0);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('receivables'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Receivables</h1>
        <p class="page-subtitle">Money customers still owe you, grouped by age</p>
    </div>
    <div>
        <a href="payments.php" class="btn btn-primary">Receive Payment</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Total Outstanding</div>
            <div class="stat-value"><?php echo formatCurrency($totalDue); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Current (0–30 days)</div>
            <div class="stat-value"><?php echo formatCurrency($totals['current']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Overdue</div>
            <div class="stat-value"><?php echo formatCurrency($overdue); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
    </div>
    <div class="stat-card c-rose">
        <div>
            <div class="stat-title">90+ Days</div>
            <div class="stat-value"><?php echo formatCurrency($totals['b90']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="card-toolbar">
        <h3 class="card-heading">Open Balances by Customer</h3>
        <span class="badge badge-info"><?php echo $businessType === 'service' ? 'Unpaid invoices' : 'Invoices less receipts and credit notes'; ?></span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th class="fin-num">0–30</th>
                    <th class="fin-num">31–60</th>
                    <th class="fin-num">61–90</th>
                    <th class="fin-num">90+</th>
                    <th class="fin-num">Total Due</th>
                    <th style="text-align: right;">Statement</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($aging['rows'])): ?>
                    <tr><td colspan="7" class="fin-empty">No open customer balances. Every invoice is settled.</td></tr>
                <?php else: ?>
                    <?php foreach ($aging['rows'] as $row): ?>
                        <tr>
                            <td><strong><?php echo sanitize($row['name']); ?></strong></td>
                            <td class="fin-num"><?php echo $row['current'] > 0 ? formatCurrency($row['current']) : '—'; ?></td>
                            <td class="fin-num"><?php echo $row['b30'] > 0 ? formatCurrency($row['b30']) : '—'; ?></td>
                            <td class="fin-num"><?php echo $row['b60'] > 0 ? formatCurrency($row['b60']) : '—'; ?></td>
                            <td class="fin-num <?php echo $row['b90'] > 0 ? 'fin-neg' : ''; ?>"><?php echo $row['b90'] > 0 ? formatCurrency($row['b90']) : '—'; ?></td>
                            <td class="fin-num"><strong><?php echo formatCurrency($row['total']); ?></strong></td>
                            <td style="text-align: right;">
                                <a class="btn btn-secondary btn-sm" href="statement.php?customer_id=<?php echo (int)$row['party_id']; ?>">View</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="fin-total-row">
                        <td>Total</td>
                        <td class="fin-num"><?php echo formatCurrency($totals['current']); ?></td>
                        <td class="fin-num"><?php echo formatCurrency($totals['b30']); ?></td>
                        <td class="fin-num"><?php echo formatCurrency($totals['b60']); ?></td>
                        <td class="fin-num"><?php echo formatCurrency($totals['b90']); ?></td>
                        <td class="fin-num"><?php echo formatCurrency($totalDue); ?></td>
                        <td></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="fin-note">
    Customer receipts are applied to the oldest open invoice first. Open a statement to send a full account history to the customer.
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
