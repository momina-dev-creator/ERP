<?php
/**
 * Dizoora ERP - Monthly budgets
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$settings = finance_settings($pdo, $businessId);
$csrfToken = generateCSRFToken();

$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$from = $month . '-01';
$to = date('Y-m-t', strtotime($from));

$accounts = finance_accounts($pdo, $businessId, true);
$budgetAccounts = array_values(array_filter($accounts, static function ($account) {
    return in_array($account['type'], ['Income', 'Expense'], true);
}));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security validation failed.');
        header('Location: budgets.php?month=' . urlencode($month));
        exit();
    }

    $period = $_POST['period'] ?? $month;
    if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
        $period = $month;
    }
    $amounts = $_POST['amounts'] ?? [];
    $allowed = array_map('intval', array_column($budgetAccounts, 'id'));

    $saved = 0;
    $upsert = $pdo->prepare("INSERT INTO finance_budgets (business_id, account_id, period, amount)
        VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE amount = VALUES(amount)");
    foreach ($amounts as $accountId => $amount) {
        $accountId = (int)$accountId;
        if (!in_array($accountId, $allowed, true)) {
            continue;
        }
        $upsert->execute([$businessId, $accountId, $period, round((float)$amount, 2)]);
        $saved++;
    }

    setFlash('success', 'Budgets saved for ' . date('F Y', strtotime($period . '-01')) . ' (' . $saved . ' accounts).');
    header('Location: budgets.php?month=' . urlencode($period));
    exit();
}

$stmt = $pdo->prepare("SELECT account_id, amount FROM finance_budgets WHERE business_id = ? AND period = ?");
$stmt->execute([$businessId, $month]);
$budgetMap = array_map('floatval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));

$movements = finance_movements($pdo, $businessId, $from, $to);
$rows = [];
$totalBudget = 0.0;
$totalActual = 0.0;

foreach ($budgetAccounts as $account) {
    $actual = finance_signed($movements[(int)$account['id']] ?? ['debit' => 0, 'credit' => 0], $account['type']);
    $budget = $budgetMap[(int)$account['id']] ?? 0.0;
    $totalBudget += $budget;
    $totalActual += $actual;
    if ($budget == 0 && abs($actual) < 0.005) {
        continue;
    }
    $rows[] = ['account' => $account, 'budget' => $budget, 'actual' => $actual, 'variance' => $actual - $budget];
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('budgets'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Budgets</h1>
        <p class="page-subtitle">Plan income and expenses per month, then compare with the ledger</p>
    </div>
    <div>
        <form action="budgets.php" method="GET" class="fin-filter">
            <div class="form-group">
                <input type="month" name="month" class="form-control" value="<?php echo $month; ?>" onchange="this.form.submit()">
            </div>
        </form>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Planned (Income + Expense)</div>
            <div class="stat-value"><?php echo formatCurrency($totalBudget); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        </div>
    </div>
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Actual</div>
            <div class="stat-value"><?php echo formatCurrency($totalActual); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
        </div>
    </div>
    <div class="stat-card <?php echo ($totalActual - $totalBudget) >= 0 ? 'c-emerald' : 'c-rose'; ?>">
        <div>
            <div class="stat-title">Variance</div>
            <div class="stat-value"><?php echo formatCurrency($totalActual - $totalBudget); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
        </div>
    </div>
</div>

<form action="budgets.php" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
    <input type="hidden" name="period" value="<?php echo $month; ?>">

    <div class="card" style="padding: 0;">
        <div class="card-toolbar">
            <h3 class="card-heading"><?php echo date('F Y', strtotime($from)); ?></h3>
            <button type="submit" class="btn btn-primary btn-sm">Save Budgets</button>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Account</th>
                        <th>Type</th>
                        <th class="fin-num">Budget</th>
                        <th class="fin-num">Actual</th>
                        <th class="fin-num">Variance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($budgetAccounts)): ?>
                        <tr><td colspan="5" class="fin-empty">Add income and expense accounts first.</td></tr>
                    <?php else: ?>
                        <?php foreach ($budgetAccounts as $account): ?>
                            <?php
                            $budget = $budgetMap[(int)$account['id']] ?? 0.0;
                            $actual = finance_signed($movements[(int)$account['id']] ?? ['debit' => 0, 'credit' => 0], $account['type']);
                            $variance = $actual - $budget;
                            ?>
                            <tr>
                                <td><code><?php echo sanitize($account['code']); ?></code> <?php echo sanitize($account['name']); ?></td>
                                <td><span class="badge <?php echo $account['type'] === 'Income' ? 'badge-success' : 'badge-danger'; ?>"><?php echo sanitize($account['type']); ?></span></td>
                                <td class="fin-num">
                                    <input type="number" step="0.01" min="0" name="amounts[<?php echo (int)$account['id']; ?>]"
                                        class="form-control fin-num" style="max-width: 150px; margin-left: auto;"
                                        value="<?php echo number_format($budget, 2, '.', ''); ?>">
                                </td>
                                <td class="fin-num"><?php echo formatCurrency($actual); ?></td>
                                <td class="fin-num <?php echo $variance < 0 ? 'fin-neg' : 'fin-pos'; ?>"><?php echo formatCurrency($variance); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</form>

<div class="fin-note">
    Variance is actual minus budget. For income a positive variance is good; for an expense a negative variance is good.
    Values are saved per account and month.
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
