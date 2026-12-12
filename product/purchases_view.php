<?php
/**
 * Dizoora ERP - Purchase order document
 *
 * Shows one order, its goods status, the supplier payments and the
 * actions: receive goods, cancel a pending order, pay the supplier.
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

$purchaseId = (int)($_GET['id'] ?? $_POST['purchase_id'] ?? 0);
$csrfToken = generateCSRFToken();
$methods = ['Cash', 'Bank Transfer', 'Cheque', 'Card', 'Online'];

$stmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? AND business_id = ? LIMIT 1');
$stmt->execute([$purchaseId, $businessId]);
$purchase = $stmt->fetch();

if (!$purchase) {
    setFlash('danger', 'Purchase order not found in this business.');
    header('Location: purchases.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: purchases_view.php?id=' . $purchaseId);
        exit();
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'receive') {
            $refNo = sp_receive_purchase($pdo, $businessId, $purchaseId, $userId);
            setFlash('success', 'Purchase order ' . $refNo . ' received. Stock and the supplier bill are updated.');
        } elseif ($action === 'cancel') {
            $refNo = sp_cancel_purchase($pdo, $businessId, $purchaseId);
            setFlash('success', 'Purchase order ' . $refNo . ' cancelled.');
        } elseif ($action === 'void') {
            $refNo = sp_void_purchase($pdo, $businessId, $purchaseId, trim((string)($_POST['void_reason'] ?? '')));
            setFlash('success', 'Purchase order ' . $refNo . ' voided. Stock went out and the books entry was removed.');
            header('Location: purchases.php');
            exit();
        } elseif ($action === 'pay') {
            $number = sp_record_payment(
                $pdo,
                $businessId,
                $userId,
                'purchase',
                $purchaseId,
                (float)($_POST['amount'] ?? 0),
                finance_valid_date((string)($_POST['payment_date'] ?? '')),
                (string)($_POST['method'] ?? 'Cash'),
                trim((string)($_POST['reference'] ?? '')),
                'Purchase ' . $purchase['reference_no']
            );
            setFlash('success', 'Supplier payment ' . $number . ' recorded and posted to the ledger.');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: purchases_view.php?id=' . $purchaseId);
    exit();
}

$supplier = null;
if (!empty($purchase['supplier_id'])) {
    $stmt = $pdo->prepare('SELECT * FROM suppliers WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$purchase['supplier_id']]);
    $supplier = $stmt->fetch() ?: null;
}

$stmt = $pdo->prepare('SELECT pi.*, p.name AS product_name, p.sku, COALESCE(u.short_name, p.unit) AS unit_name
    FROM purchase_items pi
    JOIN products p ON p.id = pi.product_id
    LEFT JOIN units u ON u.id = pi.unit_id
    WHERE pi.purchase_id = ?
    ORDER BY pi.id ASC');
$stmt->execute([$purchaseId]);
$items = $stmt->fetchAll();

$payments = sp_document_payments($pdo, $businessId, (string)$purchase['reference_no']);
$business = sp_business($pdo, $businessId);
$credited = sp_purchase_credited($pdo, $businessId, $purchaseId);

$stmt = $pdo->prepare('SELECT * FROM purchase_returns WHERE business_id = ? AND purchase_id = ? ORDER BY id DESC');
$stmt->execute([$businessId, $purchaseId]);
$returns = $stmt->fetchAll();

$total = (float)$purchase['total_amount'];
$taxAmount = (float)$purchase['tax_amount'];
$paid = (float)$purchase['paid_amount'];
$balance = round($total - $paid - $credited, 2);
$isPending = $purchase['status'] === 'Pending';
$isReceived = $purchase['status'] === 'Received';
$isCancelled = $purchase['status'] === 'Cancelled';

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-violet">

<?php sp_nav('purchases', 'list'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Purchase Order <?php echo sanitize($purchase['reference_no']); ?></h1>
        <p class="page-subtitle">Dated <?php echo date('M d, Y', strtotime($purchase['purchase_date'])); ?></p>
    </div>
    <div class="btn-row">
        <a href="purchases.php" class="btn btn-secondary">&larr; Back to Purchases</a>
        <?php if ($isReceived): ?>
            <a href="purchases_return.php?purchase_id=<?php echo $purchaseId; ?>" class="btn btn-secondary">Return Items</a>
        <?php endif; ?>
        <button type="button" class="btn btn-primary" onclick="window.print()">Print Order</button>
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
                <div class="doc-type">Purchase Order</div>
                <div class="doc-no"><?php echo sanitize($purchase['reference_no']); ?></div>
                <div class="doc-no"><?php echo date('M d, Y', strtotime($purchase['purchase_date'])); ?></div>
            </div>
        </div>

        <div class="doc-parties">
            <div>
                <div class="doc-party-label">Supplier</div>
                <div class="doc-party-name"><?php echo sanitize($supplier['name'] ?? 'Removed supplier'); ?></div>
                <div class="doc-party-meta">
                    <?php if ($supplier): ?>
                        <?php echo $supplier['company'] ? sanitize($supplier['company']) . '<br>' : ''; ?>
                        <?php echo $supplier['phone'] ? sanitize($supplier['phone']) : ''; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <div class="doc-party-label">Goods</div>
                <div style="margin-top:4px;"><?php echo renderStatusBadge($purchase['status']); ?></div>
                <div class="doc-party-meta" style="margin-top:6px;">
                    Tax rate: <?php echo number_format((float)$purchase['tax_rate'], 2); ?>%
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
                        <th class="num">Unit Cost</th>
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="6">This order has no line items.</td></tr>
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
                                <td class="num"><?php echo formatCurrency($item['unit_cost']); ?></td>
                                <td class="num"><?php echo formatCurrency($item['total_cost']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="doc-totals">
            <div><span>Subtotal</span><span><?php echo formatCurrency($total - $taxAmount); ?></span></div>
            <div><span>Tax (<?php echo number_format((float)$purchase['tax_rate'], 2); ?>%)</span><span><?php echo formatCurrency($taxAmount); ?></span></div>
            <div class="strong"><span>Order Total</span><span><?php echo formatCurrency($total); ?></span></div>
            <div><span>Paid</span><span><?php echo formatCurrency($paid); ?></span></div>
            <div><span>Returned to supplier</span><span><?php echo formatCurrency($credited); ?></span></div>
            <div class="strong <?php echo $balance > 0 && $isReceived ? 'neg' : 'pos'; ?>"><span>Balance Due</span><span><?php echo formatCurrency($balance); ?></span></div>
        </div>
    </div>

    <div class="doc-side">
        <div class="card no-print">
            <h3 class="card-heading">Next Step</h3>
            <?php if ($isPending): ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0;">The goods did not arrive yet. Receiving adds the stock and records the supplier bill.</p>
                <form action="purchases_view.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="purchase_id" value="<?php echo $purchaseId; ?>">
                    <input type="hidden" name="action" value="receive">
                    <button type="submit" class="btn btn-primary" style="width:100%;">Receive Goods</button>
                </form>
                <form action="purchases_view.php" method="POST" style="margin-top:6px;">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="purchase_id" value="<?php echo $purchaseId; ?>">
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="btn btn-danger" style="width:100%;">Cancel Order</button>
                </form>
            <?php elseif ($isReceived && $balance > 0.004): ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0;">The goods are in stock and the bill is open. Pay the supplier below.</p>
            <?php elseif ($isReceived): ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0;">This order is received and fully paid.</p>
            <?php else: ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0;">This order was cancelled. It has no stock and no ledger effect.</p>
            <?php endif; ?>
        </div>

        <?php if ($isReceived && $balance > 0.004): ?>
            <div class="card no-print">
                <h3 class="card-heading">Pay Supplier</h3>
                <form action="purchases_view.php" method="POST" style="margin-top:8px;">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="purchase_id" value="<?php echo $purchaseId; ?>">
                    <input type="hidden" name="action" value="pay">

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
                    <button type="submit" class="btn btn-primary" style="width:100%;">Save Payment</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($returns): ?>
            <div class="card no-print">
                <h3 class="card-heading">Returns on this Order</h3>
                <div class="sum-list">
                    <?php foreach ($returns as $row): ?>
                        <div class="sum-row">
                            <span>
                                <?php echo sanitize($row['return_no']); ?>
                                <div class="muted" style="font-size:.72rem;"><?php echo date('M d, Y', strtotime($row['return_date'])); ?></div>
                            </span>
                            <span class="pos"><?php echo formatCurrency($row['total_amount']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($isReceived && !$payments && $credited <= 0.004): ?>
            <div class="card no-print">
                <h3 class="card-heading">Void Order</h3>
                <p class="muted" style="font-size:.78rem;margin:8px 0;">Use this for a wrong entry. The stock goes out and the books entry is removed.</p>
                <form action="purchases_view.php" method="POST" onsubmit="return confirm('Void this purchase order? Stock goes out and the books entry is removed.');">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="purchase_id" value="<?php echo $purchaseId; ?>">
                    <input type="hidden" name="action" value="void">
                    <div class="form-group">
                        <label class="form-label">Reason</label>
                        <input type="text" name="void_reason" class="form-control" placeholder="Wrong supplier, duplicate entry">
                    </div>
                    <button type="submit" class="btn btn-danger" style="width:100%;">Void Order</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="card no-print">
            <h3 class="card-heading">Payments on this Order</h3>
            <?php if (empty($payments)): ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0 0;">No supplier payment recorded yet.</p>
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
