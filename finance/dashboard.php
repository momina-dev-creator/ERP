<?php
/**
 * Dizoora ERP - Finance Overview
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';
$settings = finance_settings($pdo, $businessId);
$csrfToken = generateCSRFToken();
$userId = (int)($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'backfill') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security validation failed.');
        header('Location: dashboard.php');
        exit();
    }

    try {
        $pdo->beginTransaction();
        $posted = finance_backfill($pdo, $businessId, $businessType, $userId);
        $pdo->commit();
        setFlash('success', $posted > 0
            ? $posted . ' document(s) posted to the ledger.'
            : 'Every document is already in the ledger.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }

    header('Location: dashboard.php');
    exit();
}

$cashBalance = finance_account_balance($pdo, $businessId, finance_account_id($pdo, $businessId, '1000'));
$taxPayable = finance_account_balance($pdo, $businessId, finance_account_id($pdo, $businessId, '2100'))
    - finance_account_balance($pdo, $businessId, finance_account_id($pdo, $businessId, '1200'));

$receivableAging = finance_aging($pdo, $businessId, $businessType, 'receivable');
$receivables = $receivableAging['totals']['total'];
$payables = 0.0;
if ($businessType === 'product') {
    $payableAging = finance_aging($pdo, $businessId, $businessType, 'payable');
    $payables = $payableAging['totals']['total'];
}

$monthStart = date('Y-m-01');
$monthEnd = date('Y-m-t');
$thisMonth = finance_pl_summary($pdo, $businessId, $monthStart, $monthEnd);
$yearToDate = finance_pl_summary($pdo, $businessId, date('Y-01-01'), date('Y-m-d'));

// Documents created before accounting was switched on.
$unposted = 0;
if ($businessType === 'product') {
    $pendingQueries = [
        ["SELECT COUNT(*) FROM sales s WHERE s.business_id = ? AND s.voided_at IS NULL AND NOT EXISTS
            (SELECT 1 FROM finance_journals j WHERE j.business_id = s.business_id AND j.source = 'sale' AND j.source_id = s.id)", 'sale'],
        ["SELECT COUNT(*) FROM purchases p WHERE p.business_id = ? AND p.status = 'Received' AND p.voided_at IS NULL AND NOT EXISTS
            (SELECT 1 FROM finance_journals j WHERE j.business_id = p.business_id AND j.source = 'purchase' AND j.source_id = p.id)", 'purchase'],
        ["SELECT COUNT(*) FROM expenses e WHERE e.business_id = ? AND NOT EXISTS
            (SELECT 1 FROM finance_journals j WHERE j.business_id = e.business_id AND j.source = 'expense' AND j.source_id = e.id)", 'expense'],
    ];
} else {
    $pendingQueries = [
        ["SELECT COUNT(*) FROM service_orders s WHERE (s.business_id = ? OR s.business_id IS NULL) AND NOT EXISTS
            (SELECT 1 FROM finance_journals j WHERE j.business_id = ? AND j.source = 'service_order' AND j.source_id = s.id)", 'service_order'],
        ["SELECT COUNT(*) FROM expenses e WHERE (e.business_id = ? OR e.business_id IS NULL) AND NOT EXISTS
            (SELECT 1 FROM finance_journals j WHERE j.business_id = ? AND j.source = 'expense' AND j.source_id = e.id)", 'expense'],
    ];
}
foreach ($pendingQueries as $pending) {
    $stmt = $pdo->prepare($pending[0]);
    $stmt->execute($businessType === 'product' ? [$businessId] : [$businessId, $businessId]);
    $unposted += (int)$stmt->fetchColumn();
}

// Six month income / expense trend from the ledger.
$labels = [];
$keys = [];
for ($i = 5; $i >= 0; $i--) {
    $stamp = strtotime(date('Y-m-01') . " -$i month");
    $keys[] = date('Y-m', $stamp);
    $labels[] = date('M', $stamp);
}

$stmt = $pdo->prepare("SELECT DATE_FORMAT(j.entry_date, '%Y-%m') AS ym,
        COALESCE(SUM(CASE WHEN a.type = 'Income' THEN l.credit - l.debit ELSE 0 END), 0) AS income,
        COALESCE(SUM(CASE WHEN a.type = 'Expense' THEN l.debit - l.credit ELSE 0 END), 0) AS expense
    FROM finance_journal_lines l
    JOIN finance_journals j ON j.id = l.journal_id
    JOIN finance_accounts a ON a.id = l.account_id
    WHERE j.business_id = ? AND j.entry_date >= ?
    GROUP BY ym");
$stmt->execute([$businessId, $keys[0] . '-01']);
$trendMap = [];
foreach ($stmt->fetchAll() as $row) {
    $trendMap[$row['ym']] = $row;
}

$trendIncome = [];
$trendExpense = [];
foreach ($keys as $key) {
    $trendIncome[] = (float)($trendMap[$key]['income'] ?? 0);
    $trendExpense[] = (float)($trendMap[$key]['expense'] ?? 0);
}

$stmt = $pdo->prepare("SELECT j.*, (SELECT COALESCE(SUM(l.debit), 0) FROM finance_journal_lines l WHERE l.journal_id = j.id) AS total
    FROM finance_journals j WHERE j.business_id = ? ORDER BY j.entry_date DESC, j.id DESC LIMIT 8");
$stmt->execute([$businessId]);
$recentJournals = $stmt->fetchAll();

$sourceLabel = [
    'manual' => 'Manual',
    'sale' => 'Sale',
    'purchase' => 'Purchase',
    'expense' => 'Expense',
    'service_order' => 'Service',
    'payment' => 'Payment',
    'credit_note' => 'Credit note',
    'depreciation' => 'Depreciation',
    'fixed_asset' => 'Fixed asset',
    'stock_adjustment' => 'Stock adjustment',
    'sales_return' => 'Sales return',
    'purchase_return' => 'Purchase return',
];

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav(); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Finance Overview</h1>
        <p class="page-subtitle">Cash, receivables, payables and profit for <?php echo sanitize($_SESSION['business_name'] ?? 'your business'); ?></p>
    </div>
    <div class="qa-bar">
        <?php if ($unposted > 0): ?>
            <form action="dashboard.php" method="POST" class="fin-inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="backfill">
                <button type="submit" class="btn btn-secondary btn-sm">Import <?php echo $unposted; ?> existing document(s)</button>
            </form>
        <?php endif; ?>
        <a href="journal.php" class="qa-chip">Manual Journal</a>
        <a href="payments.php" class="qa-chip">Record Payment</a>
        <a href="profit_loss.php" class="btn btn-primary btn-sm">Profit &amp; Loss</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Cash &amp; Bank</div>
            <div class="stat-value <?php echo $cashBalance < 0 ? 'is-neg' : ''; ?>"><?php echo formatCurrency($cashBalance); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
        </div>
    </div>
    <div class="stat-card c-teal">
        <div>
            <div class="stat-title">Receivables</div>
            <div class="stat-value"><?php echo formatCurrency($receivables); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Payables</div>
            <div class="stat-value"><?php echo formatCurrency($payables); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 18 13.5 8.5 8.5 13.5 1 6"/><polyline points="17 18 23 18 23 12"/></svg>
        </div>
    </div>
    <div class="stat-card <?php echo $thisMonth['net'] >= 0 ? 'c-emerald' : 'c-rose'; ?>">
        <div>
            <div class="stat-title">Profit This Month</div>
            <div class="stat-value <?php echo $thisMonth['net'] >= 0 ? 'is-pos' : 'is-neg'; ?>"><?php echo formatCurrency($thisMonth['net']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Tax Due</div>
            <div class="stat-value"><?php echo formatCurrency($taxPayable); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
    </div>
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Income Year to Date</div>
            <div class="stat-value"><?php echo formatCurrency($yearToDate['total_income']); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
</div>

<div class="grid-2col">

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Income vs Expenses · last 6 months</h3>
            <div class="chart-legend">
                <span><i style="--dot: var(--c-cyan)"></i>Income</span>
                <span><i style="--dot: var(--c-rose)"></i>Expenses</span>
            </div>
        </div>
        <div class="chart-container">
            <canvas id="financeTrendChart"></canvas>
        </div>
    </div>

    <div class="card" style="padding: 0;">
        <div class="card-toolbar">
            <h3 class="card-heading">Recent Ledger Entries</h3>
            <a href="journal.php" class="card-link">Open journal &rarr;</a>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Entry</th>
                        <th>Date</th>
                        <th>Memo</th>
                        <th>Source</th>
                        <th class="fin-num">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentJournals)): ?>
                        <tr><td colspan="5" class="fin-empty">No entries yet. Post a sale, an expense or import existing documents.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentJournals as $journal): ?>
                            <tr>
                                <td><a href="journal.php?view=<?php echo (int)$journal['id']; ?>"><code><?php echo sanitize($journal['entry_no']); ?></code></a></td>
                                <td><?php echo date('M d', strtotime($journal['entry_date'])); ?></td>
                                <td><?php echo sanitize($journal['memo'] ?? '—'); ?></td>
                                <td><span class="badge badge-secondary"><?php echo sanitize($sourceLabel[$journal['source']] ?? $journal['source']); ?></span></td>
                                <td class="fin-num"><?php echo formatCurrency($journal['total']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<div class="fin-note">
    Every sale, purchase, expense, receipt and credit note posts automatically. Use the import button once to add documents that were created before accounting was enabled.
</div>

</div><!-- /.dash -->

<script>
document.addEventListener('DOMContentLoaded', function () {
    const layout = getComputedStyle(document.querySelector('.app-layout'));
    const cyan = layout.getPropertyValue('--c-cyan').trim() || '#0EA5E9';

    DizooraCharts.drawLineChart('financeTrendChart',
        <?php echo json_encode($labels, $jsonFlags); ?>,
        <?php echo json_encode($trendIncome); ?>,
        <?php echo json_encode($trendExpense); ?>,
        { name: 'Income', name2: 'Expenses', color: cyan, color2: '#F43F5E' }
    );
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
