<?php
/**
 * Dizoora ERP - Customer Account Statement (printable)
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';
$settings = finance_settings($pdo, $businessId);

$customerId = (int)($_GET['customer_id'] ?? 0);
$from = finance_valid_date($_GET['from'] ?? '2000-01-01', '2000-01-01');
$to = finance_valid_date($_GET['to'] ?? date('Y-m-d'));
if ($from > $to) {
    [$from, $to] = [$to, $from];
}

$stmt = $businessType === 'product'
    ? $pdo->prepare("SELECT * FROM customers WHERE id = ? AND business_id = ?")
    : $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute($businessType === 'product' ? [$customerId, $businessId] : [$customerId]);
$customer = $stmt->fetch();

$statement = ['entries' => [], 'balance' => 0.0, 'customer' => $customer];
$opening = 0.0;
$rows = [];
$closing = 0.0;

if ($customer) {
    $statement = finance_customer_statement($pdo, $businessId, $businessType, $customerId);
    foreach ($statement['entries'] as $entry) {
        if ($entry['doc_date'] < $from) {
            $opening += (float)$entry['debit'] - (float)$entry['credit'];
        } elseif ($entry['doc_date'] <= $to) {
            $rows[] = $entry;
        }
    }
    $closing = $opening;
    foreach ($rows as $index => $entry) {
        $closing += (float)$entry['debit'] - (float)$entry['credit'];
        $rows[$index]['balance'] = $closing;
    }
}

$stmt = $pdo->prepare("SELECT * FROM businesses WHERE id = ? LIMIT 1");
$stmt->execute([$businessId]);
$business = $stmt->fetch() ?: [
    'business_name' => $_SESSION['business_name'] ?? 'Business',
    'address' => '',
    'phone' => '',
];

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('receivables'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Customer Statement</h1>
        <p class="page-subtitle">Account history you can print or save as PDF</p>
    </div>
    <div style="display: flex; gap: 8px;">
        <a href="receivables.php" class="btn btn-secondary">Back</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">Print / PDF</button>
    </div>
</div>

<div class="card no-print" style="margin-bottom: 10px;">
    <form action="statement.php" method="GET" class="fin-filter">
        <input type="hidden" name="customer_id" value="<?php echo $customerId; ?>">
        <div class="form-group">
            <label class="form-label">Customer</label>
            <select name="customer_id" class="form-control" onchange="this.form.submit()" style="min-width: 220px;">
                <?php
                $listStmt = $businessType === 'product'
                    ? $pdo->prepare("SELECT id, name FROM customers WHERE business_id = ? ORDER BY name ASC")
                    : $pdo->prepare("SELECT id, name FROM customers ORDER BY name ASC");
                $listStmt->execute($businessType === 'product' ? [$businessId] : []);
                foreach ($listStmt->fetchAll() as $option):
                ?>
                    <option value="<?php echo (int)$option['id']; ?>" <?php echo ((int)$option['id'] === $customerId) ? 'selected' : ''; ?>>
                        <?php echo sanitize($option['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">From</label>
            <input type="date" name="from" class="form-control" value="<?php echo $from; ?>">
        </div>
        <div class="form-group">
            <label class="form-label">To</label>
            <input type="date" name="to" class="form-control" value="<?php echo $to; ?>">
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Apply</button>
    </form>
</div>

<?php if (!$customer): ?>
    <div class="card"><p class="fin-empty">Choose a customer to build a statement.</p></div>
<?php else: ?>

    <div class="fin-print-head">
        <h1><?php echo sanitize($business['business_name']); ?></h1>
        <p><?php echo sanitize($business['address'] ?? ''); ?><?php echo !empty($business['phone']) ? ' · ' . sanitize($business['phone']) : ''; ?></p>
    </div>

    <div class="fin-statement-meta">
        <div>
            <h2><?php echo sanitize($customer['name']); ?></h2>
            <p>
                <?php echo sanitize($customer['email'] ?? ''); ?>
                <?php echo !empty($customer['phone']) ? ' · ' . sanitize($customer['phone']) : ''; ?>
            </p>
            <p><?php echo sanitize($customer['address'] ?? ''); ?></p>
        </div>
        <div style="text-align: right;">
            <p><strong>Statement period</strong></p>
            <p><?php echo date('M d, Y', strtotime($from)); ?> – <?php echo date('M d, Y', strtotime($to)); ?></p>
            <p><strong>Balance due: <?php echo formatCurrency($closing); ?></strong></p>
        </div>
    </div>

    <div class="card" style="padding: 0;">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Reference</th>
                        <th>Description</th>
                        <th class="fin-num">Debit</th>
                        <th class="fin-num">Credit</th>
                        <th class="fin-num">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="fin-subtotal-row">
                        <td colspan="5">Opening balance</td>
                        <td class="fin-num"><?php echo formatCurrency($opening); ?></td>
                    </tr>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="6" class="fin-empty">No transactions in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $entry): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($entry['doc_date'])); ?></td>
                                <td><code><?php echo sanitize($entry['ref']); ?></code></td>
                                <td><?php echo sanitize($entry['kind']); ?></td>
                                <td class="fin-num"><?php echo (float)$entry['debit'] > 0 ? formatCurrency($entry['debit']) : '—'; ?></td>
                                <td class="fin-num"><?php echo (float)$entry['credit'] > 0 ? formatCurrency($entry['credit']) : '—'; ?></td>
                                <td class="fin-num"><?php echo formatCurrency($entry['balance']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr class="fin-total-row">
                        <td colspan="5">Closing balance</td>
                        <td class="fin-num"><?php echo formatCurrency($closing); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="fin-note no-print">
        Use Print / PDF to save this statement. The browser print dialog hides the sidebar, header and filters.
    </div>

<?php endif; ?>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
