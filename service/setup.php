<?php
/**
 * Dizoora ERP - First time setup guide (Service workspace)
 *
 * Shows the correct start order for a new service business: services,
 * clients, appointments, the first job order and the first invoice.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('service');

$pdo = getDBConnection('service');

function ssetup_count(PDO $pdo, string $sql, int $businessId): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$businessId]);
    return (int)$stmt->fetchColumn();
}

$counts = [
    'services'     => ssetup_count($pdo, 'SELECT COUNT(*) FROM services WHERE business_id = ?', (int)$businessId),
    'customers'    => ssetup_count($pdo, 'SELECT COUNT(*) FROM customers WHERE business_id = ?', (int)$businessId),
    'appointments' => ssetup_count($pdo, 'SELECT COUNT(*) FROM appointments WHERE business_id = ?', (int)$businessId),
    'orders'       => ssetup_count($pdo, 'SELECT COUNT(*) FROM service_orders WHERE business_id = ?', (int)$businessId),
    'invoices'     => ssetup_count($pdo, 'SELECT COUNT(*) FROM invoices WHERE business_id = ?', (int)$businessId),
    'expenses'     => ssetup_count($pdo, 'SELECT COUNT(*) FROM expenses WHERE business_id = ?', (int)$businessId),
];

$steps = [
    [
        'title' => 'Add your services',
        'hint' => 'A service is the work you sell, for example an audit or a monthly support plan. Set a price and a duration in minutes.',
        'link' => 'services.php',
        'cta' => 'Add Service',
        'done' => $counts['services'] > 0,
        'value' => $counts['services'] . ' service(s)',
    ],
    [
        'title' => 'Add your clients',
        'hint' => 'A client is the person or company you work for. Job orders, invoices and appointments use the client record.',
        'link' => 'customers.php',
        'cta' => 'Add Client',
        'done' => $counts['customers'] > 0,
        'value' => $counts['customers'] . ' client(s)',
    ],
    [
        'title' => 'Book your first appointment',
        'hint' => 'An appointment holds a date, a time, a client and a service. Use it for meetings and on-site visits.',
        'link' => 'appointments.php',
        'cta' => 'Book Appointment',
        'done' => $counts['appointments'] > 0,
        'value' => $counts['appointments'] . ' appointment(s)',
    ],
    [
        'title' => 'Create your first service order',
        'hint' => 'A service order is the job itself. Add one or more services, then track the status from Pending to Completed.',
        'link' => 'orders_create.php',
        'cta' => 'New Service Order',
        'done' => $counts['orders'] > 0,
        'value' => $counts['orders'] . ' job order(s)',
    ],
    [
        'title' => 'Create your first invoice',
        'hint' => 'An invoice asks the client to pay. Enter the amount received now to track part payments.',
        'link' => 'invoices.php',
        'cta' => 'New Invoice',
        'done' => $counts['invoices'] > 0,
        'value' => $counts['invoices'] . ' invoice(s)',
    ],
    [
        'title' => 'Record your first expense',
        'hint' => 'Add the money you spend, for example rent, hosting or travel. Expenses lower your profit in the reports.',
        'link' => 'expenses.php',
        'cta' => 'Log Expense',
        'done' => $counts['expenses'] > 0,
        'value' => $counts['expenses'] . ' expense(s)',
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

<style>
/* Compact setup page, same light card look as the other service pages. */
.setup-page {
    --setup-line: #E2E8F0;
    --setup-navy: #0F172A;
    --setup-muted: #64748B;
    --setup-teal: #14B8A6;
    --setup-tint: #F8FAFC;
}
.setup-page .page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin: 0 0 10px 0;
    padding: 10px 14px;
    background: linear-gradient(90deg, #F0FDFA 0%, #FFFFFF 45%);
    border: 1px solid var(--setup-line);
    border-left: 4px solid var(--setup-teal);
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, .06);
}
.setup-page .page-title { margin: 0; font-size: 1.2rem; font-weight: 800; color: var(--setup-navy); }
.setup-page .page-subtitle { margin: 2px 0 0; font-size: .8rem; color: var(--setup-muted); }
.setup-page .page-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.setup-page .setup-progress {
    height: 9px;
    width: 100%;
    max-width: 460px;
    background: var(--setup-line);
    border-radius: 999px;
    overflow: hidden;
}
.setup-page .setup-progress span {
    display: block;
    height: 100%;
    background: linear-gradient(90deg, #14B8A6, #0D9488);
    border-radius: 999px;
    transition: width .3s ease;
}
.setup-page .setup-list { display: grid; gap: 12px; }
.setup-page .setup-step {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 14px 16px;
    background: #FFFFFF;
    border: 1px solid var(--setup-line);
    border-radius: 10px;
}
.setup-page .setup-step.done { background: #F0FDFA; border-color: #99F6E4; }
.setup-page .setup-num {
    flex: 0 0 auto;
    width: 30px;
    height: 30px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--setup-line);
    color: #334155;
    font-weight: 700;
    font-size: .85rem;
}
.setup-page .setup-step.done .setup-num { background: #0D9488; color: #FFFFFF; }
.setup-page .setup-body { flex: 1; min-width: 0; }
.setup-page .setup-name { margin: 0 0 3px; font-weight: 700; color: var(--setup-navy); }
.setup-page .setup-hint { margin: 0; font-size: .85rem; color: var(--setup-muted); }
.setup-page .setup-step .btn { flex: 0 0 auto; }
.setup-page .setup-banner { margin-bottom: 16px; }
@media (max-width: 720px) {
    .setup-page .setup-step { flex-wrap: wrap; }
    .setup-page .setup-step .btn { width: 100%; justify-content: center; }
}
</style>

<div class="setup-page">

<div class="page-header">
    <div>
        <h1 class="page-title">Setup Guide</h1>
        <p class="page-subtitle">Follow these steps to start work with your services, clients and billing</p>
    </div>
    <div class="page-actions">
        <a href="dashboard.php" class="btn btn-secondary">Skip to Dashboard</a>
        <?php if ($nextStep): ?>
            <a href="<?php echo $nextStep['link']; ?>" class="btn btn-primary">Next: <?php echo sanitize($nextStep['cta']); ?></a>
        <?php endif; ?>
    </div>
</div>

<?php echo displayFlash(); ?>

<div class="card setup-banner">
    <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:10px;">
        <div>
            <h3 class="card-title" style="margin:0 0 4px 0;">Workspace progress</h3>
            <p style="margin:0; font-size:0.9rem; color:#64748B;">
                <?php echo $doneSteps; ?> of <?php echo $totalSteps; ?> steps done.
                <?php if ($percent === 100): ?>
                    Your workspace is ready. Reports and the ledger now show real numbers.
                <?php else: ?>
                    You can do the steps in any order. The first two give the best start.
                <?php endif; ?>
            </p>
        </div>
        <div style="font-size:1.6rem; font-weight:700; color:#0D9488;"><?php echo $percent; ?>%</div>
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
                <p class="setup-hint" style="margin-top:6px; color:#475569;"><?php echo sanitize($step['value']); ?></p>
            </div>
            <a href="<?php echo $step['link']; ?>" class="btn <?php echo $step['done'] ? 'btn-secondary' : 'btn-primary'; ?> btn-sm">
                <?php echo $step['done'] ? 'Open' : sanitize($step['cta']); ?>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="card" style="margin-top: 18px;">
    <h3 class="card-title" style="margin:0 0 6px 0;">After the first invoice</h3>
    <p style="margin:0 0 8px 0; font-size:0.9rem; color:#475569;">
        Check Reports &amp; Analytics for revenue, job status, client balances and profit. Print or export any report.
        The Accounting &amp; Finance pages show the ledger behind every document.
    </p>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <a href="reports.php" class="btn btn-secondary btn-sm">Open Reports</a>
        <a href="../finance/dashboard.php" class="btn btn-secondary btn-sm">Open Finance</a>
    </div>
</div>

</div><!-- /.setup-page -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
