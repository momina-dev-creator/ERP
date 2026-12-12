<?php
/**
 * Dizoora ERP - Bank & Cash Reconciliation
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$settings = finance_settings($pdo, $businessId);
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security validation failed.');
        header('Location: bank.php');
        exit();
    }

    if (($_POST['action'] ?? '') === 'toggle_clear') {
        $lineId = (int)($_POST['line_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT l.id, l.is_cleared
            FROM finance_journal_lines l
            JOIN finance_journals j ON j.id = l.journal_id
            JOIN finance_accounts a ON a.id = l.account_id
            WHERE l.id = ? AND j.business_id = ? AND a.subtype = 'cash'");
        $stmt->execute([$lineId, $businessId]);
        $line = $stmt->fetch();

        if ($line) {
            $newState = $line['is_cleared'] ? 0 : 1;
            $pdo->prepare("UPDATE finance_journal_lines SET is_cleared = ?, cleared_at = ? WHERE id = ?")
                ->execute([$newState, $newState ? date('Y-m-d H:i:s') : null, $lineId]);
            setFlash('success', $newState ? 'Line marked as cleared.' : 'Cleared mark removed.');
        } else {
            setFlash('danger', 'That cash line was not found.');
        }
    }

    header('Location: bank.php?from=' . urlencode($_POST['from'] ?? '') . '&to=' . urlencode($_POST['to'] ?? ''));
    exit();
}

$cashAccounts = [];
foreach (finance_accounts($pdo, $businessId) as $account) {
    if ($account['subtype'] === 'cash') {
        $cashAccounts[] = $account;
    }
}
$cashIds = array_map('intval', array_column($cashAccounts, 'id'));

[$from, $to] = finance_period();

$lines = [];
$opening = 0.0;
$cleared = 0.0;
$uncleared = 0.0;

if (!empty($cashIds)) {
    $in = implode(',', array_fill(0, count($cashIds), '?'));
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(l.debit - l.credit), 0)
        FROM finance_journal_lines l
        JOIN finance_journals j ON j.id = l.journal_id
        WHERE j.business_id = ? AND j.entry_date < ? AND l.account_id IN ($in)");
    $stmt->execute(array_merge([$businessId, $from], $cashIds));
    $opening = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT l.id, l.description, l.debit, l.credit, l.is_cleared,
            j.entry_no, j.entry_date, j.memo, a.code, a.name AS account_name
        FROM finance_journal_lines l
        JOIN finance_journals j ON j.id = l.journal_id
        JOIN finance_accounts a ON a.id = l.account_id
        WHERE j.business_id = ? AND j.entry_date BETWEEN ? AND ? AND l.account_id IN ($in)
        ORDER BY j.entry_date ASC, j.id ASC, l.id ASC");
    $stmt->execute(array_merge([$businessId, $from, $to], $cashIds));
    $lines = $stmt->fetchAll();

    foreach ($lines as $line) {
        $movement = (float)$line['debit'] - (float)$line['credit'];
        if ($line['is_cleared']) {
            $cleared += $movement;
        } else {
            $uncleared += $movement;
        }
    }
}

$statementBalance = $opening + $cleared + $uncleared;
$clearedBalance = $opening + $cleared;

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('bank'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Bank &amp; Cash</h1>
        <p class="page-subtitle">Match each cash and bank movement to your real statement</p>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Statement Balance</div>
            <div class="stat-value"><?php echo formatCurrency($statementBalance); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Cleared Balance</div>
            <div class="stat-value"><?php echo formatCurrency($clearedBalance); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Uncleared Movement</div>
            <div class="stat-value"><?php echo formatCurrency($uncleared); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="card-toolbar">
        <form action="bank.php" method="GET" class="fin-filter">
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
        <span class="badge badge-info">Opening <?php echo formatCurrency($opening); ?></span>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Entry #</th>
                    <th>Description</th>
                    <th>Account</th>
                    <th class="fin-num">Money In</th>
                    <th class="fin-num">Money Out</th>
                    <th>Status</th>
                    <th style="text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($lines)): ?>
                    <tr><td colspan="8" class="fin-empty">No cash or bank movement in this period.</td></tr>
                <?php else: ?>
                    <?php foreach ($lines as $line): ?>
                        <tr>
                            <td><?php echo date('M d, Y', strtotime($line['entry_date'])); ?></td>
                            <td><code><?php echo sanitize($line['entry_no']); ?></code></td>
                            <td><?php echo sanitize($line['description'] ?: ($line['memo'] ?? '—')); ?></td>
                            <td><?php echo sanitize($line['account_name']); ?></td>
                            <td class="fin-num fin-pos"><?php echo (float)$line['debit'] > 0 ? formatCurrency($line['debit']) : '—'; ?></td>
                            <td class="fin-num fin-neg"><?php echo (float)$line['credit'] > 0 ? formatCurrency($line['credit']) : '—'; ?></td>
                            <td>
                                <?php if ($line['is_cleared']): ?>
                                    <span class="badge badge-success">Cleared</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Uncleared</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <form action="bank.php" method="POST" class="fin-inline-form">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="toggle_clear">
                                    <input type="hidden" name="line_id" value="<?php echo (int)$line['id']; ?>">
                                    <input type="hidden" name="from" value="<?php echo $from; ?>">
                                    <input type="hidden" name="to" value="<?php echo $to; ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm"><?php echo $line['is_cleared'] ? 'Unclear' : 'Clear'; ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="fin-total-row">
                        <td colspan="4">Closing statement balance</td>
                        <td colspan="2" class="fin-num"><?php echo formatCurrency($statementBalance); ?></td>
                        <td colspan="2"></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="fin-note">
    Tick movements after they appear on your bank statement. The cleared balance is what the bank should show for this period.
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
