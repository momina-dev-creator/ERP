<?php
/**
 * Dizoora ERP - Role dashboard for cashier, storekeeper, technician and receptionist.
 *
 * The main dashboard includes this file for non-manager roles, then stops.
 * It expects $pdo, $businessId and $role, and reads the workspace type.
 */

$businessType = $_SESSION['business_type'] ?? 'product';
$role = $role ?? current_role();
$businessId = (int)$businessId;
$defs = roles_definitions($businessType);
$roleInfo = $defs[$role] ?? ['label' => 'Staff', 'title' => 'My Dashboard', 'description' => ''];
$dashClass = $businessType === 'service' ? 'dash t-teal' : 'dash';
$today = date('Y-m-d');

$stats = [];
$links = [];
$tables = [];
$money = static function ($value): string {
    return formatCurrency((float)$value);
};

if ($businessType === 'product' && $role === 'cashier') {
    $stmt = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(total_amount), 0) FROM sales
        WHERE business_id = ? AND sale_date = ? AND voided_at IS NULL");
    $stmt->execute([$businessId, $today]);
    [$todayCount, $todayTotal] = $stmt->fetch(PDO::FETCH_NUM);

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount - paid_amount), 0) FROM sales
        WHERE business_id = ? AND voided_at IS NULL AND payment_status <> 'Paid'");
    $stmt->execute([$businessId]);
    $due = $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE business_id = ?');
    $stmt->execute([$businessId]);
    $customerCount = $stmt->fetchColumn();

    $stats = [
        ['label' => "Today's Sales", 'value' => $money($todayTotal), 'tone' => 'c-cyan'],
        ['label' => 'Bills Today', 'value' => number_format((int)$todayCount), 'tone' => 'c-violet'],
        ['label' => 'Payment Due', 'value' => $money($due), 'tone' => 'c-amber'],
        ['label' => 'Customers', 'value' => number_format((int)$customerCount), 'tone' => 'c-emerald'],
    ];

    $links = [
        ['New Sale', 'sales_create.php', true],
        ['Sales Orders', 'sales.php', false],
        ['Customers', 'customers.php', false],
    ];

    $stmt = $pdo->prepare("SELECT s.invoice_no, s.total_amount, s.payment_status, s.sale_date,
            COALESCE(c.name, 'Walk-in Client') AS customer_name
        FROM sales s LEFT JOIN customers c ON c.id = s.customer_id AND c.business_id = s.business_id
        WHERE s.business_id = ? AND s.voided_at IS NULL ORDER BY s.id DESC LIMIT 6");
    $stmt->execute([$businessId]);
    $tables[] = [
        'title' => 'Recent Sales',
        'columns' => ['Invoice', 'Customer', 'Date', 'Amount', 'Status'],
        'rows' => array_map(static function ($r) {
            return [
                '<code>' . sanitize($r['invoice_no']) . '</code>',
                sanitize($r['customer_name']),
                sanitize(date('d M Y', strtotime($r['sale_date']))),
                '<strong>' . formatCurrency($r['total_amount']) . '</strong>',
                renderStatusBadge($r['payment_status']),
            ];
        }, $stmt->fetchAll()),
        'empty' => 'No sales yet. Start with New Sale.',
    ];
} elseif ($businessType === 'product' && $role === 'storekeeper') {
    $stmt = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(stock_quantity * cost_price), 0) FROM products WHERE business_id = ?');
    $stmt->execute([$businessId]);
    [$productCount, $stockValue] = $stmt->fetch(PDO::FETCH_NUM);

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE business_id = ? AND stock_quantity <= min_stock_level');
    $stmt->execute([$businessId]);
    $lowCount = $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM suppliers WHERE business_id = ?');
    $stmt->execute([$businessId]);
    $supplierCount = $stmt->fetchColumn();

    $stats = [
        ['label' => 'Products', 'value' => number_format((int)$productCount), 'tone' => 'c-cyan'],
        ['label' => 'Stock Value', 'value' => $money($stockValue), 'tone' => 'c-violet'],
        ['label' => 'Low Stock', 'value' => number_format((int)$lowCount), 'tone' => $lowCount > 0 ? 'c-rose' : 'c-emerald'],
        ['label' => 'Suppliers', 'value' => number_format((int)$supplierCount), 'tone' => 'c-emerald'],
    ];

    $links = [
        ['Add Product', 'products.php', true],
        ['Stock & Inventory', 'inventory.php', false],
        ['New Purchase', 'purchases_create.php', false],
        ['Suppliers', 'suppliers.php', false],
    ];

    $stmt = $pdo->prepare('SELECT name, stock_quantity, min_stock_level FROM products
        WHERE business_id = ? AND stock_quantity <= min_stock_level
        ORDER BY (stock_quantity - min_stock_level) ASC LIMIT 6');
    $stmt->execute([$businessId]);
    $tables[] = [
        'title' => 'Low Stock Items',
        'columns' => ['Product', 'In Stock', 'Minimum'],
        'rows' => array_map(static function ($r) {
            return [
                sanitize($r['name']),
                '<strong>' . (float)$r['stock_quantity'] . '</strong>',
                (float)$r['min_stock_level'],
            ];
        }, $stmt->fetchAll()),
        'empty' => 'All products are above the minimum level.',
    ];

    $stmt = $pdo->prepare("SELECT p.reference_no, p.purchase_date, p.total_amount, p.status,
            COALESCE(s.name, 'Unknown supplier') AS supplier_name
        FROM purchases p LEFT JOIN suppliers s ON s.id = p.supplier_id AND s.business_id = p.business_id
        WHERE p.business_id = ? AND p.voided_at IS NULL ORDER BY p.id DESC LIMIT 6");
    $stmt->execute([$businessId]);
    $tables[] = [
        'title' => 'Recent Purchases',
        'columns' => ['Reference', 'Supplier', 'Date', 'Amount', 'Status'],
        'rows' => array_map(static function ($r) {
            return [
                '<code>' . sanitize($r['reference_no']) . '</code>',
                sanitize($r['supplier_name']),
                sanitize(date('d M Y', strtotime($r['purchase_date']))),
                '<strong>' . formatCurrency($r['total_amount']) . '</strong>',
                renderStatusBadge($r['status']),
            ];
        }, $stmt->fetchAll()),
        'empty' => 'No purchases yet.',
    ];
} elseif ($businessType === 'service' && $role === 'technician') {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM service_orders
        WHERE business_id = ? AND status IN ('Pending', 'In Progress')");
    $stmt->execute([$businessId]);
    $openJobs = $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE business_id = ? AND DATE(appointment_date) = ?');
    $stmt->execute([$businessId, $today]);
    $todayVisits = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM service_orders
        WHERE business_id = ? AND status = 'Completed' AND DATE_FORMAT(order_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')");
    $stmt->execute([$businessId]);
    $doneMonth = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM customers WHERE business_id = ?");
    $stmt->execute([$businessId]);
    $clientCount = $stmt->fetchColumn();

    $stats = [
        ['label' => 'Open Jobs', 'value' => number_format((int)$openJobs), 'tone' => 'c-amber'],
        ['label' => "Today's Visits", 'value' => number_format((int)$todayVisits), 'tone' => 'c-cyan'],
        ['label' => 'Completed This Month', 'value' => number_format((int)$doneMonth), 'tone' => 'c-emerald'],
        ['label' => 'Clients', 'value' => number_format((int)$clientCount), 'tone' => 'c-violet'],
    ];

    $links = [
        ['Appointments', 'appointments.php', true],
        ['Job Orders', 'service_orders.php', false],
        ['Clients', 'customers.php', false],
    ];

    $stmt = $pdo->prepare("SELECT a.appointment_no, a.appointment_date, a.duration_minutes, a.status,
            c.name AS customer_name, s.name AS service_name, st.name AS staff_name
        FROM appointments a
        JOIN customers c ON c.id = a.customer_id AND c.business_id = a.business_id
        JOIN services s ON s.id = a.service_id AND s.business_id = a.business_id
        LEFT JOIN service_staff st ON st.id = a.staff_id
        WHERE a.business_id = ? AND DATE(a.appointment_date) = ?
        ORDER BY a.appointment_date ASC LIMIT 8");
    $stmt->execute([$businessId, $today]);
    $tables[] = [
        'title' => "Today's Visits",
        'columns' => ['Time', 'Client', 'Service', 'Technician', 'Status'],
        'rows' => array_map(static function ($r) {
            return [
                '<strong>' . sanitize(date('H:i', strtotime($r['appointment_date']))) . '</strong>',
                sanitize($r['customer_name']),
                sanitize($r['service_name']),
                $r['staff_name'] ? sanitize($r['staff_name']) : '—',
                renderStatusBadge($r['status']),
            ];
        }, $stmt->fetchAll()),
        'empty' => 'No visits booked for today.',
    ];

    $stmt = $pdo->prepare("SELECT o.order_no, o.status, o.order_date, c.name AS customer_name
        FROM service_orders o JOIN customers c ON c.id = o.customer_id AND c.business_id = o.business_id
        WHERE o.business_id = ? AND o.status IN ('Pending', 'In Progress')
        ORDER BY o.id DESC LIMIT 6");
    $stmt->execute([$businessId]);
    $tables[] = [
        'title' => 'Open Jobs',
        'columns' => ['Job', 'Client', 'Date', 'Status'],
        'rows' => array_map(static function ($r) {
            return [
                '<code>' . sanitize($r['order_no']) . '</code>',
                sanitize($r['customer_name']),
                sanitize(date('d M Y', strtotime($r['order_date']))),
                renderStatusBadge($r['status']),
            ];
        }, $stmt->fetchAll()),
        'empty' => 'No open jobs.',
    ];
} elseif ($businessType === 'service' && $role === 'receptionist') {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE business_id = ? AND DATE(appointment_date) = ?');
    $stmt->execute([$businessId, $today]);
    $todayVisits = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM service_orders WHERE business_id = ? AND status IN ('Pending', 'In Progress')");
    $stmt->execute([$businessId]);
    $openJobs = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(amount - paid_amount), 0) FROM invoices
        WHERE business_id = ? AND voided_at IS NULL AND status <> 'Paid'");
    $stmt->execute([$businessId]);
    [$unpaidCount, $unpaidTotal] = $stmt->fetch(PDO::FETCH_NUM);

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE business_id = ?');
    $stmt->execute([$businessId]);
    $clientCount = $stmt->fetchColumn();

    $stats = [
        ['label' => "Today's Visits", 'value' => number_format((int)$todayVisits), 'tone' => 'c-cyan'],
        ['label' => 'Open Jobs', 'value' => number_format((int)$openJobs), 'tone' => 'c-amber'],
        ['label' => 'Unpaid Invoices', 'value' => $money($unpaidTotal), 'tone' => 'c-rose'],
        ['label' => 'Clients', 'value' => number_format((int)$clientCount), 'tone' => 'c-emerald'],
    ];

    $links = [
        ['New Job Order', 'orders_create.php', true],
        ['New Quote', 'quote_create.php', false],
        ['Invoices', 'invoices.php', false],
        ['Appointments', 'appointments.php', false],
    ];

    $stmt = $pdo->prepare("SELECT a.appointment_date, a.status, c.name AS customer_name, s.name AS service_name, st.name AS staff_name
        FROM appointments a
        JOIN customers c ON c.id = a.customer_id AND c.business_id = a.business_id
        JOIN services s ON s.id = a.service_id AND s.business_id = a.business_id
        LEFT JOIN service_staff st ON st.id = a.staff_id
        WHERE a.business_id = ? AND DATE(a.appointment_date) = ?
        ORDER BY a.appointment_date ASC LIMIT 8");
    $stmt->execute([$businessId, $today]);
    $tables[] = [
        'title' => "Today's Appointments",
        'columns' => ['Time', 'Client', 'Service', 'Technician', 'Status'],
        'rows' => array_map(static function ($r) {
            return [
                '<strong>' . sanitize(date('H:i', strtotime($r['appointment_date']))) . '</strong>',
                sanitize($r['customer_name']),
                sanitize($r['service_name']),
                $r['staff_name'] ? sanitize($r['staff_name']) : '—',
                renderStatusBadge($r['status']),
            ];
        }, $stmt->fetchAll()),
        'empty' => 'No appointments for today.',
    ];

    $stmt = $pdo->prepare("SELECT i.invoice_no, i.amount, i.paid_amount, i.status, i.due_date, c.name AS customer_name
        FROM invoices i JOIN customers c ON c.id = i.customer_id AND c.business_id = i.business_id
        WHERE i.business_id = ? AND i.voided_at IS NULL ORDER BY i.id DESC LIMIT 6");
    $stmt->execute([$businessId]);
    $tables[] = [
        'title' => 'Recent Invoices',
        'columns' => ['Invoice', 'Client', 'Due', 'Amount', 'Status'],
        'rows' => array_map(static function ($r) {
            return [
                '<code>' . sanitize($r['invoice_no']) . '</code>',
                sanitize($r['customer_name']),
                sanitize(date('d M Y', strtotime($r['due_date']))),
                '<strong>' . formatCurrency($r['amount']) . '</strong>',
                renderStatusBadge($r['status']),
            ];
        }, $stmt->fetchAll()),
        'empty' => 'No invoices yet.',
    ];
}

include __DIR__ . '/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="<?php echo $dashClass; ?>">

<div class="page-header">
    <div>
        <h1 class="page-title"><?php echo sanitize($roleInfo['title']); ?></h1>
        <p class="page-subtitle"><?php echo sanitize($businessName); ?> · <?php echo sanitize(date('l, d F Y')); ?></p>
    </div>
    <div class="qa-bar">
        <?php foreach ($links as $link): ?>
            <a href="<?php echo sanitize($link[1]); ?>" class="<?php echo $link[2] ? 'btn btn-primary btn-sm' : 'qa-chip'; ?>"><?php echo sanitize($link[0]); ?></a>
        <?php endforeach; ?>
    </div>
</div>

<div class="card" style="margin-bottom:14px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;">
        <div>
            <div style="font-size:.72rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#64748B;">Signed in as <?php echo sanitize($roleInfo['label']); ?></div>
            <div style="font-size:.9rem;color:#475569;margin-top:4px;"><?php echo sanitize($roleInfo['description']); ?></div>
        </div>
        <span class="badge badge-success"><?php echo sanitize($roleInfo['label']); ?> access</span>
    </div>
</div>

<div class="stats-grid">
    <?php foreach ($stats as $stat): ?>
        <div class="stat-card <?php echo sanitize($stat['tone']); ?>">
            <div>
                <div class="stat-title"><?php echo sanitize($stat['label']); ?></div>
                <div class="stat-value"><?php echo $stat['value']; ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php foreach ($tables as $table): ?>
<div class="card" style="margin-bottom:14px;">
    <h3 class="card-title" style="margin:0 0 10px;"><?php echo sanitize($table['title']); ?></h3>
    <div style="overflow-x:auto;">
        <table class="data-table">
            <thead>
                <tr>
                    <?php foreach ($table['columns'] as $column): ?>
                        <th><?php echo sanitize($column); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($table['rows'])): ?>
                    <tr><td colspan="<?php echo count($table['columns']); ?>" style="text-align:center;color:var(--text-muted);"><?php echo sanitize($table['empty']); ?></td></tr>
                <?php else: ?>
                    <?php foreach ($table['rows'] as $row): ?>
                        <tr>
                            <?php foreach ($row as $cell): ?>
                                <td><?php echo $cell; ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

</div><!-- /.dash -->

<?php include __DIR__ . '/footer.php'; ?>
