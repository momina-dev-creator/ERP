<?php
/**
 * Dizoora ERP - Purchase orders
 *
 * Flow: create order (pending) -> receive goods (stock in, bill posted)
 * -> pay the supplier from purchases_view.php.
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: purchases.php');
        exit();
    }

    try {
        $refNo = sp_receive_purchase($pdo, $businessId, (int)($_POST['purchase_id'] ?? 0), $userId);
        setFlash('success', 'Purchase order ' . $refNo . ' received. Stock and the supplier bill are updated.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: purchases.php');
    exit();
}

$q            = trim((string)($_GET['q'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');
$from         = trim((string)($_GET['from'] ?? ''));
$to           = trim((string)($_GET['to'] ?? ''));

$where  = ['p.business_id = ?'];
$params = [$businessId];

if ($q !== '') {
    $where[]  = '(p.reference_no LIKE ? OR s.name LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if (in_array($statusFilter, ['Pending', 'Received', 'Cancelled'], true)) {
    $where[]  = 'p.status = ?';
    $params[] = $statusFilter;
}
if ($from !== '' && strtotime($from)) {
    $where[]  = 'p.purchase_date >= ?';
    $params[] = date('Y-m-d', strtotime($from));
}
if ($to !== '' && strtotime($to)) {
    $where[]  = 'p.purchase_date <= ?';
    $params[] = date('Y-m-d', strtotime($to));
}

$sql = "SELECT p.*, s.name AS supplier_name,
            (SELECT COUNT(*) FROM purchase_items WHERE purchase_id = p.id) AS item_count,
            (SELECT COALESCE(SUM(r.total_amount), 0) FROM purchase_returns r WHERE r.business_id = p.business_id AND r.purchase_id = p.id) AS credited
        FROM purchases p
        JOIN suppliers s ON s.id = p.supplier_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY p.purchase_date DESC, p.id DESC
        LIMIT 200";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$purchases = $stmt->fetchAll();

$poCount = 0;
$poSpend = 0.0;
$poPaid = 0.0;
$poPending = 0;
$poReceived = 0;
$poOutstanding = 0.0;
foreach ($purchases as $p) {
    $poCount++;
    if ($p['status'] === 'Cancelled') {
        continue;
    }
    $poSpend += (float)$p['total_amount'];
    $poPaid += (float)$p['paid_amount'];
    if ($p['status'] === 'Pending') {
        $poPending++;
    } else {
        $poReceived++;
        $poOutstanding += (float)$p['total_amount'] - (float)$p['paid_amount'] - (float)$p['credited'];
    }
}

$hasFilter = $q !== '' || $statusFilter !== '' || $from !== '' || $to !== '';

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-violet">

<?php sp_nav('purchases', 'list'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Purchase Orders</h1>
        <p class="page-subtitle">Order stock from suppliers, receive the goods and settle the bill</p>
    </div>
    <div class="btn-row">
        <a href="purchases_return.php" class="btn btn-secondary">Returns</a>
        <a href="../finance/payments.php" class="btn btn-secondary">Supplier Payments</a>
        <a href="purchases_create.php" class="btn btn-primary">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Create Purchase Order
        </a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Purchase Orders</div>
            <div class="stat-value"><?php echo number_format($poCount); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        </div>
    </div>
    <div class="stat-card c-teal">
        <div>
            <div class="stat-title">Procurement Spend</div>
            <div class="stat-value"><?php echo formatCurrency($poSpend); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Pending Receipt</div>
            <div class="stat-value"><?php echo number_format($poPending); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
    </div>
    <div class="stat-card c-rose">
        <div>
            <div class="stat-title">Outstanding to Suppliers</div>
            <div class="stat-value"><?php echo formatCurrency($poOutstanding); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="card-toolbar">
        <h3 class="card-heading">Order Register</h3>
        <span class="badge badge-info"><?php echo number_format($poReceived); ?> received · <?php echo number_format($poPending); ?> pending</span>
    </div>

    <form action="purchases.php" method="GET" class="mod-filter">
        <div class="form-group">
            <label class="form-label">Search</label>
            <input type="text" name="q" class="form-control" placeholder="Order or supplier" value="<?php echo sanitize($q); ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Status</label>
            <select name="status" class="form-control">
                <option value="">All</option>
                <?php foreach (['Pending', 'Received', 'Cancelled'] as $option): ?>
                    <option value="<?php echo $option; ?>" <?php echo $statusFilter === $option ? 'selected' : ''; ?>><?php echo $option; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">From</label>
            <input type="date" name="from" class="form-control" value="<?php echo sanitize($from); ?>">
        </div>
        <div class="form-group">
            <label class="form-label">To</label>
            <input type="date" name="to" class="form-control" value="<?php echo sanitize($to); ?>">
        </div>
        <button type="submit" class="btn btn-primary">Filter</button>
        <?php if ($hasFilter): ?>
            <a href="purchases.php" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Reference #</th>
                    <th>Supplier</th>
                    <th>Date</th>
                    <th>Items</th>
                    <th class="num">Total</th>
                    <th class="num">Paid</th>
                    <th class="num">Balance</th>
                    <th>Goods</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($purchases)): ?>
                    <tr>
                        <td colspan="9">
                            <?php echo $hasFilter ? 'No purchase order matches this filter.' : 'No purchase orders yet. Create your first order.'; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($purchases as $p): ?>
                        <?php
                        $total = (float)$p['total_amount'];
                        $paid = (float)$p['paid_amount'];
                        $balance = round($total - $paid - (float)$p['credited'], 2);
                        $cancelled = $p['status'] === 'Cancelled';
                        ?>
                        <tr>
                            <td><code><?php echo sanitize($p['reference_no']); ?></code></td>
                            <td><strong><?php echo sanitize($p['supplier_name']); ?></strong></td>
                            <td><?php echo date('M d, Y', strtotime($p['purchase_date'])); ?></td>
                            <td><span class="badge badge-info"><?php echo (int)$p['item_count']; ?> SKUs</span></td>
                            <td class="num"><?php echo formatCurrency($total); ?></td>
                            <td class="num <?php echo $paid > 0 ? 'pos' : 'muted'; ?>"><?php echo formatCurrency($paid); ?></td>
                            <td class="num <?php echo (!$cancelled && $balance > 0) ? 'neg' : 'muted'; ?>">
                                <strong><?php echo $cancelled ? '—' : formatCurrency($balance); ?></strong>
                            </td>
                            <td><?php echo renderStatusBadge($p['status']); ?></td>
                            <td style="text-align: right;">
                                <div class="btn-row" style="justify-content: flex-end;">
                                    <a href="purchases_view.php?id=<?php echo (int)$p['id']; ?>" class="btn btn-secondary btn-sm">View</a>
                                    <?php if ($p['status'] === 'Pending'): ?>
                                        <form action="purchases.php" method="POST" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                            <input type="hidden" name="purchase_id" value="<?php echo (int)$p['id']; ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Receive</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="4">Total (<?php echo number_format($poCount); ?> orders)</td>
                        <td class="num"><?php echo formatCurrency($poSpend); ?></td>
                        <td class="num"><?php echo formatCurrency($poPaid); ?></td>
                        <td class="num"><?php echo formatCurrency($poOutstanding); ?></td>
                        <td colspan="2"></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="fin-note" style="margin-top:10px;padding:9px 12px;font-size:.8rem;color:#334155;background:#F8FAFC;border:1px solid var(--line);border-left:3px solid var(--accent);border-radius:6px;">
    A pending order is a draft: no stock and no supplier bill yet. Press Receive to add the stock and post the bill. Then pay the supplier from the order page.
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
