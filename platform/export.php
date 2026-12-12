<?php
/**
 * Dizoora ERP - CSV export
 *
 * Downloads business data as CSV, ready for Excel.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';

$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));
$dataset = (string)($_GET['dataset'] ?? 'products');

$fromDate = ($from !== '' && strtotime($from)) ? date('Y-m-d', strtotime($from)) : null;
$toDate = ($to !== '' && strtotime($to)) ? date('Y-m-d', strtotime($to)) : null;

$product = $businessType === 'product';

$datasets = [
    'products' => [
        'label' => 'Products',
        'available' => $product,
        'headers' => ['SKU', 'Name', 'Category', 'Unit', 'Cost price', 'Selling price', 'Stock', 'Min level'],
        'run' => static function (PDO $pdo, int $bid, ?string $from, ?string $to): array {
            $stmt = $pdo->prepare('SELECT p.sku, p.name, c.name AS category, p.unit, p.cost_price, p.selling_price, p.stock_quantity, p.min_stock_level
                FROM products p LEFT JOIN categories c ON c.id = p.category_id
                WHERE p.business_id = ? ORDER BY p.name');
            $stmt->execute([$bid]);
            return $stmt->fetchAll(PDO::FETCH_NUM);
        },
    ],
    'customers' => [
        'label' => 'Customers',
        'available' => true,
        'headers' => ['Name', 'Email', 'Phone', 'Address'],
        'run' => static function (PDO $pdo, int $bid, ?string $from, ?string $to): array {
            if (platform_column_exists($pdo, 'customers', 'business_id')) {
                $stmt = $pdo->prepare('SELECT name, email, phone, address FROM customers WHERE business_id = ? ORDER BY name');
                $stmt->execute([$bid]);
            } else {
                $stmt = $pdo->query('SELECT name, email, phone, address FROM customers ORDER BY name');
            }
            return $stmt->fetchAll(PDO::FETCH_NUM);
        },
    ],
    'suppliers' => [
        'label' => 'Suppliers',
        'available' => $product,
        'headers' => ['Name', 'Company', 'Email', 'Phone', 'Address'],
        'run' => static function (PDO $pdo, int $bid, ?string $from, ?string $to): array {
            $stmt = $pdo->prepare('SELECT name, company, email, phone, address FROM suppliers WHERE business_id = ? ORDER BY name');
            $stmt->execute([$bid]);
            return $stmt->fetchAll(PDO::FETCH_NUM);
        },
    ],
    'sales' => [
        'label' => 'Sales invoices',
        'available' => $product,
        'headers' => ['Invoice', 'Date', 'Customer', 'Subtotal', 'Tax', 'Total', 'Received', 'Balance', 'Status'],
        'run' => static function (PDO $pdo, int $bid, ?string $from, ?string $to): array {
            $sql = 'SELECT s.invoice_no, s.sale_date, c.name, (s.total_amount - s.tax_amount), s.tax_amount,
                    s.total_amount, s.paid_amount, (s.total_amount - s.paid_amount), s.payment_status
                FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
                WHERE s.business_id = ?';
            $params = [$bid];
            if ($from) { $sql .= ' AND s.sale_date >= ?'; $params[] = $from; }
            if ($to) { $sql .= ' AND s.sale_date <= ?'; $params[] = $to; }
            $sql .= ' ORDER BY s.sale_date, s.id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_NUM);
        },
    ],
    'sale_items' => [
        'label' => 'Sales lines',
        'available' => $product,
        'headers' => ['Invoice', 'Date', 'SKU', 'Product', 'Quantity', 'Unit price', 'Subtotal'],
        'run' => static function (PDO $pdo, int $bid, ?string $from, ?string $to): array {
            $sql = 'SELECT s.invoice_no, s.sale_date, p.sku, p.name, si.quantity, si.unit_price, si.subtotal
                FROM sale_items si
                JOIN sales s ON s.id = si.sale_id
                JOIN products p ON p.id = si.product_id
                WHERE s.business_id = ?';
            $params = [$bid];
            if ($from) { $sql .= ' AND s.sale_date >= ?'; $params[] = $from; }
            if ($to) { $sql .= ' AND s.sale_date <= ?'; $params[] = $to; }
            $sql .= ' ORDER BY s.sale_date, s.id, si.id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_NUM);
        },
    ],
    'purchases' => [
        'label' => 'Purchase orders',
        'available' => $product,
        'headers' => ['Reference', 'Date', 'Supplier', 'Subtotal', 'Tax', 'Total', 'Paid', 'Balance', 'Status'],
        'run' => static function (PDO $pdo, int $bid, ?string $from, ?string $to): array {
            $sql = 'SELECT p.reference_no, p.purchase_date, s.name, (p.total_amount - p.tax_amount), p.tax_amount,
                    p.total_amount, p.paid_amount, (p.total_amount - p.paid_amount), p.status
                FROM purchases p JOIN suppliers s ON s.id = p.supplier_id
                WHERE p.business_id = ?';
            $params = [$bid];
            if ($from) { $sql .= ' AND p.purchase_date >= ?'; $params[] = $from; }
            if ($to) { $sql .= ' AND p.purchase_date <= ?'; $params[] = $to; }
            $sql .= ' ORDER BY p.purchase_date, p.id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_NUM);
        },
    ],
    'stock' => [
        'label' => 'Stock on hand',
        'available' => $product,
        'headers' => ['SKU', 'Product', 'Unit', 'On hand', 'Min level', 'Unit cost', 'Stock value'],
        'run' => static function (PDO $pdo, int $bid, ?string $from, ?string $to): array {
            $stmt = $pdo->prepare('SELECT sku, name, unit, stock_quantity, min_stock_level, cost_price,
                    (GREATEST(stock_quantity, 0) * cost_price)
                FROM products WHERE business_id = ? ORDER BY name');
            $stmt->execute([$bid]);
            return $stmt->fetchAll(PDO::FETCH_NUM);
        },
    ],
    'payments' => [
        'label' => 'Payments',
        'available' => true,
        'headers' => ['Payment', 'Date', 'Direction', 'Party', 'Amount', 'Method', 'Reference', 'Document'],
        'run' => static function (PDO $pdo, int $bid, ?string $from, ?string $to): array {
            $hasSuppliers = platform_table_exists($pdo, 'suppliers');
            $sql = "SELECT p.payment_no, p.payment_date, p.direction,"
                . ($hasSuppliers
                    ? " COALESCE(c.name, s.name, 'Removed party')"
                    : " COALESCE(c.name, 'Removed party')")
                . ", p.amount, p.method, p.reference, p.doc_ref
                FROM finance_payments p
                LEFT JOIN customers c ON p.party_type = 'customer' AND c.id = p.party_id"
                . ($hasSuppliers ? "\n                LEFT JOIN suppliers s ON p.party_type = 'supplier' AND s.id = p.party_id" : '')
                . "\n                WHERE p.business_id = ?";
            $params = [$bid];
            if ($from) { $sql .= ' AND p.payment_date >= ?'; $params[] = $from; }
            if ($to) { $sql .= ' AND p.payment_date <= ?'; $params[] = $to; }
            $sql .= ' ORDER BY p.payment_date, p.id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_NUM);
        },
    ],
    'expenses' => [
        'label' => 'Expenses',
        'available' => true,
        'headers' => ['Date', 'Title', 'Category', 'Amount'],
        'run' => static function (PDO $pdo, int $bid, ?string $from, ?string $to): array {
            $sql = 'SELECT expense_date, title, category, amount FROM expenses WHERE (business_id = ? OR business_id IS NULL)';
            $params = [$bid];
            if ($from) { $sql .= ' AND expense_date >= ?'; $params[] = $from; }
            if ($to) { $sql .= ' AND expense_date <= ?'; $params[] = $to; }
            $sql .= ' ORDER BY expense_date, id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_NUM);
        },
    ],
];
if ($businessType !== 'product' && platform_table_exists($pdo, 'expenses')) {
    // The service database has an expenses table too; the query is the same.
}

if (($_GET['download'] ?? '') === '1' && isset($datasets[$dataset]) && $datasets[$dataset]['available']) {
    $rows = ($datasets[$dataset]['run'])($pdo, $businessId, $fromDate, $toDate);
    $filename = $dataset . '-' . date('Ymd-His') . '.csv';
    platform_csv_download($filename, $datasets[$dataset]['headers'], $rows);
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-cyan">

<?php platform_nav('export'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Export Data</h1>
        <p class="page-subtitle">Download sales, purchases, stock and contacts as CSV for Excel</p>
    </div>
</div>

<div class="doc-layout">
    <div class="card">
        <h3 class="card-heading" style="margin-bottom:10px;">New Export</h3>
        <form action="export.php" method="GET">
            <input type="hidden" name="download" value="1">

            <div class="form-group">
                <label class="form-label">Data set *</label>
                <select name="dataset" class="form-control" required>
                    <?php foreach ($datasets as $key => $info): ?>
                        <?php if (!$info['available']) { continue; } ?>
                        <option value="<?php echo $key; ?>" <?php echo $dataset === $key ? 'selected' : ''; ?>><?php echo sanitize($info['label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label class="form-label">From</label>
                    <input type="date" name="from" class="form-control" value="<?php echo sanitize($from); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">To</label>
                    <input type="date" name="to" class="form-control" value="<?php echo sanitize($to); ?>">
                </div>
            </div>

            <div class="muted" style="font-size:.78rem;margin-bottom:10px;">The date range applies to invoices, purchase orders, payments and expenses. Leave it empty for all dates.</div>

            <button type="submit" class="btn btn-primary">Download CSV</button>
        </form>
    </div>

    <div class="doc-side">
        <div class="card">
            <h3 class="card-heading">Available Files</h3>
            <div class="sum-list">
                <?php foreach ($datasets as $info): ?>
                    <?php if (!$info['available']) { continue; } ?>
                    <div class="sum-row"><span><?php echo sanitize($info['label']); ?></span><span><?php echo count($info['headers']); ?> columns</span></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
