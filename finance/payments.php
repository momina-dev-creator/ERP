<?php
/**
 * Dizoora ERP - Payments: customer receipts and supplier payments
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

$methods = ['Cash', 'Bank Transfer', 'Cheque', 'Card', 'Online'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security validation failed.');
        header('Location: payments.php');
        exit();
    }

    $direction = ($_POST['action'] ?? '') === 'supplier_payment' ? 'out' : 'in';
    $amount = round((float)($_POST['amount'] ?? 0), 2);
    $date = finance_valid_date($_POST['payment_date'] ?? '');
    $method = in_array($_POST['method'] ?? '', $methods, true) ? $_POST['method'] : 'Cash';
    $reference = trim($_POST['reference'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    try {
        if ($amount <= 0) {
            throw new RuntimeException('Enter a payment amount greater than zero.');
        }

        if ($direction === 'in') {
            $partyId = (int)($_POST['customer_id'] ?? 0);
            $stmt = $businessType === 'product'
                ? $pdo->prepare("SELECT name FROM customers WHERE id = ? AND business_id = ?")
                : $pdo->prepare("SELECT name FROM customers WHERE id = ?");
            $stmt->execute($businessType === 'product' ? [$partyId, $businessId] : [$partyId]);
            $partyName = $stmt->fetchColumn();
            if (!$partyName) {
                throw new RuntimeException('Select a customer from this business.');
            }
        } else {
            if ($businessType !== 'product') {
                throw new RuntimeException('Supplier payments are only available in the product workspace.');
            }
            $partyId = (int)($_POST['supplier_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT name FROM suppliers WHERE id = ? AND business_id = ?");
            $stmt->execute([$partyId, $businessId]);
            $partyName = $stmt->fetchColumn();
            if (!$partyName) {
                throw new RuntimeException('Select a supplier from this business.');
            }
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("INSERT INTO finance_payments
            (business_id, payment_no, payment_date, direction, party_type, party_id, amount, method, reference, notes, journal_id)
            VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, NULL)");
        $stmt->execute([
            $businessId,
            $date,
            $direction,
            $direction === 'in' ? 'customer' : 'supplier',
            $partyId,
            $amount,
            $method,
            $reference !== '' ? $reference : null,
            $notes !== '' ? $notes : null,
        ]);
        $paymentId = (int)$pdo->lastInsertId();
        $number = ($direction === 'in' ? 'RCPT-' : 'PAY-') . str_pad((string)$paymentId, 6, '0', STR_PAD_LEFT);

        $journalId = $direction === 'in'
            ? finance_post_receipt($pdo, $businessId, $paymentId, $date, $amount, $number . ' · ' . $partyName, $userId)
            : finance_post_supplier_payment($pdo, $businessId, $paymentId, $date, $amount, $number . ' · ' . $partyName, $userId);

        $pdo->prepare("UPDATE finance_payments SET payment_no = ?, journal_id = ? WHERE id = ? AND business_id = ?")
            ->execute([$number, $journalId, $paymentId, $businessId]);

        $pdo->commit();
        setFlash('success', ($direction === 'in' ? 'Receipt ' : 'Supplier payment ') . $number . ' recorded and posted to the ledger.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }

    header('Location: payments.php');
    exit();
}

$customers = $businessType === 'product'
    ? $pdo->prepare("SELECT id, name FROM customers WHERE business_id = ? ORDER BY name ASC")
    : $pdo->prepare("SELECT id, name FROM customers ORDER BY name ASC");
$customers->execute($businessType === 'product' ? [$businessId] : []);
$customers = $customers->fetchAll();

$suppliers = [];
if ($businessType === 'product') {
    $stmt = $pdo->prepare("SELECT id, name FROM suppliers WHERE business_id = ? ORDER BY name ASC");
    $stmt->execute([$businessId]);
    $suppliers = $stmt->fetchAll();
}

if ($businessType === 'product') {
    $stmt = $pdo->prepare("SELECT p.*, COALESCE(c.name, s.name, 'Removed party') AS party_name
        FROM finance_payments p
        LEFT JOIN customers c ON p.party_type = 'customer' AND c.id = p.party_id
        LEFT JOIN suppliers s ON p.party_type = 'supplier' AND s.id = p.party_id
        WHERE p.business_id = ?
        ORDER BY p.payment_date DESC, p.id DESC
        LIMIT 100");
} else {
    // The service database has no suppliers table, so only customer receipts exist.
    $stmt = $pdo->prepare("SELECT p.*, c.name AS party_name
        FROM finance_payments p LEFT JOIN customers c ON c.id = p.party_id
        WHERE p.business_id = ? ORDER BY p.payment_date DESC, p.id DESC LIMIT 100");
}
$stmt->execute([$businessId]);
$payments = $stmt->fetchAll();

$moneyIn = 0.0;
$moneyOut = 0.0;
foreach ($payments as $payment) {
    if ($payment['direction'] === 'in') {
        $moneyIn += (float)$payment['amount'];
    } else {
        $moneyOut += (float)$payment['amount'];
    }
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('payments'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Payments &amp; Receipts</h1>
        <p class="page-subtitle">Record money that comes in and goes out. Every payment posts to cash / bank.</p>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <button class="btn btn-secondary" data-modal-target="supplierModal" <?php echo $businessType === 'product' ? '' : 'disabled'; ?>>Pay Supplier</button>
        <button class="btn btn-primary" data-modal-target="receiptModal">Receive Payment</button>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Money Received</div>
            <div class="stat-value"><?php echo formatCurrency($moneyIn); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-rose">
        <div>
            <div class="stat-title">Money Paid</div>
            <div class="stat-value"><?php echo formatCurrency($moneyOut); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 18 13.5 8.5 8.5 13.5 1 6"/><polyline points="17 18 23 18 23 12"/></svg>
        </div>
    </div>
    <div class="stat-card <?php echo ($moneyIn - $moneyOut) >= 0 ? 'c-cyan' : 'c-amber'; ?>">
        <div>
            <div class="stat-title">Net Cash Movement</div>
            <div class="stat-value"><?php echo formatCurrency($moneyIn - $moneyOut); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Payment #</th>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Party</th>
                    <th>Method</th>
                    <th>Reference</th>
                    <th class="fin-num">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($payments)): ?>
                    <tr><td colspan="7" class="fin-empty">No payments recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><code><?php echo sanitize($payment['payment_no'] ?? '—'); ?></code></td>
                            <td><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></td>
                            <td>
                                <?php if ($payment['direction'] === 'in'): ?>
                                    <span class="badge badge-success">Received</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Paid</span>
                                <?php endif; ?>
                            </td>
                            <td><strong><?php echo sanitize($payment['party_name']); ?></strong></td>
                            <td><?php echo sanitize($payment['method']); ?></td>
                            <td><?php echo sanitize($payment['reference'] ?? '—'); ?></td>
                            <td class="fin-num <?php echo $payment['direction'] === 'in' ? 'fin-pos' : 'fin-neg'; ?>"><?php echo formatCurrency($payment['amount']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="fin-note">
    A receipt debits cash / bank and credits receivables. A supplier payment debits payables and credits cash / bank. Open balances update on the Receivables and Payables pages.
</div>

<!-- Customer receipt -->
<div class="modal-backdrop" id="receiptModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Receive Customer Payment</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form action="payments.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="receipt">

                <div class="form-group">
                    <label class="form-label">Customer *</label>
                    <select name="customer_id" class="form-control" required>
                        <option value="">Select customer</option>
                        <?php foreach ($customers as $customer): ?>
                            <option value="<?php echo (int)$customer['id']; ?>"><?php echo sanitize($customer['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Amount *</label>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="0.00" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date *</label>
                        <input type="date" name="payment_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Method</label>
                        <select name="method" class="form-control">
                            <?php foreach ($methods as $method): ?>
                                <option value="<?php echo $method; ?>"><?php echo $method; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Reference</label>
                        <input type="text" name="reference" class="form-control" placeholder="Cheque no, transfer id">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" placeholder="Optional">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Receipt</button>
            </div>
        </form>
    </div>
</div>

<!-- Supplier payment -->
<div class="modal-backdrop" id="supplierModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Pay Supplier</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form action="payments.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="supplier_payment">

                <div class="form-group">
                    <label class="form-label">Supplier *</label>
                    <select name="supplier_id" class="form-control" required>
                        <option value="">Select supplier</option>
                        <?php foreach ($suppliers as $supplier): ?>
                            <option value="<?php echo (int)$supplier['id']; ?>"><?php echo sanitize($supplier['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Amount *</label>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="0.00" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date *</label>
                        <input type="date" name="payment_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Method</label>
                        <select name="method" class="form-control">
                            <?php foreach ($methods as $method): ?>
                                <option value="<?php echo $method; ?>"><?php echo $method; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Reference</label>
                        <input type="text" name="reference" class="form-control" placeholder="Cheque no, transfer id">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" placeholder="Optional">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Payment</button>
            </div>
        </form>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
