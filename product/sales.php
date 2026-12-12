<?php
/**
 * Dizoora ERP - Sales invoices
 *
 * Flow: create invoice -> stock out and revenue posted -> record receipts
 * in sales_view.php until the invoice is paid.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$businessId = (int)$businessId;

require_once __DIR__ . '/module_helper.php';
finance_settings($pdo, $businessId);
sp_ensure_schema($pdo);

$q            = trim((string)($_GET['q'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');
$from         = trim((string)($_GET['from'] ?? ''));
$to           = trim((string)($_GET['to'] ?? ''));

$where  = ['s.business_id = ?', 's.voided_at IS NULL'];
$params = [$businessId];

if ($q !== '') {
    $where[]  = '(s.invoice_no LIKE ? OR c.name LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if (in_array($statusFilter, ['Paid', 'Partial', 'Pending'], true)) {
    $where[]  = 's.payment_status = ?';
    $params[] = $statusFilter;
}
if ($from !== '' && strtotime($from)) {
    $where[]  = 's.sale_date >= ?';
    $params[] = date('Y-m-d', strtotime($from));
}
if ($to !== '' && strtotime($to)) {
    $where[]  = 's.sale_date <= ?';
    $params[] = date('Y-m-d', strtotime($to));
}

$sql = "SELECT s.*, c.name AS customer_name,
            (SELECT COUNT(*) FROM sale_items WHERE sale_id = s.id) AS item_count,
            (SELECT COALESCE(SUM(r.total_amount), 0) FROM sales_returns r WHERE r.business_id = s.business_id AND r.sale_id = s.id) AS credited
        FROM sales s
        LEFT JOIN customers c ON c.id = s.customer_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY s.sale_date DESC, s.id DESC
        LIMIT 200";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();

$salesCount   = 0;
$salesRevenue = 0.0;
$salesPaid    = 0.0;
$salesCredited = 0.0;
foreach ($sales as $sale) {
    $salesCount++;
    $salesRevenue += (float)$sale['total_amount'];
    $salesPaid    += (float)$sale['paid_amount'];
    $salesCredited += (float)$sale['credited'];
}
$salesOutstanding = $salesRevenue - $salesPaid - $salesCredited;
$salesOpen = $salesCount;
$paidCount = 0;
foreach ($sales as $sale) {
    if ($sale['payment_status'] === 'Paid') {
        $paidCount++;
    }
}

$hasFilter = $q !== '' || $statusFilter !== '' || $from !== '' || $to !== '';

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-cyan">

<?php sp_nav('sales', 'list'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Sales Invoices</h1>
        <p class="page-subtitle">Issue invoices, follow the money received and keep the ledger in step</p>
    </div>
    <div class="btn-row">
        <a href="sales_return.php" class="btn btn-secondary">Returns</a>
        <a href="../finance/payments.php" class="btn btn-secondary">Receipts</a>
        <a href="sales_create.php" class="btn btn-primary">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            New Sale Invoice
        </a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Invoices</div>
            <div class="stat-value"><?php echo number_format($salesCount); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Sales Value</div>
            <div class="stat-value"><?php echo formatCurrency($salesRevenue); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
    <div class="stat-card c-teal">
        <div>
            <div class="stat-title">Received</div>
            <div class="stat-value"><?php echo formatCurrency($salesPaid); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Outstanding</div>
            <div class="stat-value"><?php echo formatCurrency($salesOutstanding); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="card-toolbar">
        <h3 class="card-heading">Invoice Register</h3>
        <span class="badge badge-info"><?php echo number_format($paidCount); ?> of <?php echo number_format($salesOpen); ?> paid</span>
    </div>

    <form action="sales.php" method="GET" class="mod-filter">
        <div class="form-group">
            <label class="form-label">Search</label>
            <input type="text" name="q" class="form-control" placeholder="Invoice or customer" value="<?php echo sanitize($q); ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Payment</label>
            <select name="status" class="form-control">
                <option value="">All</option>
                <?php foreach (['Paid', 'Partial', 'Pending'] as $option): ?>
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
            <a href="sales.php" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Invoice #</th>
                    <th>Customer</th>
                    <th>Date</th>
                    <th>Items</th>
                    <th class="num">Total</th>
                    <th class="num">Received</th>
                    <th class="num">Balance</th>
                    <th>Payment</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales)): ?>
                    <tr>
                        <td colspan="9">
                            <?php echo $hasFilter ? 'No invoice matches this filter.' : 'No sales recorded yet. Create your first sale invoice.'; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales as $s): ?>
                        <?php
                        $total = (float)$s['total_amount'];
                        $paid = (float)$s['paid_amount'];
                        $balance = round($total - $paid - (float)$s['credited'], 2);
                        ?>
                        <tr>
                            <td><code><?php echo sanitize($s['invoice_no']); ?></code></td>
                            <td><strong><?php echo sanitize($s['customer_name'] ?? 'Walk-in Client'); ?></strong></td>
                            <td><?php echo date('M d, Y', strtotime($s['sale_date'])); ?></td>
                            <td><span class="badge badge-info"><?php echo (int)$s['item_count']; ?> Items</span></td>
                            <td class="num"><?php echo formatCurrency($total); ?></td>
                            <td class="num <?php echo $paid > 0 ? 'pos' : 'muted'; ?>"><?php echo formatCurrency($paid); ?></td>
                            <td class="num <?php echo $balance > 0 ? 'neg' : 'pos'; ?>"><strong><?php echo formatCurrency($balance); ?></strong></td>
                            <td><?php echo renderStatusBadge($s['payment_status']); ?></td>
                            <td style="text-align: right;">
                                <a href="sales_view.php?id=<?php echo (int)$s['id']; ?>" class="btn btn-secondary btn-sm">View</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="4">Total (<?php echo number_format($salesCount); ?> invoices)</td>
                        <td class="num"><?php echo formatCurrency($salesRevenue); ?></td>
                        <td class="num"><?php echo formatCurrency($salesPaid); ?></td>
                        <td class="num"><?php echo formatCurrency($salesOutstanding); ?></td>
                        <td colspan="2"></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="fin-note" style="margin-top:10px;padding:9px 12px;font-size:.8rem;color:#334155;background:#F8FAFC;border:1px solid var(--line);border-left:3px solid var(--accent);border-radius:6px;">
    A sale invoice removes the stock, records revenue and opens a receivable. Record the receipt on the invoice page to settle it.
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
