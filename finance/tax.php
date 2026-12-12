<?php
/**
 * Dizoora ERP - Tax settings and tax summary
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';
$settings = finance_settings($pdo, $businessId);
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security validation failed.');
        header('Location: tax.php');
        exit();
    }

    $label = trim($_POST['tax_label'] ?? 'Sales Tax');
    $rate = (float)($_POST['tax_rate'] ?? 0);
    $number = trim($_POST['tax_number'] ?? '');

    if ($label === '' || $rate < 0 || $rate > 100) {
        setFlash('danger', 'Enter a tax label and a rate between 0 and 100.');
    } else {
        $pdo->prepare("UPDATE finance_settings SET tax_label = ?, tax_rate = ?, tax_number = ? WHERE business_id = ?")
            ->execute([$label, $rate, $number !== '' ? $number : null, $businessId]);
        setFlash('success', 'Tax settings saved. New invoices use ' . number_format($rate, 2) . '%.');
    }

    header('Location: tax.php');
    exit();
}

[$from, $to] = finance_period();

$stmt = $pdo->prepare("SELECT DATE_FORMAT(j.entry_date, '%Y-%m') AS ym,
        COALESCE(SUM(CASE WHEN a.code = '2100' THEN l.credit - l.debit ELSE 0 END), 0) AS output_tax,
        COALESCE(SUM(CASE WHEN a.code = '1200' THEN l.debit - l.credit ELSE 0 END), 0) AS input_tax
    FROM finance_journal_lines l
    JOIN finance_journals j ON j.id = l.journal_id
    JOIN finance_accounts a ON a.id = l.account_id
    WHERE j.business_id = ? AND j.entry_date BETWEEN ? AND ?
    GROUP BY ym
    ORDER BY ym ASC");
$stmt->execute([$businessId, $from, $to]);
$monthly = $stmt->fetchAll();

$outputTax = 0.0;
$inputTax = 0.0;
foreach ($monthly as $month) {
    $outputTax += (float)$month['output_tax'];
    $inputTax += (float)$month['input_tax'];
}
$netTax = $outputTax - $inputTax;

$taxPayable = finance_account_balance($pdo, $businessId, finance_account_id($pdo, $businessId, '2100'), $to);
$taxRecoverable = finance_account_balance($pdo, $businessId, finance_account_id($pdo, $businessId, '1200'), $to);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('tax'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Tax</h1>
        <p class="page-subtitle">Tax rate for new documents, plus output and input tax for the period</p>
    </div>
    <div>
        <button type="button" class="btn btn-secondary" onclick="window.print()">Print</button>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Output Tax (Sales)</div>
            <div class="stat-value"><?php echo formatCurrency($outputTax); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
    <div class="stat-card c-teal">
        <div>
            <div class="stat-title">Input Tax (Purchases)</div>
            <div class="stat-value"><?php echo formatCurrency($inputTax); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
        </div>
    </div>
    <div class="stat-card <?php echo $netTax >= 0 ? 'c-rose' : 'c-emerald'; ?>">
        <div>
            <div class="stat-title"><?php echo $netTax >= 0 ? 'Tax Payable' : 'Tax Refundable'; ?></div>
            <div class="stat-value"><?php echo formatCurrency(abs($netTax)); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        </div>
    </div>
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Tax Balance in Ledger</div>
            <div class="stat-value"><?php echo formatCurrency($taxPayable - $taxRecoverable); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
    </div>
</div>

<div class="fin-grid-2">

    <div class="card">
        <h3 class="section-title">Tax Settings</h3>
        <form action="tax.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

            <div class="form-group">
                <label class="form-label">Tax Name</label>
                <input type="text" name="tax_label" class="form-control" value="<?php echo sanitize($settings['tax_label']); ?>" placeholder="e.g. Sales Tax, VAT, GST" required>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label class="form-label">Rate (%)</label>
                    <input type="number" step="0.001" min="0" max="100" name="tax_rate" class="form-control" value="<?php echo sanitize((string)$settings['tax_rate']); ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Tax Registration No.</label>
                    <input type="text" name="tax_number" class="form-control" value="<?php echo sanitize($settings['tax_number'] ?? ''); ?>" placeholder="Optional">
                </div>
            </div>

            <p class="fin-note">The rate is added on top of the line total of each new sale, purchase and service order. Set it to 0 to stop charging tax.</p>

            <div style="display: flex; justify-content: flex-end;">
                <button type="submit" class="btn btn-primary">Save Settings</button>
            </div>
        </form>
    </div>

    <div class="card" style="padding: 0;">
        <div class="card-toolbar">
            <form action="tax.php" method="GET" class="fin-filter">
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
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Month</th>
                        <th class="fin-num">Output Tax</th>
                        <th class="fin-num">Input Tax</th>
                        <th class="fin-num">Net Tax</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($monthly)): ?>
                        <tr><td colspan="4" class="fin-empty">No tax posted in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($monthly as $month): ?>
                            <?php $net = (float)$month['output_tax'] - (float)$month['input_tax']; ?>
                            <tr>
                                <td><?php echo date('M Y', strtotime($month['ym'] . '-01')); ?></td>
                                <td class="fin-num"><?php echo formatCurrency($month['output_tax']); ?></td>
                                <td class="fin-num"><?php echo formatCurrency($month['input_tax']); ?></td>
                                <td class="fin-num <?php echo $net < 0 ? 'fin-pos' : ''; ?>"><?php echo formatCurrency($net); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="fin-total-row">
                            <td>Total</td>
                            <td class="fin-num"><?php echo formatCurrency($outputTax); ?></td>
                            <td class="fin-num"><?php echo formatCurrency($inputTax); ?></td>
                            <td class="fin-num"><?php echo formatCurrency($netTax); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<div class="fin-note">
    The tax return figures come from the ledger accounts Tax Payable (2100) and Tax Recoverable (1200).
    Service billing records output tax on client invoices.
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
