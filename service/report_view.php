<?php
/**
 * Dizoora ERP - One service report with its own filters
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
$businessId = (int)$businessId;
$businessName = $_SESSION['business_name'] ?? 'Service Business';

require_once __DIR__ . '/report_definitions.php';
require_once __DIR__ . '/../platform/platform_helper.php';

$definitions = service_report_definitions();
$key = (string)($_GET['report'] ?? 'invoice_register');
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
$category = (string)($_GET['category'] ?? '');
$status = (string)($_GET['status'] ?? '');
$age = (string)($_GET['age'] ?? '');
$statusOptions = $definition['status_options'] ?? [];

$stmt = $pdo->prepare('SELECT id, name FROM customers WHERE business_id = ? ORDER BY name');
$stmt->execute([$businessId]);
$customers = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT name FROM service_categories WHERE business_id = ? ORDER BY name');
$stmt->execute([$businessId]);
$categories = $stmt->fetchAll();

$scope = 'business_id = ?';

$columns = [];
$rows = [];
$totals = [];
$cards = [];
$filterText = '';

switch ($key) {
    case 'invoice_register':
        $sql = "SELECT i.invoice_no, i.created_at, COALESCE(c.name, 'Walk-in Client') AS customer, i.status, i.amount, i.paid_amount
            FROM invoices i LEFT JOIN customers c ON c.id = i.customer_id
            WHERE i.business_id = ? AND i.voided_at IS NULL AND DATE(i.created_at) BETWEEN ? AND ?";
        $params = [$businessId, $from, $to];
        if ($customerId > 0) {
            $sql .= ' AND i.customer_id = ?';
            $params[] = $customerId;
        }
        if (in_array($status, $statusOptions, true)) {
            $sql .= ' AND i.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY i.created_at DESC, i.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumAmount = 0.0;
        $sumPaid = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $balance = (float)$row['amount'] - (float)$row['paid_amount'];
            $rows[] = [$row['invoice_no'], date('d M Y', strtotime($row['created_at'])), $row['customer'], $row['status'], (float)$row['amount'], (float)$row['paid_amount'], $balance];
            $sumAmount += (float)$row['amount'];
            $sumPaid += (float)$row['paid_amount'];
        }
        $columns = [
            ['label' => 'Invoice', 'type' => 'text'],
            ['label' => 'Date', 'type' => 'text'],
            ['label' => 'Customer', 'type' => 'text'],
            ['label' => 'Status', 'type' => 'text'],
            ['label' => 'Amount', 'type' => 'money'],
            ['label' => 'Paid', 'type' => 'money'],
            ['label' => 'Balance', 'type' => 'money'],
        ];
        $totals = ['Total', '', '', '', $sumAmount, $sumPaid, $sumAmount - $sumPaid];
        $cards = [
            ['Invoices', number_format(count($rows)), 'c-cyan'],
            ['Billed', formatCurrency($sumAmount), 'c-emerald'],
            ['Received', formatCurrency($sumPaid), 'c-teal'],
            ['Balance', formatCurrency($sumAmount - $sumPaid), 'c-rose'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to)) . ($status !== '' ? ', status ' . $status : '');
        break;

    case 'service_revenue':
        $stmt = $pdo->prepare('SELECT s.name, COUNT(DISTINCT o.id) AS orders, COALESCE(SUM(oi.quantity), 0) AS qty, COALESCE(SUM(oi.subtotal), 0) AS revenue
            FROM order_items oi
            JOIN service_orders o ON o.id = oi.order_id
            JOIN services s ON s.id = oi.service_id AND s.business_id = o.business_id
            WHERE o.business_id = ? AND o.status <> "Cancelled" AND o.order_date BETWEEN ? AND ?
            GROUP BY s.id, s.name ORDER BY revenue DESC');
        $stmt->execute([$businessId, $from, $to]);
        $sumOrders = 0;
        $sumQty = 0;
        $sumRevenue = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [$row['name'], (int)$row['orders'], (int)$row['qty'], (float)$row['revenue']];
            $sumOrders += (int)$row['orders'];
            $sumQty += (int)$row['qty'];
            $sumRevenue += (float)$row['revenue'];
        }
        $columns = [
            ['label' => 'Service', 'type' => 'text'],
            ['label' => 'Orders', 'type' => 'int'],
            ['label' => 'Quantity', 'type' => 'int'],
            ['label' => 'Revenue', 'type' => 'money'],
        ];
        $totals = ['Total', $sumOrders, $sumQty, $sumRevenue];
        $cards = [
            ['Services', number_format(count($rows)), 'c-cyan'],
            ['Orders', number_format($sumOrders), 'c-teal'],
            ['Revenue', formatCurrency($sumRevenue), 'c-emerald'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to));
        break;

    case 'customer_billing':
        $sql = "SELECT i.customer_id, COALESCE(c.name, 'Walk-in Client') AS customer, COUNT(*) AS invoices,
                COALESCE(SUM(i.amount), 0) AS billed, COALESCE(SUM(i.paid_amount), 0) AS paid
            FROM invoices i LEFT JOIN customers c ON c.id = i.customer_id
            WHERE i.business_id = ? AND i.voided_at IS NULL AND DATE(i.created_at) BETWEEN ? AND ?";
        $params = [$businessId, $from, $to];
        if ($customerId > 0) {
            $sql .= ' AND i.customer_id = ?';
            $params[] = $customerId;
        }
        $sql .= ' GROUP BY i.customer_id, customer ORDER BY billed DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumInvoices = 0;
        $sumBilled = 0.0;
        $sumPaid = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [$row['customer'], (int)$row['invoices'], (float)$row['billed'], (float)$row['paid'], (float)$row['billed'] - (float)$row['paid']];
            $sumInvoices += (int)$row['invoices'];
            $sumBilled += (float)$row['billed'];
            $sumPaid += (float)$row['paid'];
        }
        $columns = [
            ['label' => 'Customer', 'type' => 'text'],
            ['label' => 'Invoices', 'type' => 'int'],
            ['label' => 'Billed', 'type' => 'money'],
            ['label' => 'Paid', 'type' => 'money'],
            ['label' => 'Balance', 'type' => 'money'],
        ];
        $totals = ['Total', $sumInvoices, $sumBilled, $sumPaid, $sumBilled - $sumPaid];
        $cards = [
            ['Customers', number_format(count($rows)), 'c-cyan'],
            ['Billed', formatCurrency($sumBilled), 'c-emerald'],
            ['Paid', formatCurrency($sumPaid), 'c-teal'],
            ['Balance', formatCurrency($sumBilled - $sumPaid), 'c-rose'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to));
        break;

    case 'receivables':
        $sql = "SELECT i.invoice_no, i.due_date, COALESCE(c.name, 'Walk-in Client') AS customer, i.amount, i.paid_amount, i.status,
                DATEDIFF(?, i.due_date) AS days_late
            FROM invoices i LEFT JOIN customers c ON c.id = i.customer_id
            WHERE i.business_id = ? AND i.voided_at IS NULL AND i.status <> 'Paid'
              AND i.created_at <= ? AND (i.amount - i.paid_amount) > 0.004";
        $params = [$asOf, $businessId, $asOf . ' 23:59:59'];
        if ($customerId > 0) {
            $sql .= ' AND i.customer_id = ?';
            $params[] = $customerId;
        }
        $sql .= ' ORDER BY i.due_date ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumBalance = 0.0;
        $overdue = 0;
        foreach ($stmt->fetchAll() as $row) {
            $late = max(0, (int)$row['days_late']);
            if (($age === '0-30' && $late > 30) || ($age === '31-60' && ($late <= 30 || $late > 60)) || ($age === '61+' && $late <= 60)) {
                continue;
            }
            $balance = (float)$row['amount'] - (float)$row['paid_amount'];
            $rows[] = [$row['invoice_no'], $row['customer'], date('d M Y', strtotime($row['due_date'])), $late, (float)$row['amount'], (float)$row['paid_amount'], $balance, $row['status']];
            $sumBalance += $balance;
            if ($late > 0) {
                $overdue++;
            }
        }
        $columns = [
            ['label' => 'Invoice', 'type' => 'text'],
            ['label' => 'Customer', 'type' => 'text'],
            ['label' => 'Due Date', 'type' => 'text'],
            ['label' => 'Days Late', 'type' => 'int'],
            ['label' => 'Amount', 'type' => 'money'],
            ['label' => 'Paid', 'type' => 'money'],
            ['label' => 'Balance', 'type' => 'money'],
            ['label' => 'Status', 'type' => 'text'],
        ];
        $totals = ['Total', '', '', '', '', '', $sumBalance, ''];
        $cards = [
            ['Open Invoices', number_format(count($rows)), 'c-cyan'],
            ['Outstanding', formatCurrency($sumBalance), 'c-rose'],
            ['Overdue', number_format($overdue), 'c-amber'],
        ];
        $filterText = 'As of ' . date('d M Y', strtotime($asOf)) . ($age !== '' ? ', age ' . $age . ' days' : '');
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
        $revenue = $movement($pdo, $businessId, '4100', $from, $to) + $movement($pdo, $businessId, '4000', $from, $to);
        $returns = -$movement($pdo, $businessId, '4200', $from, $to);
        $netRevenue = $revenue - $returns;
        // Expense accounts carry debit balances, so movement() returns a negative
        // value. Keep the cost as a positive number and subtract it once.
        $expenses = -($movement($pdo, $businessId, '5000', $from, $to) + $movement($pdo, $businessId, '6000', $from, $to) + $movement($pdo, $businessId, '6100', $from, $to));
        $net = $netRevenue - $expenses;
        $rows = [
            ['Service revenue', $revenue],
            ['Less credit notes', -$returns],
            ['Net revenue', $netRevenue],
            ['Operating expenses', -$expenses],
        ];
        $columns = [
            ['label' => 'Line', 'type' => 'text'],
            ['label' => 'Amount', 'type' => 'money'],
        ];
        $totals = ['Net profit', $net];
        $cards = [
            ['Net Revenue', formatCurrency($netRevenue), 'c-cyan'],
            ['Expenses', formatCurrency($expenses), 'c-amber'],
            ['Net Profit', formatCurrency($net), $net >= 0 ? 'c-emerald' : 'c-rose'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to));
        break;

    case 'expenses':
        $sql = 'SELECT e.expense_date, e.title, e.category, e.amount
            FROM expenses e WHERE e.business_id = ? AND e.expense_date BETWEEN ? AND ?';
        $params = [$businessId, $from, $to];
        if ($category !== '') {
            $sql .= ' AND e.category = ?';
            $params[] = $category;
        }
        $sql .= ' ORDER BY e.expense_date DESC, e.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumExpense = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [date('d M Y', strtotime($row['expense_date'])), $row['title'], $row['category'], (float)$row['amount']];
            $sumExpense += (float)$row['amount'];
        }
        $columns = [
            ['label' => 'Date', 'type' => 'text'],
            ['label' => 'Title', 'type' => 'text'],
            ['label' => 'Category', 'type' => 'text'],
            ['label' => 'Amount', 'type' => 'money'],
        ];
        $totals = ['Total', '', '', $sumExpense];
        $cards = [
            ['Entries', number_format(count($rows)), 'c-cyan'],
            ['Expenses', formatCurrency($sumExpense), 'c-amber'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to)) . ($category !== '' ? ', ' . $category : '');
        break;

    case 'service_orders':
        $sql = "SELECT o.order_no, o.order_date, COALESCE(c.name, 'Walk-in Client') AS customer, o.status, o.payment_status, o.total_amount
            FROM service_orders o LEFT JOIN customers c ON c.id = o.customer_id
            WHERE o.business_id = ? AND o.order_date BETWEEN ? AND ?";
        $params = [$businessId, $from, $to];
        if ($customerId > 0) {
            $sql .= ' AND o.customer_id = ?';
            $params[] = $customerId;
        }
        if (in_array($status, $statusOptions, true)) {
            $sql .= ' AND o.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY o.order_date DESC, o.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sumTotal = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [$row['order_no'], date('d M Y', strtotime($row['order_date'])), $row['customer'], $row['status'], $row['payment_status'], (float)$row['total_amount']];
            $sumTotal += (float)$row['total_amount'];
        }
        $columns = [
            ['label' => 'Order', 'type' => 'text'],
            ['label' => 'Date', 'type' => 'text'],
            ['label' => 'Customer', 'type' => 'text'],
            ['label' => 'Status', 'type' => 'text'],
            ['label' => 'Payment', 'type' => 'text'],
            ['label' => 'Total', 'type' => 'money'],
        ];
        $totals = ['Total', '', '', '', '', $sumTotal];
        $cards = [
            ['Orders', number_format(count($rows)), 'c-cyan'],
            ['Order Value', formatCurrency($sumTotal), 'c-emerald'],
        ];
        $filterText = 'Period ' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to)) . ($status !== '' ? ', status ' . $status : '');
        break;
}

$reportTitle = $definition['title'];
$metaLines = [(string)$businessName, $filterText];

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
        'category' => $_GET['category'] ?? null,
        'status' => $_GET['status'] ?? null,
        'age' => $_GET['age'] ?? null,
    ], static fn($v) => $v !== null && $v !== ''), $extra);
    return 'report_view.php?' . http_build_query($params);
};

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-teal">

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
        <?php if ($useFilter('category')): ?>
            <div class="form-group"><label class="form-label">Category</label>
                <select name="category" class="form-control">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $option): ?>
                        <option value="<?php echo sanitize($option['name']); ?>" <?php echo $category === $option['name'] ? 'selected' : ''; ?>><?php echo sanitize($option['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <?php if ($useFilter('status') && $statusOptions): ?>
            <div class="form-group"><label class="form-label">Status</label>
                <select name="status" class="form-control">
                    <option value="">All statuses</option>
                    <?php foreach ($statusOptions as $option): ?>
                        <option value="<?php echo sanitize($option); ?>" <?php echo $status === $option ? 'selected' : ''; ?>><?php echo sanitize($option); ?></option>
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
                                if ($type === 'money' && (float)$value < 0) {
                                    $class .= ' neg';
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
                            <?php $value = $totals[$index] ?? ''; $type = $column['type'] ?? 'text'; ?>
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
