<?php
/**
 * Dizoora ERP - Product Business Expenses Tracker
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
require_once __DIR__ . '/../finance/finance_bootstrap.php';
$finance = finance_settings($pdo, (int)$businessId);
$userId = (int)($_SESSION['user_id'] ?? 0);
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: expenses.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? 'General');
        $amount = (float)($_POST['amount'] ?? 0);
        $expenseDate = $_POST['expense_date'] ?? date('Y-m-d');
        $notes = trim($_POST['notes'] ?? '');

        if (!empty($title) && $amount > 0) {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("INSERT INTO expenses (business_id, title, category, amount, expense_date, notes) VALUES (:business_id, :title, :category, :amount, :edate, :notes)");
                $stmt->execute([':business_id' => $businessId, ':title' => $title, ':category' => $category, ':amount' => $amount, ':edate' => $expenseDate, ':notes' => $notes]);
                $expenseId = (int)$pdo->lastInsertId();
                finance_post_expense($pdo, (int)$businessId, $expenseId, $expenseDate, $amount, $title, $category, $userId);
                $pdo->commit();
                setFlash('success', 'Expense recorded and posted to Operating Expenses.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                setFlash('danger', 'Could not record the expense: ' . $e->getMessage());
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = :id AND business_id = :business_id");
        $stmt->execute([':id' => $id, ':business_id' => $businessId]);
        finance_delete_source($pdo, (int)$businessId, 'expense', $id);
        setFlash('success', 'Expense log deleted and its ledger entry removed.');
    }

    header('Location: expenses.php');
    exit();
}

$stmtExp = $pdo->prepare("SELECT * FROM expenses WHERE business_id = ? ORDER BY id DESC");
$stmtExp->execute([$businessId]);
$expenses = $stmtExp->fetchAll();

$stmtTot = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ?");
$stmtTot->execute([$businessId]);
$totalExpenses = $stmtTot->fetchColumn();

// KPI summaries (derived from the rows loaded above)
$expCount = count($expenses);
$expMonth = 0.0;
$curMonth = date('Y-m');
foreach ($expenses as $e) {
    if (date('Y-m', strtotime($e['expense_date'])) === $curMonth) { $expMonth += (float)$e['amount']; }
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-amber">

<div class="page-header">
    <div>
        <h1 class="page-title">Operational Expenses</h1>
        <p class="page-subtitle">Track warehouse utilities, logistics freight, marketing & overhead costs</p>
    </div>

    <div>
        <button class="btn btn-primary" data-modal-target="addExpenseModal">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Log New Expense
        </button>
    </div>
</div>

<!-- KPI summary -->
<div class="stats-grid">
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Total Business Expenses</div>
            <div class="stat-value"><?php echo formatCurrency($totalExpenses); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
    <div class="stat-card c-rose">
        <div>
            <div class="stat-title">This Month</div>
            <div class="stat-value"><?php echo formatCurrency($expMonth); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        </div>
    </div>
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Entries Logged</div>
            <div class="stat-value"><?php echo number_format($expCount); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Category</th>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Notes</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($expenses)): ?>
                    <tr><td colspan="6" style="text-align: center; color: var(--text-muted); padding: 30px;">No expenses recorded.</td></tr>
                <?php else: ?>
                    <?php foreach ($expenses as $e): ?>
                        <tr>
                            <td><strong><?php echo sanitize($e['title']); ?></strong></td>
                            <td><span class="badge badge-secondary"><?php echo sanitize($e['category']); ?></span></td>
                            <td><?php echo date('M d, Y', strtotime($e['expense_date'])); ?></td>
                            <td><strong class="money-out"><?php echo formatCurrency($e['amount']); ?></strong></td>
                            <td><?php echo sanitize($e['notes'] ?? '—'); ?></td>
                            <td style="text-align: right;">
                                <?php $viewRows = [
                                    ['Title', $e['title']],
                                    ['Category', $e['category']],
                                    ['Date', date('M d, Y', strtotime($e['expense_date']))],
                                    ['Amount', formatCurrency($e['amount'])],
                                    ['Notes', $e['notes'] ?? ''],
                                ]; ?>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="viewRecord('Expense details', <?php echo htmlspecialchars(json_encode($viewRows, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>)">View</button>
                                <form action="expenses.php" method="POST" style="display: inline;" onsubmit="return confirm('Delete expense entry?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $e['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal-backdrop" id="addExpenseModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Log Expense</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form action="expenses.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="add">

                <div class="form-group">
                    <label class="form-label">Expense Title *</label>
                    <input type="text" name="title" class="form-control" placeholder="e.g. Warehouse Rent & Utilities" required>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label">Category</label>
                        <select name="category" class="form-control">
                            <option value="Utilities">Utilities</option>
                            <option value="Logistics">Logistics & Freight</option>
                            <option value="Payroll">Salaries & Wages</option>
                            <option value="Marketing">Marketing & Ads</option>
                            <option value="General">General Administrative</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Amount (PKR) *</label>
                        <input type="number" step="0.01" name="amount" class="form-control" placeholder="0.00" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Expense Date</label>
                    <input type="date" name="expense_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" placeholder="Additional details..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Expense Log</button>
            </div>
        </form>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
