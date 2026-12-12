<?php
/**
 * Dizoora ERP - Manual Journal Entries
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$settings = finance_settings($pdo, $businessId);
$csrfToken = generateCSRFToken();
$userId = (int)($_SESSION['user_id'] ?? 0);
$accounts = finance_accounts($pdo, $businessId, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security validation failed.');
        header('Location: journal.php');
        exit();
    }

    $date = finance_valid_date($_POST['entry_date'] ?? '');
    $memo = trim($_POST['memo'] ?? '');
    $accountIds = $_POST['account_ids'] ?? [];
    $descriptions = $_POST['line_descriptions'] ?? [];
    $debits = $_POST['debits'] ?? [];
    $credits = $_POST['credits'] ?? [];

    $allowed = array_map('intval', array_column($accounts, 'id'));
    $lines = [];

    foreach ($accountIds as $index => $accountId) {
        $accountId = (int)$accountId;
        $debit = round((float)($debits[$index] ?? 0), 2);
        $credit = round((float)($credits[$index] ?? 0), 2);
        if ($accountId <= 0 || ($debit <= 0 && $credit <= 0)) {
            continue;
        }
        if (!in_array($accountId, $allowed, true)) {
            setFlash('danger', 'One selected account does not belong to this business.');
            header('Location: journal.php');
            exit();
        }
        $lines[] = [
            'account_id' => $accountId,
            'description' => trim((string)($descriptions[$index] ?? '')),
            'debit' => $debit,
            'credit' => $credit,
        ];
    }

    try {
        $pdo->beginTransaction();
        $journalId = finance_post_journal($pdo, $businessId, $date, $memo !== '' ? $memo : 'Manual journal', 'manual', null, $lines, $userId);
        $pdo->commit();
        setFlash('success', 'Journal entry posted: JE-' . str_pad((string)$journalId, 6, '0', STR_PAD_LEFT) . '.');
        header('Location: journal.php?view=' . $journalId);
        exit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }
}

$viewId = (int)($_GET['view'] ?? 0);
$viewEntry = null;
$viewLines = [];
if ($viewId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM finance_journals WHERE id = ? AND business_id = ?");
    $stmt->execute([$viewId, $businessId]);
    $viewEntry = $stmt->fetch();
    if ($viewEntry) {
        $stmt = $pdo->prepare("SELECT l.*, a.code, a.name AS account_name
            FROM finance_journal_lines l JOIN finance_accounts a ON a.id = l.account_id
            WHERE l.journal_id = ? ORDER BY l.id ASC");
        $stmt->execute([$viewId]);
        $viewLines = $stmt->fetchAll();
    }
}

$stmt = $pdo->prepare("SELECT j.*,
        (SELECT COALESCE(SUM(l.debit), 0) FROM finance_journal_lines l WHERE l.journal_id = j.id) AS total,
        (SELECT COUNT(*) FROM finance_journal_lines l WHERE l.journal_id = j.id) AS line_count
    FROM finance_journals j
    WHERE j.business_id = ?
    ORDER BY j.entry_date DESC, j.id DESC
    LIMIT 40");
$stmt->execute([$businessId]);
$journals = $stmt->fetchAll();

$sourceLabel = [
    'manual' => 'Manual',
    'sale' => 'Sales invoice',
    'purchase' => 'Purchase order',
    'expense' => 'Expense',
    'service_order' => 'Service order',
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

<?php finance_nav('journal'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Journal Entries</h1>
        <p class="page-subtitle">Every debit and credit in one place · manual entries must balance before they post</p>
    </div>
    <div>
        <a href="trial_balance.php" class="btn btn-secondary">Open Trial Balance</a>
    </div>
</div>

<div class="fin-grid-2">

    <div class="card" style="padding: 0;">
        <div class="card-toolbar">
            <h3 class="card-heading">Post a Manual Journal</h3>
            <span class="badge badge-info"><?php echo count($accounts); ?> active accounts</span>
        </div>
        <form action="journal.php" method="POST" style="padding: 14px;">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

            <div class="form-grid-2">
                <div class="form-group">
                    <label class="form-label">Entry Date *</label>
                    <input type="date" name="entry_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Memo *</label>
                    <input type="text" name="memo" class="form-control" placeholder="e.g. Opening balance, owner capital" required>
                </div>
            </div>

            <label class="form-label">Lines</label>
            <div class="fin-lines" id="journalLines">
                <?php for ($i = 0; $i < 2; $i++): ?>
                    <div class="fin-line-row">
                        <select name="account_ids[]" class="form-control" onchange="updateJournalTotals()">
                            <option value="">Select account</option>
                            <?php foreach ($accounts as $account): ?>
                                <option value="<?php echo (int)$account['id']; ?>">
                                    <?php echo sanitize($account['code'] . ' - ' . $account['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="line_descriptions[]" class="form-control" placeholder="Line note (optional)">
                        <input type="number" step="0.01" min="0" name="debits[]" class="form-control fin-num" placeholder="Debit" oninput="updateJournalTotals()">
                        <input type="number" step="0.01" min="0" name="credits[]" class="form-control fin-num" placeholder="Credit" oninput="updateJournalTotals()">
                        <button type="button" class="btn btn-danger btn-sm" onclick="removeJournalLine(this)">&times;</button>
                    </div>
                <?php endfor; ?>
            </div>

            <div style="margin-top: 8px;">
                <button type="button" class="btn btn-secondary btn-sm" onclick="addJournalLine()">+ Add Line</button>
            </div>

            <div class="fin-balance-strip">
                <span>Debit <strong id="journalDebitTotal">PKR 0.00</strong></span>
                <span>Credit <strong id="journalCreditTotal">PKR 0.00</strong></span>
                <span id="journalBalanceState" class="bad">Not balanced</span>
            </div>

            <div style="display: flex; justify-content: flex-end; margin-top: 12px;">
                <button type="submit" class="btn btn-primary">Post Journal Entry</button>
            </div>
        </form>
    </div>

    <div class="card" style="padding: 0;">
        <div class="card-toolbar">
            <h3 class="card-heading"><?php echo $viewEntry ? 'Entry ' . sanitize($viewEntry['entry_no']) : 'Recent Entries'; ?></h3>
            <?php if ($viewEntry): ?>
                <a href="journal.php" class="card-link">Show recent &rarr;</a>
            <?php endif; ?>
        </div>

        <?php if ($viewEntry): ?>
            <div style="padding: 12px 14px;">
                <div style="display: flex; gap: 16px; flex-wrap: wrap; font-size: .84rem; color: #334155; margin-bottom: 8px;">
                    <span><strong>Date:</strong> <?php echo date('M d, Y', strtotime($viewEntry['entry_date'])); ?></span>
                    <span><strong>Source:</strong> <?php echo sanitize($sourceLabel[$viewEntry['source']] ?? $viewEntry['source']); ?></span>
                    <span><strong>Memo:</strong> <?php echo sanitize($viewEntry['memo'] ?? '—'); ?></span>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Account</th>
                                <th>Description</th>
                                <th class="fin-num">Debit</th>
                                <th class="fin-num">Credit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $totalDebit = 0.0; $totalCredit = 0.0; ?>
                            <?php foreach ($viewLines as $line): ?>
                                <?php $totalDebit += (float)$line['debit']; $totalCredit += (float)$line['credit']; ?>
                                <tr>
                                    <td><code><?php echo sanitize($line['code']); ?></code> <?php echo sanitize($line['account_name']); ?></td>
                                    <td><?php echo sanitize($line['description'] ?? '—'); ?></td>
                                    <td class="fin-num"><?php echo (float)$line['debit'] > 0 ? formatCurrency($line['debit']) : '—'; ?></td>
                                    <td class="fin-num"><?php echo (float)$line['credit'] > 0 ? formatCurrency($line['credit']) : '—'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="fin-total-row">
                                <td colspan="2">Total</td>
                                <td class="fin-num"><?php echo formatCurrency($totalDebit); ?></td>
                                <td class="fin-num"><?php echo formatCurrency($totalCredit); ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Entry #</th>
                            <th>Date</th>
                            <th>Memo</th>
                            <th>Source</th>
                            <th class="fin-num">Amount</th>
                            <th style="text-align: right;">View</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($journals)): ?>
                            <tr><td colspan="6" class="fin-empty">No journal entries yet. Post one, or import existing documents from the finance overview.</td></tr>
                        <?php else: ?>
                            <?php foreach ($journals as $journal): ?>
                                <tr>
                                    <td><code><?php echo sanitize($journal['entry_no']); ?></code></td>
                                    <td><?php echo date('M d, Y', strtotime($journal['entry_date'])); ?></td>
                                    <td><?php echo sanitize($journal['memo'] ?? '—'); ?></td>
                                    <td><span class="badge badge-secondary"><?php echo sanitize($sourceLabel[$journal['source']] ?? $journal['source']); ?></span></td>
                                    <td class="fin-num"><?php echo formatCurrency($journal['total']); ?></td>
                                    <td style="text-align: right;"><a href="journal.php?view=<?php echo (int)$journal['id']; ?>" class="btn btn-secondary btn-sm">View</a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

</div>

</div><!-- /.dash -->

<script>
const accountOptions = <?php echo json_encode(array_map(function ($account) {
    return ['id' => (int)$account['id'], 'label' => $account['code'] . ' - ' . $account['name']];
}, $accounts)); ?>;

function formatMoney(value) {
    return 'PKR ' + (Number(value) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function updateJournalTotals() {
    let debit = 0;
    let credit = 0;
    document.querySelectorAll('#journalLines .fin-line-row').forEach(function (row) {
        debit += parseFloat(row.querySelector('input[name="debits[]"]').value) || 0;
        credit += parseFloat(row.querySelector('input[name="credits[]"]').value) || 0;
    });
    document.getElementById('journalDebitTotal').innerText = formatMoney(debit);
    document.getElementById('journalCreditTotal').innerText = formatMoney(credit);
    const state = document.getElementById('journalBalanceState');
    if (debit > 0 && Math.abs(debit - credit) < 0.005) {
        state.innerText = 'Balanced';
        state.className = 'ok';
    } else {
        state.innerText = 'Not balanced';
        state.className = 'bad';
    }
}

function addJournalLine() {
    const container = document.getElementById('journalLines');
    const row = document.createElement('div');
    row.className = 'fin-line-row';
    let options = '<option value="">Select account</option>';
    accountOptions.forEach(function (account) {
        options += '<option value="' + account.id + '">' + account.label.replace(/</g, '&lt;') + '</option>';
    });
    row.innerHTML = '<select name="account_ids[]" class="form-control" onchange="updateJournalTotals()">' + options + '</select>' +
        '<input type="text" name="line_descriptions[]" class="form-control" placeholder="Line note (optional)">' +
        '<input type="number" step="0.01" min="0" name="debits[]" class="form-control fin-num" placeholder="Debit" oninput="updateJournalTotals()">' +
        '<input type="number" step="0.01" min="0" name="credits[]" class="form-control fin-num" placeholder="Credit" oninput="updateJournalTotals()">' +
        '<button type="button" class="btn btn-danger btn-sm" onclick="removeJournalLine(this)">&times;</button>';
    container.appendChild(row);
}

function removeJournalLine(button) {
    const rows = document.querySelectorAll('#journalLines .fin-line-row');
    if (rows.length > 2) {
        button.closest('.fin-line-row').remove();
        updateJournalTotals();
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
