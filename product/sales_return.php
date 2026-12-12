<?php
/**
 * Dizoora ERP - Sales returns
 *
 * Return goods from an invoice: stock comes back, the customer balance
 * drops and the books get a sales return entry.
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
$saleId = (int)($_GET['sale_id'] ?? $_POST['sale_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: sales_return.php');
        exit();
    }

    $quantities = [];
    foreach ((array)($_POST['quantities'] ?? []) as $itemId => $qty) {
        $quantities[(int)$itemId] = (int)$qty;
    }

    try {
        $result = sp_sales_return(
            $pdo,
            $businessId,
            $userId,
            (int)($_POST['sale_id'] ?? 0),
            finance_valid_date((string)($_POST['return_date'] ?? '')),
            trim((string)($_POST['reason'] ?? '')),
            $quantities,
            isset($_POST['restock'])
        );
        setFlash('success', 'Sales return ' . $result['return_no'] . ' posted for ' . formatCurrency($result['total']) . '.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: sales_return.php?sale_id=' . (int)($_POST['sale_id'] ?? 0));
    exit();
}

$stmt = $pdo->prepare("SELECT s.id, s.invoice_no, s.sale_date, s.total_amount, s.paid_amount, c.name AS customer_name
    FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
    WHERE s.business_id = ? AND s.voided_at IS NULL
    ORDER BY s.sale_date DESC, s.id DESC LIMIT 200");
$stmt->execute([$businessId]);
$invoices = $stmt->fetchAll();

$sale = null;
$items = [];
$credited = 0.0;
if ($saleId > 0) {
    $stmt = $pdo->prepare('SELECT s.*, c.name AS customer_name FROM sales s
        LEFT JOIN customers c ON c.id = s.customer_id
        WHERE s.id = ? AND s.business_id = ? AND s.voided_at IS NULL LIMIT 1');
    $stmt->execute([$saleId, $businessId]);
    $sale = $stmt->fetch() ?: null;

    if ($sale) {
        $stmt = $pdo->prepare('SELECT si.*, p.name AS product_name, p.sku, COALESCE(u.short_name, p.unit) AS unit_name
            FROM sale_items si
            JOIN products p ON p.id = si.product_id
            LEFT JOIN units u ON u.id = si.unit_id
            WHERE si.sale_id = ? ORDER BY si.id');
        $stmt->execute([$saleId]);
        foreach ($stmt->fetchAll() as $item) {
            $returned = sp_returned_sale_qty($pdo, (int)$item['id']);
            $item['returned'] = $returned;
            $item['returnable'] = (int)$item['quantity'] - $returned;
            $items[] = $item;
        }
        $credited = sp_sale_credited($pdo, $businessId, $saleId);
    }
}

$stmt = $pdo->prepare('SELECT r.*, s.invoice_no, c.name AS customer_name,
        (SELECT COUNT(*) FROM sales_return_items i WHERE i.return_id = r.id) AS line_count
    FROM sales_returns r
    LEFT JOIN sales s ON s.id = r.sale_id
    LEFT JOIN customers c ON c.id = (SELECT customer_id FROM sales WHERE id = r.sale_id)
    WHERE r.business_id = ? ORDER BY r.id DESC LIMIT 25');
$stmt->execute([$businessId]);
$recent = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-rose">

<?php sp_nav('sales', 'returns'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Sales Returns</h1>
        <p class="page-subtitle">Take goods back, reduce the customer balance and keep the stock ledger true</p>
    </div>
    <div class="btn-row">
        <a href="sales.php" class="btn btn-secondary">&larr; Back to Sales</a>
    </div>
</div>

<div class="doc-layout">
    <div class="card">
        <h3 class="card-heading" style="margin-bottom:10px;">Return Items</h3>

        <form action="sales_return.php" method="GET" style="margin-bottom:12px;">
            <div class="form-group" style="margin:0;">
                <label class="form-label">Invoice *</label>
                <select name="sale_id" class="form-control" onchange="this.form.submit()">
                    <option value="">Select invoice</option>
                    <?php foreach ($invoices as $inv): ?>
                        <option value="<?php echo (int)$inv['id']; ?>" <?php echo (int)$inv['id'] === $saleId ? 'selected' : ''; ?>>
                            <?php echo sanitize($inv['invoice_no'] . ' — ' . ($inv['customer_name'] ?? 'Walk-in Client') . ' — ' . formatCurrency($inv['total_amount'])); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <?php if (!$sale): ?>
            <p class="muted" style="font-size:.82rem;margin:0;">Choose an invoice to see the items that can come back.</p>
        <?php else: ?>
            <div class="sum-list" style="margin-bottom:10px;">
                <div class="sum-row"><span>Invoice total</span><span><?php echo formatCurrency($sale['total_amount']); ?></span></div>
                <div class="sum-row"><span>Already credited</span><span><?php echo formatCurrency($credited); ?></span></div>
                <div class="sum-row"><span>Paid by customer</span><span><?php echo formatCurrency($sale['paid_amount']); ?></span></div>
            </div>

            <form action="sales_return.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="sale_id" value="<?php echo $saleId; ?>">

                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th class="num">Sold</th>
                                <th class="num">Returned</th>
                                <th class="num">Unit Price</th>
                                <th class="num">Return Qty</th>
                                <th class="num">Line Credit</th>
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
                                    <td class="num"><?php echo formatCurrency($item['unit_price']); ?></td>
                                    <td class="num">
                                        <?php if ($item['returnable'] > 0): ?>
                                            <input type="number" name="quantities[<?php echo (int)$item['id']; ?>]" class="form-control" min="0" max="<?php echo (int)$item['returnable']; ?>" value="0" style="width:90px;margin-left:auto;text-align:right;">
                                        <?php else: ?>
                                            <span class="muted">Fully returned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num"><?php echo formatCurrency($item['unit_price']); ?> × qty</td>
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
                        <input type="text" name="reason" class="form-control" placeholder="Damaged, wrong item, customer change">
                    </div>
                </div>

                <label class="form-label" style="display:flex;align-items:center;gap:8px;text-transform:none;letter-spacing:0;font-size:.82rem;">
                    <input type="checkbox" name="restock" value="1" checked>
                    Put the goods back in stock and reverse the cost of goods sold
                </label>

                <div class="btn-row" style="justify-content:flex-end;margin-top:10px;">
                    <button type="submit" class="btn btn-primary">Post Sales Return</button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <div class="doc-side">
        <div class="card">
            <h3 class="card-heading">Recent Returns</h3>
            <?php if (empty($recent)): ?>
                <p class="muted" style="font-size:.82rem;margin:8px 0 0;">No sales return yet.</p>
            <?php else: ?>
                <div class="sum-list">
                    <?php foreach ($recent as $row): ?>
                        <div class="sum-row">
                            <span>
                                <?php echo sanitize($row['return_no']); ?>
                                <div class="muted" style="font-size:.72rem;">
                                    <?php echo $row['invoice_no'] ? sanitize($row['invoice_no']) . ' · ' : ''; ?>
                                    <?php echo date('M d, Y', strtotime($row['return_date'])); ?> ·
                                    <?php echo (int)$row['line_count']; ?> line(s)
                                </div>
                            </span>
                            <span class="neg"><?php echo formatCurrency($row['total_amount']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h3 class="card-heading">What Happens</h3>
            <div class="muted" style="font-size:.78rem;line-height:1.7;margin-top:8px;">
                <div>· Stock goes back when restock is ticked.</div>
                <div>· The customer balance drops by the credit.</div>
                <div>· Tax on the returned lines is reversed.</div>
                <div>· The books show a sales return entry.</div>
            </div>
        </div>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
