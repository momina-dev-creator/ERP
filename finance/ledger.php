<?php
/**
 * Dizoora ERP - General Ledger
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$settings = finance_settings($pdo, $businessId);

$accounts = finance_accounts($pdo, $businessId);
$accountId = (int)($_GET['account_id'] ?? 0);
if ($accountId <= 0 && !empty($accounts)) {
    $accountId = (int)$accounts[0]['id'];
}

$account = null;
foreach ($accounts as $candidate) {
    if ((int)$candidate['id'] === $accountId) {
        $account = $candidate;
        break;
    }
}

[$from, $to] = finance_period();

$lines = [];
$opening = 0.0;
$closing = 0.0;

if ($account) {
    $opening = finance_account_balance($pdo, $businessId, $accountId, date('Y-m-d', strtotime($from . ' -1 day')));
    $stmt = $pdo->prepare("SELECT j.id, j.entry_no, j.entry_date, j.memo, j.source,
            l.description, l.debit, l.credit
        FROM finance_journal_lines l
        JOIN finance_journals j ON j.id = l.journal_id
        WHERE j.business_id = ? AND l.account_id = ? AND j.entry_date BETWEEN ? AND ?
        ORDER BY j.entry_date ASC, j.id ASC, l.id ASC");
    $stmt->execute([$businessId, $accountId, $from, $to]);
    $lines = $stmt->fetchAll();
}

$debitTotal = 0.0;
$creditTotal = 0.0;
foreach ($lines as $line) {
    $debitTotal += (float)$line['debit'];
    $creditTotal += (float)$line['credit'];
}

$sourceLabel = [
    'manual' => 'Manual',
    'sale' => 'Sale',
    'purchase' => 'Purchase',
    'expense' => 'Expense',
    'service_order' => 'Service',
    'payment' => 'Payment',
    'credit_note' => 'Credit note',
    'depreciation' => 'Depreciation',
    'stock_adjustment' => 'Stock adjustment',
    'sales_return' => 'Sales return',
    'purchase_return' => 'Purchase return',
];

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('ledger'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">General Ledger</h1>
        <p class="page-subtitle">All movements of one account, with an opening and running balance</p>
    </div>
    <div>
        <a href="trial_balance.php" class="btn btn-secondary">Trial Balance</a>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="card-toolbar">
        <form action="ledger.php" method="GET" class="fin-filter">
            <div class="form-group">
                <label class="form-label">Account</label>
                <select name="account_id" class="form-control" onchange="this.form.submit()">
                    <?php foreach ($accounts as $option): ?>
                        <option value="<?php echo (int)$option['id']; ?>" <?php echo ((int)$option['id'] === $accountId) ? 'selected' : ''; ?>>
                            <?php echo sanitize($option['code'] . ' - ' . $option['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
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
        <?php if ($account): ?>
            <span class="badge badge-secondary"><?php echo sanitize($account['type']); ?></span>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Entry #</th>
                    <th>Description</th>
                    <th>Source</th>
                    <th class="fin-num">Debit</th>
                    <th class="fin-num">Credit</th>
                    <th class="fin-num">Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$account): ?>
                    <tr><td colspan="7" class="fin-empty">Choose an account to see its ledger.</td></tr>
                <?php else: ?>
                    <tr class="fin-subtotal-row">
                        <td colspan="4">Opening balance at <?php echo date('M d, Y', strtotime($from)); ?></td>
                        <td colspan="2"></td>
                        <td class="fin-num"><?php echo formatCurrency($opening); ?></td>
                    </tr>

                    <?php if (empty($lines)): ?>
                        <tr><td colspan="7" class="fin-empty">No movement in this period.</td></tr>
                    <?php else: ?>
                        <?php
                        $running = $opening;
                        $isDebitNormal = in_array($account['type'], ['Asset', 'Expense'], true);
                        foreach ($lines as $line):
                            $running += $isDebitNormal
                                ? ((float)$line['debit'] - (float)$line['credit'])
                                : ((float)$line['credit'] - (float)$line['debit']);
                        ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($line['entry_date'])); ?></td>
                                <td><code><?php echo sanitize($line['entry_no']); ?></code></td>
                                <td><?php echo sanitize($line['description'] ?: ($line['memo'] ?? '—')); ?></td>
                                <td><span class="badge badge-secondary"><?php echo sanitize($sourceLabel[$line['source']] ?? $line['source']); ?></span></td>
                                <td class="fin-num"><?php echo (float)$line['debit'] > 0 ? formatCurrency($line['debit']) : '—'; ?></td>
                                <td class="fin-num"><?php echo (float)$line['credit'] > 0 ? formatCurrency($line['credit']) : '—'; ?></td>
                                <td class="fin-num <?php echo $running < 0 ? 'fin-neg' : ''; ?>"><?php echo formatCurrency($running); ?></td>
                            </tr>
                        <?php $closing = $running; endforeach; ?>
                    <?php endif; ?>

                    <tr class="fin-total-row">
                        <td colspan="4">Closing balance at <?php echo date('M d, Y', strtotime($to)); ?></td>
                        <td class="fin-num"><?php echo formatCurrency($debitTotal); ?></td>
                        <td class="fin-num"><?php echo formatCurrency($creditTotal); ?></td>
                        <td class="fin-num"><?php echo formatCurrency($closing); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="fin-note">
    Balance direction follows the account type: assets and expenses grow with debits, liabilities, equity and income grow with credits.
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
