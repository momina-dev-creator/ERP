<?php
/**
 * Dizoora ERP - Sales invoice document
 *
 * Shows one invoice, the payments against it and the form to record a receipt.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$businessId = (int)$businessId;
$userId = (int)($_SESSION['user_id'] ?? 0);

require_once __DIR__ . '/module_helper.php';
finance_settings($pdo, $businessId);
sp_ensure_schema($pdo);

$saleId = (int)($_GET['id'] ?? $_POST['sale_id'] ?? 0);
$csrfToken = generateCSRFToken();
$methods = ['Cash', 'Bank Transfer', 'Cheque', 'Card', 'Online'];

$stmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? AND business_id = ? LIMIT 1');
$stmt->execute([$saleId, $businessId]);
$sale = $stmt->fetch();

if (!$sale) {
    setFlash('danger', 'Invoice not found in this business.');
    header('Location: sales.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: sales_view.php?id=' . $saleId);
        exit();
    }

    if ((string)($_POST['action'] ?? 'receipt') === 'void') {
        try {
            $invoiceNo = sp_void_sale($pdo, $businessId, $saleId, trim((string)($_POST['void_reason'] ?? '')));
            setFlash('success', 'Invoice ' . $invoiceNo . ' voided. Stock went back and the books entry was removed.');
        } catch (Throwable $e) {
            setFlash('danger', $e->getMessage());
        }
        header('Location: sales.php');
        exit();
    }

    try {
        $number = sp_record_payment(
            $pdo,
            $businessId,
            $userId,
            'sale',
            $saleId,
            (float)($_POST['amount'] ?? 0),
            finance_valid_date((string)($_POST['payment_date'] ?? '')),
            (string)($_POST['method'] ?? 'Cash'),
            trim((string)($_POST['reference'] ?? '')),
            'Invoice ' . $sale['invoice_no']
        );
        setFlash('success', 'Receipt ' . $number . ' recorded and posted to the ledger.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: sales_view.php?id=' . $saleId);
    exit();
}

$customer = null;
if (!empty($sale['customer_id'])) {
    $stmt = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$sale['customer_id']]);
    $customer = $stmt->fetch() ?: null;
}

$stmt = $pdo->prepare('SELECT si.*, p.name AS product_name, p.sku, COALESCE(u.short_name, p.unit) AS unit_name
    FROM sale_items si
    JOIN products p ON p.id = si.product_id
    LEFT JOIN units u ON u.id = si.unit_id
    WHERE si.sale_id = ?
    ORDER BY si.id ASC');
$stmt->execute([$saleId]);
$items = $stmt->fetchAll();

$payments = sp_document_payments($pdo, $businessId, (string)$sale['invoice_no']);
$business = sp_business($pdo, $businessId);
$credited = sp_sale_credited($pdo, $businessId, $saleId);

$stmt = $pdo->prepare('SELECT * FROM sales_returns WHERE business_id = ? AND sale_id = ? ORDER BY id DESC');
$stmt->execute([$businessId, $saleId]);
$returns = $stmt->fetchAll();

$total = (float)$sale['total_amount'];
$taxAmount = (float)$sale['tax_amount'];
$paid = (float)$sale['paid_amount'];
$balance = round($total - $paid - $credited, 2);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-cyan">

<?php sp_nav('sales', 'list'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Invoice <?php echo sanitize($sale['invoice_no']); ?></h1>
        <p class="page-subtitle">Issued on <?php echo date('M d, Y', strtotime($sale['sale_date'])); ?></p>
    </div>
    <div class="btn-row">
        <a href="sales.php" class="btn btn-secondary">&larr; Back to Sales</a>
        <?php if ($balance > 0.004 || $credited > 0): ?>
            <a href="sales_return.php?sale_id=<?php echo $saleId; ?>" class="btn btn-secondary">Return Items</a>
        <?php endif; ?>
        <button type="button" class="btn btn-primary" onclick="window.print()">Print Invoice</button>
    </div>
</div>

<div class="doc-layout">

    <div class="card" style="padding: 0;">
        <div class="doc-head">
            <div>
                <h2 class="doc-brand"><?php echo sanitize($business['business_name']); ?></h2>
                <p class="doc-brand-meta">
                    <?php echo sanitize($business['address'] ?: 'Address not set'); ?><br>
                    <?php echo $business['phone'] ? sanitize($business['phone']) : ''; ?>
                </p>
            </div>
            <div>
                <div class="doc-type">Sales Invoice</div>
                <div class="doc-no"><?php echo sanitize($sale['invoice_no']); ?></div>
                <div class="doc-no"><?php echo date('M d, Y', strtotime($sale['sale_date'])); ?></div>
            </div>
        </div>

        <div class="doc-parties">
            <div>
                <div class="doc-party-label">Billed To</div>
                <div class="doc-party-name"><?php echo sanitize($customer['name'] ?? 'Walk-in Client'); ?></div>
                <div class="doc-party-meta">
                    <?php if ($customer): ?>
                        <?php echo $customer['address'] ? sanitize($customer['address']) . '<br>' : ''; ?>
                        <?php echo $customer['phone'] ? sanitize($customer['phone']) : ''; ?>
                    <?php else: ?>
                        Paid at the counter
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <div class="doc-party-label">Payment</div>
                <div style="margin-top:4px;"><?php echo renderStatusBadge($sale['payment_status']); ?></div>
                <div class="doc-party-meta" style="margin-top:6px;">
                    Tax rate: <?php echo number_format((float)$sale['tax_rate'], 2); ?>%
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Item</th>
                        <th>Unit</th>
                        <th class="num">Qty</th>
                        <th class="num">Unit Price</th>
                        <th class="num">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="6">This invoice has no line items.</td></tr>
                    <?php else: ?>
                        <?php foreach ($items as $index => $item): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td>
                                    <strong><?php echo sanitize($item['product_name']); ?></strong>
                                    <span class="muted" style="font-size:.75rem;"> · <?php echo sanitize($item['sku']); ?></span>
                                </td>
                                <td><?php echo sanitize($item['unit_name'] ?? 'pcs'); ?></td>
                                <td class="num"><?php echo (int)$item['quantity']; ?></td>
                                <td class="num"><?php echo formatCurrency($item['unit_price']); ?></td>
                                <td class="num"><?php echo formatCurrency($item['subtotal']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="doc-totals">
            <div><span>Subtotal</span><span><?php echo formatCurrency($total - $taxAmount); ?></span></div>
            <div><span>Tax (<?php echo number_format((float)$sale['tax_rate'], 2); ?>%)</span><span><?php echo formatCurrency($taxAmount); ?></span></div>
            <div class="strong"><span>Invoice Total</span><span><?php echo formatCurrency($total); ?></span></div>
            <div><span>Received</span><span><?php echo formatCurrency($paid); ?></span></div>
            <div><span>Returned (credit)</span><span><?php echo formatCurrency($credited); ?></span></div>
            <div class="strong <?php echo $balance > 0 ? 'neg' : 'pos'; ?>"><span>Balance Due</span><span><?php echo formatCurrency($balance); ?></span></div>
        </div>
    </div>

    <div class="doc-side">
        <div class="card">
            <h3 class="card-heading">Summary</h3>
            <div class="sum-list">
                <div class="sum-row"><span>Invoice total</span><span><?php echo formatCurrency($total); ?></span></div>
                <div class="sum-row"><span>Money received</span><span><?php echo formatCurrency($paid); ?></span></div>
                <div class="sum-row"><span>Returned (credit)</span><span><?php echo formatCurrency($credited); ?></span></div>
                <div class="sum-row"><span>Open balance</span><span class="<?php echo $balance > 0 ? 'neg' : 'pos'; ?>"><?php echo formatCurrency($balance); ?></span></div>
                <div class="sum-row"><span>Items</span><span><?php echo count($items); ?></span></div>
            </div>
        </div>

        <div class="card no-print">
            <h3 class="card-heading">Record Receipt</h3>
            <?php if ($balance <= 0.004): ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0 0;">This invoice is fully paid.</p>
            <?php else: ?>
                <form action="sales_view.php" method="POST" style="margin-top:8px;">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="sale_id" value="<?php echo $saleId; ?>">

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">Amount *</label>
                            <input type="number" step="0.01" min="0.01" max="<?php echo number_format($balance, 2, '.', ''); ?>" name="amount" class="form-control" value="<?php echo number_format($balance, 2, '.', ''); ?>" required>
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
                    <button type="submit" class="btn btn-primary" style="width:100%;">Save Receipt</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($returns): ?>
            <div class="card no-print">
                <h3 class="card-heading">Returns on this Invoice</h3>
                <div class="sum-list">
                    <?php foreach ($returns as $row): ?>
                        <div class="sum-row">
                            <span>
                                <?php echo sanitize($row['return_no']); ?>
                                <div class="muted" style="font-size:.72rem;"><?php echo date('M d, Y', strtotime($row['return_date'])); ?></div>
                            </span>
                            <span class="neg"><?php echo formatCurrency($row['total_amount']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$payments && $credited <= 0.004): ?>
            <div class="card no-print">
                <h3 class="card-heading">Void Invoice</h3>
                <p class="muted" style="font-size:.78rem;margin:8px 0;">Use this for a wrong entry. The stock goes back and the books entry is removed. The invoice stays in the list as void.</p>
                <form action="sales_view.php" method="POST" onsubmit="return confirm('Void this invoice? The stock returns and the books entry is removed.');">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="sale_id" value="<?php echo $saleId; ?>">
                    <input type="hidden" name="action" value="void">
                    <div class="form-group">
                        <label class="form-label">Reason</label>
                        <input type="text" name="void_reason" class="form-control" placeholder="Wrong customer, duplicate entry">
                    </div>
                    <button type="submit" class="btn btn-danger" style="width:100%;">Void Invoice</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="card no-print">
            <h3 class="card-heading">Receipts on this Invoice</h3>
            <?php if (empty($payments)): ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0 0;">No receipt recorded yet.</p>
            <?php else: ?>
                <div class="sum-list">
                    <?php foreach ($payments as $payment): ?>
                        <div class="sum-row">
                            <span>
                                <?php echo date('M d, Y', strtotime($payment['payment_date'])); ?>
                                <span class="muted" style="font-size:.75rem;"><?php echo sanitize($payment['payment_no'] ?? ''); ?></span>
                            </span>
                            <span><?php echo formatCurrency($payment['amount']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
