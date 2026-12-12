<?php
/**
 * Dizoora ERP - Trial Balance
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$settings = finance_settings($pdo, $businessId);
$asOf = finance_as_of();

$accounts = finance_accounts($pdo, $businessId);
$balances = finance_balances($pdo, $businessId, $asOf);

$rows = [];
$totalDebit = 0.0;
$totalCredit = 0.0;

foreach ($accounts as $account) {
    $balance = $balances[(int)$account['id']] ?? ['debit' => 0, 'credit' => 0];
    $net = (float)$balance['debit'] - (float)$balance['credit'];
    if (abs($net) < 0.005) {
        continue;
    }
    $debit = $net > 0 ? $net : 0.0;
    $credit = $net < 0 ? -$net : 0.0;
    $rows[] = ['account' => $account, 'debit' => $debit, 'credit' => $credit];
    $totalDebit += $debit;
    $totalCredit += $credit;
}

$difference = $totalDebit - $totalCredit;

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('trial'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Trial Balance</h1>
        <p class="page-subtitle">Debit and credit totals of every account as of <?php echo date('M d, Y', strtotime($asOf)); ?></p>
    </div>
    <div>
        <button type="button" class="btn btn-secondary" onclick="window.print()">Print</button>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="card-toolbar">
        <form action="trial_balance.php" method="GET" class="fin-filter">
            <div class="form-group">
                <label class="form-label">As of</label>
                <input type="date" name="as_of" class="form-control" value="<?php echo $asOf; ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Apply</button>
        </form>
        <span class="badge <?php echo abs($difference) < 0.005 ? 'badge-success' : 'badge-danger'; ?>">
            <?php echo abs($difference) < 0.005 ? 'Books balanced' : 'Out of balance'; ?>
        </span>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Account</th>
                    <th>Type</th>
                    <th class="fin-num">Debit</th>
                    <th class="fin-num">Credit</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="5" class="fin-empty">No postings yet. Create a sale, a purchase or a journal entry.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><code><?php echo sanitize($row['account']['code']); ?></code></td>
                            <td><?php echo sanitize($row['account']['name']); ?></td>
                            <td><span class="badge badge-secondary"><?php echo sanitize($row['account']['type']); ?></span></td>
                            <td class="fin-num"><?php echo $row['debit'] > 0 ? formatCurrency($row['debit']) : '—'; ?></td>
                            <td class="fin-num"><?php echo $row['credit'] > 0 ? formatCurrency($row['credit']) : '—'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="fin-total-row">
                        <td colspan="3">Total</td>
                        <td class="fin-num"><?php echo formatCurrency($totalDebit); ?></td>
                        <td class="fin-num"><?php echo formatCurrency($totalCredit); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($rows)): ?>
    <div class="fin-note">
        <?php if (abs($difference) < 0.005): ?>
            Total debits equal total credits. The ledger is consistent.
        <?php else: ?>
            The books are out of balance by <?php echo formatCurrency(abs($difference)); ?>. Check for a journal entry that was edited outside the ledger.
        <?php endif; ?>
    </div>
<?php endif; ?>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
