<?php
/**
 * Dizoora ERP - Credit Notes (sales returns)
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

$sales = [];
if ($businessType === 'product') {
    $stmt = $pdo->prepare("SELECT s.id, s.invoice_no, s.sale_date, s.customer_id, s.total_amount, s.tax_rate,
            c.name AS customer_name,
            (SELECT COALESCE(SUM(cn.total_amount), 0) FROM finance_credit_notes cn WHERE cn.business_id = s.business_id AND cn.sales_id = s.id) AS credited
        FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
        WHERE s.business_id = ?
        ORDER BY s.id DESC LIMIT 200");
    $stmt->execute([$businessId]);
    $sales = $stmt->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security validation failed.');
        header('Location: credit_notes.php');
        exit();
    }

    if ($businessType !== 'product') {
        setFlash('danger', 'Credit notes are available in the product workspace.');
        header('Location: credit_notes.php');
        exit();
    }

    $saleId = (int)($_POST['sales_id'] ?? 0);
    $amount = round((float)($_POST['amount'] ?? 0), 2);
    $date = finance_valid_date($_POST['note_date'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    $restock = isset($_POST['restock']) ? 1 : 0;

    try {
        $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ? AND business_id = ?");
        $stmt->execute([$saleId, $businessId]);
        $sale = $stmt->fetch();
        if (!$sale) {
            throw new RuntimeException('Select an invoice from this business.');
        }
        if ($amount <= 0) {
            throw new RuntimeException('Enter a credit amount greater than zero.');
        }

        $stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM finance_credit_notes WHERE business_id = ? AND sales_id = ?");
        $stmt->execute([$businessId, $saleId]);
        $credited = (float)$stmt->fetchColumn();

        $saleTotal = (float)$sale['total_amount'];
        $available = round($saleTotal - $credited, 2);
        if ($amount > $available + 0.004) {
            throw new RuntimeException('The credit exceeds the open amount of this invoice (' . formatCurrency($available) . ').');
        }

        $rate = (float)($sale['tax_rate'] ?? 0);
        if ($rate > 0) {
            $subtotal = round($amount / (1 + ($rate / 100)), 2);
            $tax = round($amount - $subtotal, 2);
        } else {
            $subtotal = $amount;
            $tax = 0.0;
        }

        $cost = 0.0;
        if ($restock) {
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(si.quantity * p.cost_price), 0)
                FROM sale_items si JOIN products p ON p.id = si.product_id
                WHERE si.sale_id = ?");
            $stmt->execute([$saleId]);
            $saleCost = (float)$stmt->fetchColumn();
            $cost = $saleTotal > 0 ? round($saleCost * ($amount / $saleTotal), 2) : 0.0;
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("INSERT INTO finance_credit_notes
            (business_id, note_no, note_date, customer_id, sales_id, reason, subtotal, tax_amount, total_amount, cost_reversed, restock, journal_id)
            VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)");
        $stmt->execute([
            $businessId,
            $date,
            (int)$sale['customer_id'],
            $saleId,
            $reason !== '' ? $reason : null,
            $subtotal,
            $tax,
            $amount,
            $cost,
            $restock,
        ]);
        $noteId = (int)$pdo->lastInsertId();
        $number = 'CN-' . str_pad((string)$noteId, 6, '0', STR_PAD_LEFT);

        $journalId = finance_post_credit_note($pdo, $businessId, $noteId, $date, $subtotal, $tax, $cost, $number, $userId);

        $pdo->prepare("UPDATE finance_credit_notes SET note_no = ?, journal_id = ? WHERE id = ? AND business_id = ?")
            ->execute([$number, $journalId, $noteId, $businessId]);

        if ($restock) {
            $stmt = $pdo->prepare("SELECT si.product_id, si.quantity FROM sale_items si WHERE si.sale_id = ?");
            $stmt->execute([$saleId]);
            foreach ($stmt->fetchAll() as $item) {
                $ratio = $saleTotal > 0 ? ($amount / $saleTotal) : 0;
                $returnQty = (int)round($item['quantity'] * $ratio);
                if ($returnQty <= 0) {
                    continue;
                }
                $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ? AND business_id = ?")
                    ->execute([$returnQty, (int)$item['product_id'], $businessId]);
                $pdo->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, 'In', ?, ?)")
                    ->execute([$businessId, (int)$item['product_id'], $returnQty, 'Credit note ' . $number]);
            }
        }

        $pdo->commit();
        setFlash('success', 'Credit note ' . $number . ' posted' . ($restock ? ' and stock returned to inventory' : '') . '.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }

    header('Location: credit_notes.php');
    exit();
}

$notes = [];
$totalCredited = 0.0;

if ($businessType === 'product') {
    $stmt = $pdo->prepare("SELECT cn.*, c.name AS customer_name, s.invoice_no
        FROM finance_credit_notes cn
        LEFT JOIN customers c ON c.id = cn.customer_id
        LEFT JOIN sales s ON s.id = cn.sales_id
        WHERE cn.business_id = ?
        ORDER BY cn.note_date DESC, cn.id DESC LIMIT 100");
    $stmt->execute([$businessId]);
    $notes = $stmt->fetchAll();

    foreach ($notes as $note) {
        $totalCredited += (float)$note['total_amount'];
    }
}

$saleData = [];
foreach ($sales as $sale) {
    $saleData[] = [
        'id' => (int)$sale['id'],
        'invoice_no' => $sale['invoice_no'],
        'customer' => $sale['customer_name'] ?: 'Walk-in Client',
        'total' => (float)$sale['total_amount'],
        'tax_rate' => (float)$sale['tax_rate'],
        'available' => round((float)$sale['total_amount'] - (float)$sale['credited'], 2),
    ];
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('notes'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Credit Notes</h1>
        <p class="page-subtitle">Reverse a sale, reduce the customer balance and optionally put stock back</p>
    </div>
</div>

<?php if ($businessType !== 'product'): ?>
    <div class="card">
        <p class="fin-empty">Credit notes apply to product sales. Service billing is adjusted on the Invoices page.</p>
    </div>
<?php else: ?>

    <div class="stats-grid">
        <div class="stat-card c-amber">
            <div>
                <div class="stat-title">Credited (last 100)</div>
                <div class="stat-value"><?php echo formatCurrency($totalCredited); ?></div>
            </div>
            <div class="stat-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/></svg>
            </div>
        </div>
        <div class="stat-card c-cyan">
            <div>
                <div class="stat-title">Credit Notes</div>
                <div class="stat-value"><?php echo number_format(count($notes)); ?></div>
            </div>
            <div class="stat-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            </div>
        </div>
    </div>

    <div class="fin-grid-2" style="margin-bottom: 10px;">

        <div class="card">
            <h3 class="section-title">Issue a Credit Note</h3>
            <form action="credit_notes.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                <div class="form-group">
                    <label class="form-label">Original Invoice *</label>
                    <select name="sales_id" id="creditSale" class="form-control" onchange="fillCreditSale()" required>
                        <option value="">Select invoice</option>
                        <?php foreach ($sales as $sale): ?>
                            <option value="<?php echo (int)$sale['id']; ?>">
                                <?php echo sanitize($sale['invoice_no'] . ' · ' . ($sale['customer_name'] ?: 'Walk-in') . ' · ' . formatCurrency($sale['total_amount'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="fin-grid-2">
                    <div class="form-group">
                        <label class="form-label">Credit Amount (incl. tax) *</label>
                        <input type="number" step="0.01" min="0.01" name="amount" id="creditAmount" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date *</label>
                        <input type="date" name="note_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Reason</label>
                    <input type="text" name="reason" class="form-control" placeholder="Damaged item, wrong delivery, price correction">
                </div>

                <label class="form-label" style="display: flex; align-items: center; gap: 8px; text-transform: none; letter-spacing: 0; font-size: .82rem;">
                    <input type="checkbox" name="restock" value="1">
                    Return the goods to inventory and reverse the cost of goods sold
                </label>

                <div class="fin-note" id="creditHint" style="margin-top: 10px;">
                    Select an invoice to see its open amount and tax rate.
                </div>

                <div style="display: flex; justify-content: flex-end; margin-top: 10px;">
                    <button type="submit" class="btn btn-primary">Post Credit Note</button>
                </div>
            </form>
        </div>

        <div class="card" style="padding: 0;">
            <div class="card-toolbar"><h3 class="card-heading">Recent Credit Notes</h3></div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Note #</th>
                            <th>Customer</th>
                            <th>Invoice</th>
                            <th>Date</th>
                            <th class="fin-num">Amount</th>
                            <th>Stock</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($notes)): ?>
                            <tr><td colspan="6" class="fin-empty">No credit notes issued yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($notes as $note): ?>
                                <tr>
                                    <td><code><?php echo sanitize($note['note_no']); ?></code></td>
                                    <td><?php echo sanitize($note['customer_name'] ?? 'Walk-in'); ?></td>
                                    <td><?php echo sanitize($note['invoice_no'] ?? '—'); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($note['note_date'])); ?></td>
                                    <td class="fin-num"><?php echo formatCurrency($note['total_amount']); ?></td>
                                    <td>
                                        <?php if ($note['restock']): ?>
                                            <span class="badge badge-success">Returned</span>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">No return</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

<?php endif; ?>

</div><!-- /.dash -->

<script>
const creditSales = <?php echo json_encode($saleData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

function fillCreditSale() {
    const saleId = parseInt(document.getElementById('creditSale').value, 10);
    const sale = creditSales.find(function (item) { return item.id === saleId; });
    const hint = document.getElementById('creditHint');
    if (!sale) {
        hint.innerText = 'Select an invoice to see its open amount and tax rate.';
        return;
    }
    hint.innerText = 'Open amount: PKR ' + sale.available.toFixed(2) +
        ' · Tax rate: ' + sale.tax_rate.toFixed(2) + '% · ' + sale.customer;
    document.getElementById('creditAmount').max = sale.available;
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
