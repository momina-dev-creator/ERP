<?php
/**
 * Dizoora ERP - One report with its own filters
 *
 * The report name, filters and table come from the report key. Every report
 * has a print view and an Excel export of the same result.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$businessId = (int)$businessId;
$businessName = $_SESSION['business_name'] ?? 'Business';
$userId = (int)($_SESSION['user_id'] ?? 0);

require_once __DIR__ . '/module_helper.php';
require_once __DIR__ . '/report_definitions.php';
require_once __DIR__ . '/../platform/platform_helper.php';
finance_settings($pdo, $businessId);
sp_ensure_schema($pdo);

$definitions = product_report_definitions();
$key = (string)($_GET['report'] ?? 'sales_summary');
if (!isset($definitions[$key])) {
    header('Location: reports.php');
    exit();
}
$definition = $definitions[$key];
$useFilter = static fn(string $name): bool => in_array($name, $definition['filters'], true);

$date = static fn($value, string $fallback): string => (strtotime((string)$value) ? date('Y-m-d', strtotime((string)$value)) : $fallback);
$from = $date($_GET['from'] ?? '', date('Y-m-01'));
$to = $date($_GET['to'] ?? '', date('Y-m-t'));
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$asOf = $date($_GET['as_of'] ?? '', date('Y-m-d'));

$customerId = (int)($_GET['customer_id'] ?? 0);
$supplierId = (int)($_GET['supplier_id'] ?? 0);
$categoryId = (int)($_GET['category_id'] ?? 0);
$status = (string)($_GET['status'] ?? '');
$age = (string)($_GET['age'] ?? '');
$direction = (string)($_GET['direction'] ?? '');
$stockStatus = (string)($_GET['stock_status'] ?? '');

$customers = $pdo->prepare('SELECT id, name FROM customers WHERE business_id = ? ORDER BY name');
$customers->execute([$businessId]);
$customers = $customers->fetchAll();

$suppliers = $pdo->prepare('SELECT id, name FROM suppliers WHERE business_id = ? ORDER BY name');
$suppliers->execute([$businessId]);
$suppliers = $suppliers->fetchAll();

$categories = $pdo->prepare('SELECT id, name FROM categories WHERE business_id = ? ORDER BY name');
$categories->execute([$businessId]);
$categories = $categories->fetchAll();

$columns = [];
$rows = [];
$totals = [];
$cards = [];
$filterText = '';

switch ($key) {
    case 'sales_summary':
        $stmt = $pdo->prepare('SELECT s.sale_date, COUNT(*) AS invoices,
                COALESCE(SUM(s.total_amount - s.tax_amount), 0) AS net,
                COALESCE(SUM(s.tax_amount), 0) AS tax,
                COALESCE(SUM(s.total_amount), 0) AS total,
                COALESCE(SUM(s.paid_amount), 0) AS paid,
                COALESCE((SELECT SUM(r.total_amount) FROM sales_returns r WHERE r.return_date = s.sale_date AND r.business_id = s.business_id), 0) AS credited
            FROM sales s
            WHERE s.business_id = ? AND s.voided_at IS NULL AND s.sale_date BETWEEN ? AND ?
            GROUP BY s.sale_date ORDER BY s.sale_date');
        $stmt->execute([$businessId, $from, $to]);
        $sum = ['invoices' => 0, 'net' => 0.0, 'tax' => 0.0, 'total' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
        foreach ($stmt->fetchAll() as $row) {
            $balance = (float)$row['total'] - (float)$row['paid'] - (float)$row['credited'];
            $rows[] = [date('d M Y', strtotime($row['sale_date'])), (int)$row['invoices'], (float)$row['net'], (float)$row['tax'], (float)$row['total'], (float)$row['paid'], $balance];
            $sum['invoices'] += (int)$row['invoices'];
            $sum['net'] += (float)$row['net'];
            $sum['tax'] += (float)$row['tax'];
            $sum['total'] += (float)$row['total'];
            $sum['paid'] += (float)$row['paid'];
            $sum['balance'] += $balance;
        }
        $columns = [
            ['label' => 'Date', 'type' => 'text'],
            ['label' => 'Invoices', 'type' => 'int'],
            ['label' => 'Net Sales', 'type' => 'money'],
            ['label' => 'Tax', 'type' => 'money'],
            ['label' => 'Total', 'type' => 'money'],
            ['label' => 'Received', 'type' => 'money'],
            ['label' => 'Balance', 'type' => 'money'],
        ];
        $totals = ['Total', $sum['invoices'], $sum['net'], $sum['tax'], $sum['total'], $sum['paid'], $sum['balance']];
        $cards = [
            ['Invoices', number_format($sum['invoices']), 'c-cyan'],
            ['Sales Total', formatCurrency($sum['total']), 'c-emerald'],
            ['Received', formatCurrency($sum['paid']), 'c-teal'],
            ['Balance', formatCurrency($sum['balance']), 'c-rose'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to));
        break;

    case 'sales_product':
        $sql = 'SELECT p.name, p.sku, SUM(si.quantity) AS qty, COALESCE(SUM(si.subtotal), 0) AS sales,
                COALESCE(SUM(si.quantity * p.cost_price), 0) AS cost
            FROM sale_items si
            JOIN sales s ON s.id = si.sale_id
            JOIN products p ON p.id = si.product_id
            WHERE s.business_id = ? AND s.voided_at IS NULL AND s.sale_date BETWEEN ? AND ?';
        $params = [$businessId, $from, $to];
        if ($categoryId > 0) {
            $sql .= ' AND p.category_id = ?';
            $params[] = $categoryId;
        }
        $sql .= ' GROUP BY p.id, p.name, p.sku ORDER BY sales DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumQty = 0;
        $sumSales = 0.0;
        $sumCost = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $profit = (float)$row['sales'] - (float)$row['cost'];
            $rows[] = [$row['name'], $row['sku'], (int)$row['qty'], (float)$row['sales'], (float)$row['cost'], $profit];
            $sumQty += (int)$row['qty'];
            $sumSales += (float)$row['sales'];
            $sumCost += (float)$row['cost'];
        }
        $columns = [
            ['label' => 'Product', 'type' => 'text'],
            ['label' => 'SKU', 'type' => 'text'],
            ['label' => 'Qty Sold', 'type' => 'int'],
            ['label' => 'Sales', 'type' => 'money'],
            ['label' => 'Cost', 'type' => 'money'],
            ['label' => 'Profit', 'type' => 'money'],
        ];
        $totals = ['Total', '', $sumQty, $sumSales, $sumCost, $sumSales - $sumCost];
        $cards = [
            ['Quantity Sold', number_format($sumQty), 'c-cyan'],
            ['Sales', formatCurrency($sumSales), 'c-emerald'],
            ['Cost', formatCurrency($sumCost), 'c-amber'],
            ['Profit', formatCurrency($sumSales - $sumCost), 'c-violet'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to));
        break;

    case 'sales_customer':
        $sql = 'SELECT s.customer_id, COALESCE(c.name, "Walk-in Client") AS customer, COUNT(*) AS invoices,
                COALESCE(SUM(s.total_amount), 0) AS total, COALESCE(SUM(s.paid_amount), 0) AS paid
            FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
            WHERE s.business_id = ? AND s.voided_at IS NULL AND s.sale_date BETWEEN ? AND ?';
        $params = [$businessId, $from, $to];
        if ($customerId > 0) {
            $sql .= ' AND s.customer_id = ?';
            $params[] = $customerId;
        }
        $sql .= ' GROUP BY s.customer_id, customer ORDER BY total DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $creditRows = [];
        $stmtReturns = $pdo->prepare('SELECT s.customer_id, COALESCE(SUM(r.total_amount), 0) AS credited
            FROM sales_returns r JOIN sales s ON s.id = r.sale_id
            WHERE r.business_id = ? AND r.return_date BETWEEN ? AND ? GROUP BY s.customer_id');
        $stmtReturns->execute([$businessId, $from, $to]);
        foreach ($stmtReturns->fetchAll() as $credit) {
            $creditRows[(int)$credit['customer_id']] = (float)$credit['credited'];
        }
        $sumInvoices = 0;
        $sumTotal = 0.0;
        $sumPaid = 0.0;
        $sumCredit = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $credited = $creditRows[(int)$row['customer_id']] ?? 0.0;
            $balance = (float)$row['total'] - (float)$row['paid'] - $credited;
            $rows[] = [$row['customer'], (int)$row['invoices'], (float)$row['total'], (float)$row['paid'], $credited, $balance];
            $sumInvoices += (int)$row['invoices'];
            $sumTotal += (float)$row['total'];
            $sumPaid += (float)$row['paid'];
            $sumCredit += $credited;
        }
        $columns = [
            ['label' => 'Customer', 'type' => 'text'],
            ['label' => 'Invoices', 'type' => 'int'],
            ['label' => 'Sales', 'type' => 'money'],
            ['label' => 'Received', 'type' => 'money'],
            ['label' => 'Returned', 'type' => 'money'],
            ['label' => 'Balance', 'type' => 'money'],
        ];
        $totals = ['Total', $sumInvoices, $sumTotal, $sumPaid, $sumCredit, $sumTotal - $sumPaid - $sumCredit];
        $cards = [
            ['Customers', number_format(count($rows)), 'c-cyan'],
            ['Sales', formatCurrency($sumTotal), 'c-emerald'],
            ['Received', formatCurrency($sumPaid), 'c-teal'],
            ['Balance', formatCurrency($sumTotal - $sumPaid - $sumCredit), 'c-rose'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to));
        break;

    case 'receivables':
        $sql = "SELECT s.id, s.invoice_no, s.sale_date, s.total_amount, s.paid_amount, s.payment_status,
                COALESCE(c.name, 'Walk-in Client') AS customer,
                COALESCE((SELECT SUM(r.total_amount) FROM sales_returns r WHERE r.sale_id = s.id), 0) AS credited,
                DATEDIFF(?, s.sale_date) AS age_days
            FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
            WHERE s.business_id = ? AND s.voided_at IS NULL AND s.sale_date <= ?
              AND (s.total_amount - s.paid_amount - COALESCE((SELECT SUM(r.total_amount) FROM sales_returns r WHERE r.sale_id = s.id), 0)) > 0.004";
        $params = [$asOf, $businessId, $asOf];
        if ($customerId > 0) {
            $sql .= ' AND s.customer_id = ?';
            $params[] = $customerId;
        }
        $sql .= ' ORDER BY s.sale_date ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumBalance = 0.0;
        $over30 = 0;
        $over60 = 0;
        foreach ($stmt->fetchAll() as $row) {
            $days = max(0, (int)$row['age_days']);
            if (($age === '0-30' && $days > 30) || ($age === '31-60' && ($days <= 30 || $days > 60)) || ($age === '61+' && $days <= 60)) {
                continue;
            }
            $balance = (float)$row['total_amount'] - (float)$row['paid_amount'] - (float)$row['credited'];
            $rows[] = [$row['invoice_no'], $row['customer'], date('d M Y', strtotime($row['sale_date'])), $days, (float)$row['total_amount'], (float)$row['credited'], $balance];
            $sumBalance += $balance;
            if ($days > 30) {
                $over30++;
            }
            if ($days > 60) {
                $over60++;
            }
        }
        $columns = [
            ['label' => 'Invoice', 'type' => 'text'],
            ['label' => 'Customer', 'type' => 'text'],
            ['label' => 'Sale Date', 'type' => 'text'],
            ['label' => 'Age (days)', 'type' => 'int'],
            ['label' => 'Total', 'type' => 'money'],
            ['label' => 'Returned', 'type' => 'money'],
            ['label' => 'Balance', 'type' => 'money'],
        ];
        $totals = ['Total', '', '', '', '', '', $sumBalance];
        $cards = [
            ['Open Invoices', number_format(count($rows)), 'c-cyan'],
            ['Outstanding', formatCurrency($sumBalance), 'c-rose'],
            ['Over 30 Days', number_format($over30), 'c-amber'],
            ['Over 60 Days', number_format($over60), 'c-violet'],
        ];
        $filterText = 'As of ' . date('d M Y', strtotime($asOf)) . ($age !== '' ? ', age ' . $age . ' days' : '');
        break;

    case 'payments':
        $sql = "SELECT p.payment_date, p.payment_no, p.direction, p.party_type, p.method, p.doc_ref, p.amount,
                COALESCE(c.name, s.name, 'Walk-in Client') AS party
            FROM finance_payments p
            LEFT JOIN customers c ON p.party_type = 'customer' AND c.id = p.party_id
            LEFT JOIN suppliers s ON p.party_type = 'supplier' AND s.id = p.party_id
            WHERE p.business_id = ? AND p.payment_date BETWEEN ? AND ?";
        $params = [$businessId, $from, $to];
        if ($direction === 'in' || $direction === 'out') {
            $sql .= ' AND p.direction = ?';
            $params[] = $direction;
        }
        $sql .= ' ORDER BY p.payment_date, p.id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumIn = 0.0;
        $sumOut = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $amount = (float)$row['amount'];
            $rows[] = [date('d M Y', strtotime($row['payment_date'])), $row['payment_no'] ?? '—', $row['direction'] === 'in' ? 'Received' : 'Paid', $row['party'], $row['method'], $row['doc_ref'] ?? '—', $amount];
            if ($row['direction'] === 'in') {
                $sumIn += $amount;
            } else {
                $sumOut += $amount;
            }
        }
        $columns = [
            ['label' => 'Date', 'type' => 'text'],
            ['label' => 'Payment No', 'type' => 'text'],
            ['label' => 'Type', 'type' => 'text'],
            ['label' => 'Party', 'type' => 'text'],
            ['label' => 'Method', 'type' => 'text'],
            ['label' => 'Reference', 'type' => 'text'],
            ['label' => 'Amount', 'type' => 'money'],
        ];
        $totals = ['Total', '', '', '', '', '', $sumIn - $sumOut];
        $cards = [
            ['Entries', number_format(count($rows)), 'c-cyan'],
            ['Received', formatCurrency($sumIn), 'c-emerald'],
            ['Paid', formatCurrency($sumOut), 'c-amber'],
            ['Net Cash', formatCurrency($sumIn - $sumOut), 'c-teal'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to)) . ($direction !== '' ? ', ' . strtoupper($direction) : '');
        break;

    case 'purchases_summary':
        $sql = 'SELECT p.reference_no, p.purchase_date, s.name AS supplier, p.status, p.total_amount, p.paid_amount,
                COALESCE((SELECT SUM(r.total_amount) FROM purchase_returns r WHERE r.purchase_id = p.id), 0) AS credited
            FROM purchases p JOIN suppliers s ON s.id = p.supplier_id
            WHERE p.business_id = ? AND p.voided_at IS NULL AND p.purchase_date BETWEEN ? AND ?';
        $params = [$businessId, $from, $to];
        if (in_array($status, ['Received', 'Pending', 'Cancelled'], true)) {
            $sql .= ' AND p.status = ?';
            $params[] = $status;
        }
        if ($supplierId > 0) {
            $sql .= ' AND p.supplier_id = ?';
            $params[] = $supplierId;
        }
        $sql .= ' ORDER BY p.purchase_date DESC, p.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumTotal = 0.0;
        $sumPaid = 0.0;
        $sumBalance = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $received = $row['status'] === 'Received';
            $balance = $received ? (float)$row['total_amount'] - (float)$row['paid_amount'] - (float)$row['credited'] : 0.0;
            $rows[] = [$row['reference_no'], date('d M Y', strtotime($row['purchase_date'])), $row['supplier'], $row['status'], (float)$row['total_amount'], (float)$row['paid_amount'], $balance];
            $sumTotal += (float)$row['total_amount'];
            $sumPaid += (float)$row['paid_amount'];
            $sumBalance += $balance;
        }
        $columns = [
            ['label' => 'Reference', 'type' => 'text'],
            ['label' => 'Date', 'type' => 'text'],
            ['label' => 'Supplier', 'type' => 'text'],
            ['label' => 'Status', 'type' => 'text'],
            ['label' => 'Total', 'type' => 'money'],
            ['label' => 'Paid', 'type' => 'money'],
            ['label' => 'Balance', 'type' => 'money'],
        ];
        $totals = ['Total', '', '', '', $sumTotal, $sumPaid, $sumBalance];
        $cards = [
            ['Orders', number_format(count($rows)), 'c-cyan'],
            ['Purchase Value', formatCurrency($sumTotal), 'c-emerald'],
            ['Paid', formatCurrency($sumPaid), 'c-teal'],
            ['Owed', formatCurrency($sumBalance), 'c-rose'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to)) . ($status !== '' ? ', status ' . $status : '');
        break;

    case 'purchase_product':
        $sql = 'SELECT p.name, p.sku, SUM(pi.quantity) AS qty, COALESCE(SUM(pi.total_cost), 0) AS cost
            FROM purchase_items pi
            JOIN purchases pu ON pu.id = pi.purchase_id
            JOIN products p ON p.id = pi.product_id
            WHERE pu.business_id = ? AND pu.status = "Received" AND pu.voided_at IS NULL AND pu.purchase_date BETWEEN ? AND ?';
        $params = [$businessId, $from, $to];
        if ($categoryId > 0) {
            $sql .= ' AND p.category_id = ?';
            $params[] = $categoryId;
        }
        $sql .= ' GROUP BY p.id, p.name, p.sku ORDER BY cost DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumQty = 0;
        $sumCost = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [$row['name'], $row['sku'], (int)$row['qty'], (float)$row['cost']];
            $sumQty += (int)$row['qty'];
            $sumCost += (float)$row['cost'];
        }
        $columns = [
            ['label' => 'Product', 'type' => 'text'],
            ['label' => 'SKU', 'type' => 'text'],
            ['label' => 'Qty Bought', 'type' => 'int'],
            ['label' => 'Purchase Cost', 'type' => 'money'],
        ];
        $totals = ['Total', '', $sumQty, $sumCost];
        $cards = [
            ['Products', number_format(count($rows)), 'c-cyan'],
            ['Quantity', number_format($sumQty), 'c-teal'],
            ['Purchase Cost', formatCurrency($sumCost), 'c-emerald'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to));
        break;

    case 'profit':
        $movement = static function (PDO $pdo, int $businessId, string $code, string $from, string $to): float {
            $stmt = $pdo->prepare('SELECT COALESCE(SUM(l.credit - l.debit), 0)
                FROM finance_journal_lines l
                JOIN finance_journals j ON j.id = l.journal_id
                JOIN finance_accounts a ON a.id = l.account_id
                WHERE j.business_id = ? AND a.code = ? AND j.entry_date BETWEEN ? AND ?');
            $stmt->execute([$businessId, $code, $from, $to]);
            return (float)$stmt->fetchColumn();
        };
        $revenue = $movement($pdo, $businessId, '4000', $from, $to);
        $returns = -$movement($pdo, $businessId, '4200', $from, $to);
        // Cost and expense accounts carry debit balances, so movement() returns a
        // negative value. Keep each cost as a positive number and subtract it once.
        $cogs = -$movement($pdo, $businessId, '5000', $from, $to);
        $expenses = -$movement($pdo, $businessId, '6000', $from, $to);
        $netRevenue = $revenue - $returns;
        $gross = $netRevenue - $cogs;
        $net = $gross - $expenses;
        $rows = [
            ['Sales revenue', $revenue],
            ['Less sales returns', -$returns],
            ['Net revenue', $netRevenue],
            ['Cost of goods sold', -$cogs],
            ['Gross profit', $gross],
            ['Operating expenses', -$expenses],
        ];
        $columns = [
            ['label' => 'Line', 'type' => 'text'],
            ['label' => 'Amount', 'type' => 'money'],
        ];
        $totals = ['Net profit', $net];
        $cards = [
            ['Net Revenue', formatCurrency($netRevenue), 'c-cyan'],
            ['Cost of Goods', formatCurrency($cogs), 'c-amber'],
            ['Gross Profit', formatCurrency($gross), 'c-emerald'],
            ['Net Profit', formatCurrency($net), $net >= 0 ? 'c-emerald' : 'c-rose'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to));
        break;

    case 'stock':
        $sql = 'SELECT p.sku, p.name, COALESCE(c.name, "Uncategorised") AS category, COALESCE(u.short_name, p.unit, "pcs") AS unit_name,
                p.stock_quantity, p.cost_price, p.selling_price, p.min_stock_level
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN units u ON u.id = p.base_unit_id
            WHERE p.business_id = ?';
        $params = [$businessId];
        if ($categoryId > 0) {
            $sql .= ' AND p.category_id = ?';
            $params[] = $categoryId;
        }
        if ($stockStatus === 'low') {
            $sql .= ' AND p.stock_quantity > 0 AND p.stock_quantity <= p.min_stock_level';
        }
        if ($stockStatus === 'out') {
            $sql .= ' AND p.stock_quantity <= 0';
        }
        $sql .= ' ORDER BY p.name';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumUnits = 0;
        $sumCost = 0.0;
        $sumSale = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $units = (int)$row['stock_quantity'];
            $costValue = max(0, $units) * (float)$row['cost_price'];
            $saleValue = max(0, $units) * (float)$row['selling_price'];
            $rows[] = [$row['sku'], $row['name'], $row['category'], $row['unit_name'], $units, (float)$row['cost_price'], $costValue, $saleValue];
            $sumUnits += $units;
            $sumCost += $costValue;
            $sumSale += $saleValue;
        }
        $columns = [
            ['label' => 'SKU', 'type' => 'text'],
            ['label' => 'Product', 'type' => 'text'],
            ['label' => 'Category', 'type' => 'text'],
            ['label' => 'Unit', 'type' => 'text'],
            ['label' => 'On Hand', 'type' => 'int'],
            ['label' => 'Cost Price', 'type' => 'money'],
            ['label' => 'Cost Value', 'type' => 'money'],
            ['label' => 'Selling Value', 'type' => 'money'],
        ];
        $totals = ['Total', '', '', '', $sumUnits, '', $sumCost, $sumSale];
        $cards = [
            ['Products', number_format(count($rows)), 'c-cyan'],
            ['Units On Hand', number_format($sumUnits), 'c-teal'],
            ['Cost Value', formatCurrency($sumCost), 'c-amber'],
            ['Selling Value', formatCurrency($sumSale), 'c-emerald'],
        ];
        $filterText = 'Stock as of ' . date('d M Y');
        break;

    case 'low_stock':
        $stmt = $pdo->prepare('SELECT p.sku, p.name, p.stock_quantity, p.min_stock_level, p.cost_price,
                COALESCE(u.short_name, p.unit, "pcs") AS unit_name
            FROM products p LEFT JOIN units u ON u.id = p.base_unit_id
            WHERE p.business_id = ? AND p.stock_quantity <= p.min_stock_level
            ORDER BY (p.stock_quantity - p.min_stock_level) ASC');
        $stmt->execute([$businessId]);
        $sumShort = 0;
        $sumValue = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $short = max(0, (int)$row['min_stock_level'] - (int)$row['stock_quantity']);
            $value = $short * (float)$row['cost_price'];
            $rows[] = [$row['sku'], $row['name'], (int)$row['stock_quantity'], (int)$row['min_stock_level'], $short, $value];
            $sumShort += $short;
            $sumValue += $value;
        }
        $columns = [
            ['label' => 'SKU', 'type' => 'text'],
            ['label' => 'Product', 'type' => 'text'],
            ['label' => 'On Hand', 'type' => 'int'],
            ['label' => 'Minimum', 'type' => 'int'],
            ['label' => 'Shortfall', 'type' => 'int'],
            ['label' => 'Reorder Cost', 'type' => 'money'],
        ];
        $totals = ['Total', '', '', '', $sumShort, $sumValue];
        $cards = [
            ['Items Below Minimum', number_format(count($rows)), 'c-amber'],
            ['Units To Buy', number_format($sumShort), 'c-cyan'],
            ['Reorder Cost', formatCurrency($sumValue), 'c-emerald'],
        ];
        $filterText = 'Stock as of ' . date('d M Y');
        break;
}

$reportTitle = $definition['title'];
$metaLines = [
    (string)$businessName,
    $filterText,
];

if (($_GET['export'] ?? '') === 'excel') {
    $filename = strtolower(str_replace(' ', '-', $reportTitle)) . '-' . date('Ymd') . '.xls';
    platform_excel_download($filename, $reportTitle, $metaLines, $columns, $rows, $totals);
}

$keepFilters = static function (array $extra = []) use ($key): string {
    $params = array_merge(['report' => $key], array_filter([
        'from' => $_GET['from'] ?? null,
        'to' => $_GET['to'] ?? null,
        'as_of' => $_GET['as_of'] ?? null,
        'customer_id' => $_GET['customer_id'] ?? null,
        'supplier_id' => $_GET['supplier_id'] ?? null,
        'category_id' => $_GET['category_id'] ?? null,
        'status' => $_GET['status'] ?? null,
        'age' => $_GET['age'] ?? null,
        'direction' => $_GET['direction'] ?? null,
        'stock_status' => $_GET['stock_status'] ?? null,
    ], static fn($v) => $v !== null && $v !== ''), $extra);
    return 'report_view.php?' . http_build_query($params);
};

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-cyan">

<div class="report-print-head print-only">
    <h1><?php echo sanitize($businessName); ?></h1>
    <p><?php echo sanitize($reportTitle); ?></p>
    <span><?php echo sanitize($filterText); ?><br>Printed <?php echo date('d M Y H:i'); ?></span>
</div>

<div class="page-header no-print">
    <div>
        <h1 class="page-title"><?php echo sanitize($reportTitle); ?></h1>
        <p class="page-subtitle"><?php echo sanitize($definition['desc']); ?></p>
    </div>
    <div class="btn-row">
        <a href="reports.php" class="btn btn-secondary">&larr; All reports</a>
        <button type="button" class="btn btn-secondary" onclick="window.print()">Print</button>
        <a href="<?php echo htmlspecialchars($keepFilters(['export' => 'excel'])); ?>" class="btn btn-primary">Export Excel</a>
    </div>
</div>

<div class="card filter-card" style="margin-bottom:10px;">
    <form action="report_view.php" method="GET" class="mod-filter" style="border:0;background:transparent;padding:0;">
        <input type="hidden" name="report" value="<?php echo sanitize($key); ?>">
        <?php if ($useFilter('from')): ?>
            <div class="form-group"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="<?php echo sanitize($from); ?>"></div>
        <?php endif; ?>
        <?php if ($useFilter('to')): ?>
            <div class="form-group"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="<?php echo sanitize($to); ?>"></div>
        <?php endif; ?>
        <?php if ($useFilter('as_of')): ?>
            <div class="form-group"><label class="form-label">As of</label><input type="date" name="as_of" class="form-control" value="<?php echo sanitize($asOf); ?>"></div>
        <?php endif; ?>
        <?php if ($useFilter('customer')): ?>
            <div class="form-group"><label class="form-label">Customer</label>
                <select name="customer_id" class="form-control">
                    <option value="0">All customers</option>
                    <?php foreach ($customers as $customer): ?>
                        <option value="<?php echo (int)$customer['id']; ?>" <?php echo $customerId === (int)$customer['id'] ? 'selected' : ''; ?>><?php echo sanitize($customer['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <?php if ($useFilter('supplier')): ?>
            <div class="form-group"><label class="form-label">Supplier</label>
                <select name="supplier_id" class="form-control">
                    <option value="0">All suppliers</option>
                    <?php foreach ($suppliers as $supplier): ?>
                        <option value="<?php echo (int)$supplier['id']; ?>" <?php echo $supplierId === (int)$supplier['id'] ? 'selected' : ''; ?>><?php echo sanitize($supplier['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <?php if ($useFilter('category')): ?>
            <div class="form-group"><label class="form-label">Category</label>
                <select name="category_id" class="form-control">
                    <option value="0">All categories</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?php echo (int)$category['id']; ?>" <?php echo $categoryId === (int)$category['id'] ? 'selected' : ''; ?>><?php echo sanitize($category['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <?php if ($useFilter('status')): ?>
            <div class="form-group"><label class="form-label">Status</label>
                <select name="status" class="form-control">
                    <option value="">All statuses</option>
                    <?php foreach (['Received', 'Pending', 'Cancelled'] as $option): ?>
                        <option value="<?php echo $option; ?>" <?php echo $status === $option ? 'selected' : ''; ?>><?php echo $option; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <?php if ($useFilter('age')): ?>
            <div class="form-group"><label class="form-label">Age</label>
                <select name="age" class="form-control">
                    <option value="">All ages</option>
                    <?php foreach (['0-30' => '0 to 30 days', '31-60' => '31 to 60 days', '61+' => 'Over 60 days'] as $option => $label): ?>
                        <option value="<?php echo $option; ?>" <?php echo $age === $option ? 'selected' : ''; ?>><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <?php if ($useFilter('direction')): ?>
            <div class="form-group"><label class="form-label">Direction</label>
                <select name="direction" class="form-control">
                    <option value="">All payments</option>
                    <option value="in" <?php echo $direction === 'in' ? 'selected' : ''; ?>>Received</option>
                    <option value="out" <?php echo $direction === 'out' ? 'selected' : ''; ?>>Paid</option>
                </select>
            </div>
        <?php endif; ?>
        <?php if ($useFilter('stock_status')): ?>
            <div class="form-group"><label class="form-label">Stock</label>
                <select name="stock_status" class="form-control">
                    <option value="">All stock</option>
                    <option value="low" <?php echo $stockStatus === 'low' ? 'selected' : ''; ?>>Low only</option>
                    <option value="out" <?php echo $stockStatus === 'out' ? 'selected' : ''; ?>>Out of stock</option>
                </select>
            </div>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary">Show Report</button>
    </form>
</div>

<div class="stats-grid">
    <?php foreach ($cards as $card): ?>
        <div class="stat-card <?php echo $card[2]; ?>"><div><div class="stat-title"><?php echo sanitize($card[0]); ?></div><div class="stat-value"><?php echo $card[1]; ?></div></div></div>
    <?php endforeach; ?>
</div>

<div class="card no-print" style="margin:10px 0 0;padding:8px 14px;background:#F8FAFC;">
    <p class="muted" style="margin:0;font-size:.78rem;"><?php echo sanitize($filterText); ?> &middot; <?php echo number_format(count($rows)); ?> row(s)</p>
</div>

<div class="card" style="padding:0;margin-top:10px;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <?php foreach ($columns as $index => $column): ?>
                        <th class="<?php echo $index === 0 ? '' : 'num'; ?>"><?php echo sanitize($column['label']); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="<?php echo count($columns); ?>">No data for these filters.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($columns as $index => $column): ?>
                                <?php
                                $value = $row[$index] ?? '';
                                $type = $column['type'] ?? 'text';
                                $class = $index === 0 ? '' : 'num';
                                if ($type === 'money') {
                                    $class .= ((float)$value < 0 ? ' neg' : '');
                                }
                                ?>
                                <td class="<?php echo trim($class); ?>">
                                    <?php
                                    if ($type === 'money') {
                                        echo formatCurrency((float)$value);
                                    } elseif ($type === 'int') {
                                        echo number_format((int)$value);
                                    } else {
                                        echo sanitize((string)$value);
                                    }
                                    ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if ($totals && !empty($rows)): ?>
                <tfoot>
                    <tr>
                        <?php foreach ($columns as $index => $column): ?>
                            <?php
                            $value = $totals[$index] ?? '';
                            $type = $column['type'] ?? 'text';
                            ?>
                            <td class="<?php echo $index === 0 ? '' : 'num'; ?>">
                                <?php
                                if ($type === 'money') {
                                    echo $value === '' ? '' : formatCurrency((float)$value);
                                } elseif ($type === 'int') {
                                    echo $value === '' ? '' : number_format((int)$value);
                                } else {
                                    echo sanitize((string)$value);
                                }
                                ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<p class="print-only" style="font-size:.72rem;color:#475569;margin-top:8px;">
    <?php echo sanitize($businessName); ?> &middot; <?php echo sanitize($reportTitle); ?> &middot; Generated by Dizoora ERP
</p>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
