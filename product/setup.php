<?php
/**
 * Dizoora ERP - First time setup guide (Product workspace)
 *
 * Shows the correct start order for a new business: units, categories,
 * products, people, stock, then the first purchase and sale.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/module_helper.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
sp_ensure_schema($pdo);
sp_ensure_default_units($pdo, (int)$businessId);

function setup_count(PDO $pdo, string $sql, int $businessId): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$businessId]);
    return (int)$stmt->fetchColumn();
}

$counts = [
    'units'      => setup_count($pdo, 'SELECT COUNT(*) FROM units WHERE business_id = ?', (int)$businessId),
    'categories' => setup_count($pdo, 'SELECT COUNT(*) FROM categories WHERE business_id = ?', (int)$businessId),
    'products'   => setup_count($pdo, 'SELECT COUNT(*) FROM products WHERE business_id = ?', (int)$businessId),
    'stock'      => setup_count($pdo, 'SELECT COUNT(*) FROM products WHERE business_id = ? AND stock_quantity > 0', (int)$businessId),
    'suppliers'  => setup_count($pdo, 'SELECT COUNT(*) FROM suppliers WHERE business_id = ?', (int)$businessId),
    'customers'  => setup_count($pdo, 'SELECT COUNT(*) FROM customers WHERE business_id = ?', (int)$businessId),
    'purchases'  => setup_count($pdo, 'SELECT COUNT(*) FROM purchases WHERE business_id = ?', (int)$businessId),
    'sales'      => setup_count($pdo, 'SELECT COUNT(*) FROM sales WHERE business_id = ?', (int)$businessId),
];

$steps = [
    [
        'title' => 'Check your units',
        'hint' => 'A unit tells you how you count stock: pcs, box, kg. Nine common units are already added. Add more only if you need them.',
        'link' => 'units.php',
        'cta' => 'Open Units',
        'done' => $counts['units'] > 0,
        'value' => $counts['units'] . ' unit(s)',
    ],
    [
        'title' => 'Create your categories',
        'hint' => 'Categories group similar products, for example Electronics or Office Supplies. Reports and filters use them.',
        'link' => 'categories.php',
        'cta' => 'Add Category',
        'done' => $counts['categories'] > 0,
        'value' => $counts['categories'] . ' category(ies)',
    ],
    [
        'title' => 'Add your suppliers',
        'hint' => 'A supplier is the company you buy from. You need at least one before you can record a purchase.',
        'link' => 'suppliers.php',
        'cta' => 'Add Supplier',
        'done' => $counts['suppliers'] > 0,
        'value' => $counts['suppliers'] . ' supplier(s)',
    ],
    [
        'title' => 'Add your customers',
        'hint' => 'A customer is the person or company you sell to. You can also sell to a walk-in customer without a record.',
        'link' => 'customers.php',
        'cta' => 'Add Customer',
        'done' => $counts['customers'] > 0,
        'value' => $counts['customers'] . ' customer(s)',
    ],
    [
        'title' => 'Create your products',
        'hint' => 'Each product needs an SKU, a name, a category and a base unit. Set cost price, selling price and the minimum stock alert.',
        'link' => 'products.php',
        'cta' => 'Add Product',
        'done' => $counts['products'] > 0,
        'value' => $counts['products'] . ' product(s)',
    ],
    [
        'title' => 'Set your opening stock',
        'hint' => 'Enter the stock you have on hand today. You can type it in the product form, or adjust it later from Stock & Inventory.',
        'link' => 'inventory.php',
        'cta' => 'Set Stock',
        'done' => $counts['stock'] > 0,
        'value' => $counts['stock'] . ' product(s) with stock',
    ],
    [
        'title' => 'Record your first purchase',
        'hint' => 'A purchase adds stock and records what you owe the supplier. Use it when goods arrive.',
        'link' => 'purchases_create.php',
        'cta' => 'New Purchase',
        'done' => $counts['purchases'] > 0,
        'value' => $counts['purchases'] . ' purchase(s)',
    ],
    [
        'title' => 'Make your first sale',
        'hint' => 'A sale lowers stock and creates an invoice. Enter the amount received now to track part payments.',
        'link' => 'sales_create.php',
        'cta' => 'New Sale',
        'done' => $counts['sales'] > 0,
        'value' => $counts['sales'] . ' sale(s)',
    ],
];

$totalSteps = count($steps);
$doneSteps = 0;
$nextStep = null;
foreach ($steps as $step) {
    if ($step['done']) {
        $doneSteps++;
    } elseif ($nextStep === null) {
        $nextStep = $step;
    }
}
$percent = $totalSteps > 0 ? (int)round(($doneSteps / $totalSteps) * 100) : 0;

$pageTitle = 'Setup Guide';
include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-teal">

<div class="page-header">
    <div>
        <h1 class="page-title">Setup Guide</h1>
        <p class="page-subtitle">Follow these steps to start work with your stock, buying and selling</p>
    </div>
    <div class="page-actions">
        <a href="dashboard.php" class="btn btn-secondary">Skip to Dashboard</a>
        <?php if ($nextStep): ?>
            <a href="<?php echo $nextStep['link']; ?>" class="btn btn-primary">Next: <?php echo sanitize($nextStep['cta']); ?></a>
        <?php endif; ?>
    </div>
</div>

<?php echo displayFlash(); ?>

<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:10px;">
        <div>
            <h3 class="card-title" style="margin:0 0 4px 0;">Workspace progress</h3>
            <p style="margin:0; font-size:0.9rem; color:var(--text-muted);">
                <?php echo $doneSteps; ?> of <?php echo $totalSteps; ?> steps done.
                <?php if ($percent === 100): ?>
                    Your workspace is ready. Reports and the ledger now show real numbers.
                <?php else: ?>
                    You can do the steps in any order. The first four give the best start.
                <?php endif; ?>
            </p>
        </div>
        <div style="font-size:1.6rem; font-weight:700; color:var(--pg-teal);"><?php echo $percent; ?>%</div>
    </div>
    <div class="setup-progress"><span style="width: <?php echo $percent; ?>%;"></span></div>
</div>

<div class="setup-list">
    <?php foreach ($steps as $index => $step): ?>
        <div class="setup-step <?php echo $step['done'] ? 'done' : ''; ?>">
            <div class="setup-num">
                <?php echo $step['done'] ? '&#10003;' : ($index + 1); ?>
            </div>
            <div class="setup-body">
                <p class="setup-name">
                    <?php echo sanitize($step['title']); ?>
                    <?php if ($step['done']): ?>
                        <span class="badge badge-success" style="margin-left:6px;">Done</span>
                    <?php elseif ($nextStep && $nextStep['title'] === $step['title']): ?>
                        <span class="badge badge-warning" style="margin-left:6px;">Do this next</span>
                    <?php endif; ?>
                </p>
                <p class="setup-hint"><?php echo sanitize($step['hint']); ?></p>
                <p class="setup-hint" style="margin-top:6px; color:var(--text-secondary);"><?php echo sanitize($step['value']); ?></p>
            </div>
            <a href="<?php echo $step['link']; ?>" class="btn <?php echo $step['done'] ? 'btn-secondary' : 'btn-primary'; ?> btn-sm">
                <?php echo $step['done'] ? 'Open' : sanitize($step['cta']); ?>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="card" style="margin-top: 20px;">
    <h3 class="card-title" style="margin:0 0 6px 0;">After the first sale</h3>
    <p style="margin:0 0 6px 0; font-size:0.9rem; color:var(--text-secondary);">
        Check Reports &amp; Analytics for sales, stock, receivables and profit. Print or export any report.
    </p>
    <a href="reports.php" class="btn btn-secondary btn-sm">Open Reports</a>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
