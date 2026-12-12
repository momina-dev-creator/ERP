<?php
/**
 * Dizoora ERP - Purchase returns
 *
 * Send goods back to a supplier: stock goes out, the supplier balance
 * drops and the books get a purchase return entry.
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

$csrfToken = generateCSRFToken();
$purchaseId = (int)($_GET['purchase_id'] ?? $_POST['purchase_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: purchases_return.php');
        exit();
    }

    $quantities = [];
    foreach ((array)($_POST['quantities'] ?? []) as $itemId => $qty) {
        $quantities[(int)$itemId] = (int)$qty;
    }

    try {
        $result = sp_purchase_return(
            $pdo,
            $businessId,
            $userId,
            (int)($_POST['purchase_id'] ?? 0),
            finance_valid_date((string)($_POST['return_date'] ?? '')),
            trim((string)($_POST['reason'] ?? '')),
            $quantities
        );
        setFlash('success', 'Purchase return ' . $result['return_no'] . ' posted for ' . formatCurrency($result['total']) . '.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: purchases_return.php?purchase_id=' . (int)($_POST['purchase_id'] ?? 0));
    exit();
}

$stmt = $pdo->prepare("SELECT p.id, p.reference_no, p.purchase_date, p.total_amount, p.paid_amount, s.name AS supplier_name
    FROM purchases p JOIN suppliers s ON s.id = p.supplier_id
    WHERE p.business_id = ? AND p.status = 'Received'
    ORDER BY p.purchase_date DESC, p.id DESC LIMIT 200");
$stmt->execute([$businessId]);
$orders = $stmt->fetchAll();

$purchase = null;
$items = [];
$credited = 0.0;
if ($purchaseId > 0) {
    $stmt = $pdo->prepare("SELECT p.*, s.name AS supplier_name FROM purchases p JOIN suppliers s ON s.id = p.supplier_id
        WHERE p.id = ? AND p.business_id = ? AND p.status = 'Received' LIMIT 1");
    $stmt->execute([$purchaseId, $businessId]);
    $purchase = $stmt->fetch() ?: null;

    if ($purchase) {
        $stmt = $pdo->prepare('SELECT pi.*, p.name AS product_name, p.sku, p.stock_quantity, COALESCE(u.short_name, p.unit) AS unit_name
            FROM purchase_items pi
            JOIN products p ON p.id = pi.product_id
            LEFT JOIN units u ON u.id = pi.unit_id
            WHERE pi.purchase_id = ? ORDER BY pi.id');
        $stmt->execute([$purchaseId]);
        foreach ($stmt->fetchAll() as $item) {
            $returned = sp_returned_purchase_qty($pdo, (int)$item['id']);
            $item['returned'] = $returned;
            $item['returnable'] = (int)$item['quantity'] - $returned;
            $items[] = $item;
        }
        $credited = sp_purchase_credited($pdo, $businessId, $purchaseId);
    }
}

$stmt = $pdo->prepare('SELECT r.*, p.reference_no
    FROM purchase_returns r
    LEFT JOIN purchases p ON p.id = r.purchase_id
    WHERE r.business_id = ? ORDER BY r.id DESC LIMIT 25');
$stmt->execute([$businessId]);
$recent = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-amber">

<?php sp_nav('purchases', 'returns'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Purchase Returns</h1>
        <p class="page-subtitle">Send goods back to a supplier and reduce what you owe</p>
    </div>
    <div class="btn-row">
        <a href="purchases.php" class="btn btn-secondary">&larr; Back to Purchases</a>
    </div>
</div>

<div class="doc-layout">
    <div class="card">
        <h3 class="card-heading" style="margin-bottom:10px;">Return Items</h3>

        <form action="purchases_return.php" method="GET" style="margin-bottom:12px;">
            <div class="form-group" style="margin:0;">
                <label class="form-label">Received purchase order *</label>
                <select name="purchase_id" class="form-control" onchange="this.form.submit()">
                    <option value="">Select order</option>
                    <?php foreach ($orders as $order): ?>
                        <option value="<?php echo (int)$order['id']; ?>" <?php echo (int)$order['id'] === $purchaseId ? 'selected' : ''; ?>>
                            <?php echo sanitize($order['reference_no'] . ' — ' . $order['supplier_name'] . ' — ' . formatCurrency($order['total_amount'])); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <?php if (!$purchase): ?>
            <p class="muted" style="font-size:.82rem;margin:0;">Choose a received order to see the items that can go back.</p>
        <?php else: ?>
            <div class="sum-list" style="margin-bottom:10px;">
                <div class="sum-row"><span>Order total</span><span><?php echo formatCurrency($purchase['total_amount']); ?></span></div>
                <div class="sum-row"><span>Already returned</span><span><?php echo formatCurrency($credited); ?></span></div>
                <div class="sum-row"><span>Paid to supplier</span><span><?php echo formatCurrency($purchase['paid_amount']); ?></span></div>
            </div>

            <form action="purchases_return.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="purchase_id" value="<?php echo $purchaseId; ?>">

                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th class="num">Received</th>
                                <th class="num">Returned</th>
                                <th class="num">On Hand</th>
                                <th class="num">Unit Cost</th>
                                <th class="num">Return Qty</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $item): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo sanitize($item['product_name']); ?></strong>
                                        <div class="muted" style="font-size:.72rem;"><?php echo sanitize($item['sku']); ?> · <?php echo sanitize($item['unit_name'] ?? 'pcs'); ?></div>
                                    </td>
                                    <td class="num"><?php echo (int)$item['quantity']; ?></td>
                                    <td class="num"><?php echo (int)$item['returned']; ?></td>
                                    <td class="num"><?php echo (int)$item['stock_quantity']; ?></td>
                                    <td class="num"><?php echo formatCurrency($item['unit_cost']); ?></td>
                                    <td class="num">
                                        <?php if ($item['returnable'] > 0): ?>
                                            <input type="number" name="quantities[<?php echo (int)$item['id']; ?>]" class="form-control" min="0" max="<?php echo (int)$item['returnable']; ?>" value="0" style="width:90px;margin-left:auto;text-align:right;">
                                        <?php else: ?>
                                            <span class="muted">Fully returned</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="form-grid-2" style="margin-top:10px;">
                    <div class="form-group">
                        <label class="form-label">Return date *</label>
                        <input type="date" name="return_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Reason</label>
                        <input type="text" name="reason" class="form-control" placeholder="Damaged, wrong goods, over delivery">
                    </div>
                </div>

                <div class="btn-row" style="justify-content:flex-end;margin-top:10px;">
                    <button type="submit" class="btn btn-primary">Post Purchase Return</button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <div class="doc-side">
        <div class="card">
            <h3 class="card-heading">Recent Returns</h3>
            <?php if (empty($recent)): ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0 0;">No purchase return yet.</p>
            <?php else: ?>
                <div class="sum-list">
                    <?php foreach ($recent as $row): ?>
                        <div class="sum-row">
                            <span>
                                <?php echo sanitize($row['return_no']); ?>
                                <div class="muted" style="font-size:.72rem;">
                                    <?php echo $row['reference_no'] ? sanitize($row['reference_no']) . ' · ' : ''; ?>
                                    <?php echo date('M d, Y', strtotime($row['return_date'])); ?>
                                </div>
                            </span>
                            <span class="pos"><?php echo formatCurrency($row['total_amount']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h3 class="card-heading">What Happens</h3>
            <div class="muted" style="font-size:.78rem;line-height:1.7;margin-top:8px;">
                <div>· Stock goes out and is logged.</div>
                <div>· What you owe the supplier drops.</div>
                <div>· Tax on the returned lines is reversed.</div>
                <div>· Stock must be on hand to send it back.</div>
            </div>
        </div>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
