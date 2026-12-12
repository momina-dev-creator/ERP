<?php
/**
 * Dizoora ERP - Service Enterprise Dashboard
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
svc_ensure_schema($pdo);
require_once __DIR__ . '/../includes/roles.php';
$role = current_role();
if (!in_array($role, ['owner', 'manager'], true)) {
    require __DIR__ . '/../includes/role_dashboard.php';
    exit();
}

// Every statistic below is scoped to the signed-in business.
$scoped = static function (string $sql) use ($pdo, $businessId) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([(int)$businessId]);
    return $stmt;
};

// Calculate Statistics
$totalServices = $scoped("SELECT COUNT(*) FROM services WHERE business_id = ?")->fetchColumn();
$totalCustomers = $scoped("SELECT COUNT(*) FROM customers WHERE business_id = ?")->fetchColumn();
$totalOrders = $scoped("SELECT COUNT(*) FROM service_orders WHERE business_id = ?")->fetchColumn();
$pendingJobs = $scoped("SELECT COUNT(*) FROM service_orders WHERE business_id = ? AND status IN ('Pending', 'In Progress')")->fetchColumn();
$completedJobs = $scoped("SELECT COUNT(*) FROM service_orders WHERE business_id = ? AND status = 'Completed'")->fetchColumn();

$totalRevenue = $scoped("SELECT COALESCE(SUM(total_amount), 0) FROM service_orders WHERE business_id = ? AND payment_status = 'Paid'")->fetchColumn();
$totalExpenses = $scoped("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ?")->fetchColumn();
$outstandingPayments = $scoped("SELECT COALESCE(SUM(amount - paid_amount), 0) FROM invoices WHERE business_id = ? AND status != 'Paid' AND voided_at IS NULL")->fetchColumn();

// Fetch Pending/Active Jobs
$stmtActiveJobs = $scoped("SELECT o.*, c.name as customer_name FROM service_orders o JOIN customers c ON o.customer_id = c.id WHERE o.business_id = ? AND o.status IN ('Pending', 'In Progress') ORDER BY o.id DESC LIMIT 5");
$activeJobs = $stmtActiveJobs->fetchAll();

// Fetch Upcoming Appointments
$stmtAppointments = $scoped("SELECT a.*, c.name as customer_name, s.name as service_name FROM appointments a JOIN customers c ON a.customer_id = c.id JOIN services s ON a.service_id = s.id WHERE a.business_id = ? ORDER BY a.appointment_date ASC LIMIT 5");
$upcomingAppointments = $stmtAppointments->fetchAll();

// Real monthly series (last 6 months) for the revenue vs expenses chart
$revenueSeries = getMonthlySeries($pdo, 'service_orders', 'order_date', 'total_amount', 6, "payment_status = 'Paid'");
$expenseSeries = getMonthlySeries($pdo, 'expenses', 'expense_date', 'amount');

// Job status distribution
$statusCounts = $scoped("SELECT status, COUNT(*) FROM service_orders WHERE business_id = ? GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$cntPending = (int)($statusCounts['Pending'] ?? 0);
$cntProgress = (int)($statusCounts['In Progress'] ?? 0);
$cntCompleted = (int)($statusCounts['Completed'] ?? 0);
$cntCancelled = (int)($statusCounts['Cancelled'] ?? 0);

// Top services by revenue
$topServices = $scoped("SELECT s.name, COALESCE(SUM(oi.subtotal), 0) AS revenue
    FROM order_items oi
    JOIN service_orders o ON o.id = oi.order_id
    JOIN services s ON s.id = oi.service_id
    WHERE o.business_id = ? AND s.business_id = o.business_id
    GROUP BY s.id, s.name ORDER BY revenue DESC LIMIT 5")->fetchAll();

// Job order count per month, last 6 months (second charts row).
$jobSeries = ['labels' => [], 'values' => []];
$jobKeys = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime(date('Y-m-01') . " -$i month");
    $jobKeys[] = date('Y-m', $ts);
    $jobSeries['labels'][] = date('M', $ts);
}
$stmt = $pdo->prepare("SELECT DATE_FORMAT(order_date, '%Y-%m') AS ym, COUNT(*) AS total
    FROM service_orders WHERE business_id = ? AND order_date >= ? GROUP BY ym");
$stmt->execute([(int)$businessId, $jobKeys[0] . '-01']);
$jobMap = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
foreach ($jobKeys as $k) {
    $jobSeries['values'][] = (int)($jobMap[$k] ?? 0);
}

// Top clients by order value.
$stmt = $pdo->prepare("SELECT c.name AS label, ROUND(SUM(o.total_amount), 2) AS value
    FROM service_orders o
    JOIN customers c ON c.id = o.customer_id AND c.business_id = o.business_id
    WHERE o.business_id = ? AND o.status <> 'Cancelled'
    GROUP BY c.id, c.name ORDER BY value DESC LIMIT 6");
$stmt->execute([(int)$businessId]);
$topClients = $stmt->fetchAll();

// Invoice status counts.
$stmt = $pdo->prepare("SELECT status, COUNT(*) FROM invoices WHERE business_id = ? AND voided_at IS NULL GROUP BY status");
$stmt->execute([(int)$businessId]);
$invoiceStatus = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$invPaid = (int)($invoiceStatus['Paid'] ?? 0);
$invPart = (int)($invoiceStatus['Partially Paid'] ?? 0);
$invUnpaid = (int)($invoiceStatus['Unpaid'] ?? 0);

$chartPalette = ['#0EA5E9', '#8B5CF6', '#F59E0B', '#10B981', '#F43F5E', '#14B8A6'];

// Extra insights: category revenue, debtor list, appointment status, contract cycles, team load.
$stmt = $pdo->prepare("SELECT COALESCE(sc.name, 'Uncategorized') AS label, ROUND(SUM(oi.subtotal), 2) AS value
    FROM order_items oi
    JOIN service_orders o ON o.id = oi.order_id
    JOIN services sv ON sv.id = oi.service_id
    LEFT JOIN service_categories sc ON sc.id = sv.category_id AND sc.business_id = sv.business_id
    WHERE o.business_id = ? AND o.status <> 'Cancelled'
    GROUP BY sc.id, sc.name ORDER BY value DESC LIMIT 6");
$stmt->execute([(int)$businessId]);
$revenueByCategory = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT c.name AS label, ROUND(SUM(i.amount - i.paid_amount), 2) AS value
    FROM invoices i
    JOIN customers c ON c.id = i.customer_id AND c.business_id = i.business_id
    WHERE i.business_id = ? AND i.voided_at IS NULL AND i.status <> 'Paid'
    GROUP BY c.id, c.name HAVING value > 0 ORDER BY value DESC LIMIT 6");
$stmt->execute([(int)$businessId]);
$outstandingByClient = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT status, COUNT(*) FROM appointments WHERE business_id = ? GROUP BY status');
$stmt->execute([(int)$businessId]);
$aptCounts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$aptScheduled = (int)($aptCounts['Scheduled'] ?? 0);
$aptConfirmed = (int)($aptCounts['Confirmed'] ?? 0);
$aptCompleted = (int)($aptCounts['Completed'] ?? 0);
$aptCancelledCount = (int)($aptCounts['Cancelled'] ?? 0);

$stmt = $pdo->prepare("SELECT billing_cycle, COUNT(*) FROM service_contracts WHERE business_id = ? AND status = 'Active' GROUP BY billing_cycle");
$stmt->execute([(int)$businessId]);
$cycleCounts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$cycleMonthly = (int)($cycleCounts['Monthly'] ?? 0);
$cycleQuarterly = (int)($cycleCounts['Quarterly'] ?? 0);
$cycleYearly = (int)($cycleCounts['Yearly'] ?? 0);

$stmt = $pdo->prepare("SELECT st.name AS label, COUNT(o.id) AS value
    FROM service_orders o
    JOIN service_staff st ON st.id = o.staff_id
    WHERE o.business_id = ? AND o.status <> 'Cancelled'
    GROUP BY st.id, st.name ORDER BY value DESC LIMIT 6");
$stmt->execute([(int)$businessId]);
$teamWorkload = $stmt->fetchAll();

// First-time setup progress: services, clients, first job order and first invoice.
$totalInvoices = $scoped("SELECT COUNT(*) FROM invoices WHERE business_id = ? AND voided_at IS NULL")->fetchColumn();
$setupSteps = [
    ['done' => (int)$totalServices > 0, 'label' => 'Add your services'],
    ['done' => (int)$totalCustomers > 0, 'label' => 'Add your clients'],
    ['done' => (int)$totalOrders > 0, 'label' => 'Create your first job order'],
    ['done' => (int)$totalInvoices > 0, 'label' => 'Create your first invoice'],
];
$setupDone = 0;
$setupNext = '';
foreach ($setupSteps as $setupStep) {
    if ($setupStep['done']) {
        $setupDone++;
    } elseif ($setupNext === '') {
        $setupNext = $setupStep['label'];
    }
}
$setupPercent = (int)round(($setupDone / count($setupSteps)) * 100);

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

include __DIR__ . '/../includes/header.php';
?>

<div class="dash">

<div class="page-header">
    <div>
        <h1 class="page-title">Service Enterprise Overview</h1>
        <p class="page-subtitle">Service orders, job status, appointments &amp; billing analytics</p>
    </div>

    <div class="qa-bar">
        <a href="services.php" class="qa-chip">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add Service
        </a>
        <a href="appointments.php" class="qa-chip">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            Appointments
        </a>
        <a href="invoices.php" class="qa-chip">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
            Client Invoices
        </a>
        <a href="orders_create.php" class="btn btn-primary btn-sm">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Create Service Order
        </a>
    </div>
</div>

<?php if ($setupPercent < 100): ?>
<div class="card" style="margin-bottom:14px;">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:14px; flex-wrap:wrap; margin-bottom:8px;">
        <div>
            <h3 class="card-title" style="margin:0 0 4px 0;">Finish your setup</h3>
            <p style="margin:0; font-size:0.85rem; color:#64748B;">
                <?php echo $setupDone; ?> of <?php echo count($setupSteps); ?> steps done. Next: <?php echo sanitize($setupNext); ?>.
            </p>
        </div>
        <div style="display:flex; align-items:center; gap:12px;">
            <strong style="font-size:1.2rem; color:#0D9488;"><?php echo $setupPercent; ?>%</strong>
            <a href="setup.php" class="btn btn-primary btn-sm">Open Setup Guide</a>
        </div>
    </div>
    <div style="height:8px; background:#E2E8F0; border-radius:999px; overflow:hidden;">
        <span style="display:block; height:100%; width:<?php echo $setupPercent; ?>%; background:linear-gradient(90deg,#14B8A6,#0D9488);"></span>
    </div>
</div>
<?php endif; ?>

<!-- Stats Cards Grid -->
<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Collected Revenue</div>
            <div class="stat-value"><?php echo formatCurrency($totalRevenue); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>

    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Pending Job Orders</div>
            <div class="stat-value"><?php echo number_format($pendingJobs); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
    </div>

    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Completed Jobs</div>
            <div class="stat-value"><?php echo number_format($completedJobs); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
    </div>

    <div class="stat-card c-rose">
        <div>
            <div class="stat-title">Outstanding Unpaid</div>
            <div class="stat-value"><?php echo formatCurrency($outstandingPayments); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
        </div>
    </div>

    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Active Clients</div>
            <div class="stat-value"><?php echo number_format($totalCustomers); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </div>
    </div>
</div>

<!-- Charts row -->
<div class="dashboard-grid three">
    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Revenue vs Expenses &middot; last 6 months</h3>
            <div class="chart-legend">
                <span><i style="--dot: var(--c-cyan)"></i>Revenue</span>
                <span><i style="--dot: var(--c-amber)"></i>Expenses</span>
            </div>
        </div>
        <div class="chart-container">
            <canvas id="serviceRevenueChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Job Status Distribution</h3>
        </div>
        <div class="chart-container donut">
            <canvas id="serviceStatusChart"></canvas>
        </div>
        <div class="legend-list">
            <div class="legend-row"><span><i class="legend-dot" style="--dot: var(--c-amber)"></i>Pending</span><strong><?php echo $cntPending; ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: var(--c-cyan)"></i>In Progress</span><strong><?php echo $cntProgress; ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: var(--c-emerald)"></i>Completed</span><strong><?php echo $cntCompleted; ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: var(--c-rose)"></i>Cancelled</span><strong><?php echo $cntCancelled; ?></strong></div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Top Services by Revenue</h3>
        </div>
        <div class="chart-container">
            <canvas id="serviceTopChart"></canvas>
        </div>
    </div>
</div>

<!-- Second charts row -->
<div class="dashboard-grid three">
    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Job Orders &middot; last 6 months</h3>
            <div class="chart-legend">
                <span><i style="--dot: var(--c-cyan)"></i>Job orders</span>
            </div>
        </div>
        <div class="chart-container">
            <canvas id="serviceJobsChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Top Clients by Revenue</h3>
        </div>
        <div class="chart-container">
            <canvas id="serviceClientsChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Invoice Status</h3>
        </div>
        <div class="chart-container donut">
            <canvas id="serviceInvoiceChart"></canvas>
        </div>
        <div class="legend-list">
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #10B981"></i>Paid</span><strong><?php echo $invPaid; ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #F59E0B"></i>Partially Paid</span><strong><?php echo $invPart; ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #F43F5E"></i>Unpaid</span><strong><?php echo $invUnpaid; ?></strong></div>
        </div>
    </div>
</div>

<!-- Extra insights -->
<div class="dashboard-grid three">
    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Revenue by Service Category</h3>
        </div>
        <div class="chart-container">
            <canvas id="serviceCategoryChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Outstanding by Client</h3>
        </div>
        <div class="chart-container">
            <canvas id="serviceDebtorsChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Appointments by Status</h3>
        </div>
        <div class="chart-container donut">
            <canvas id="serviceAptChart"></canvas>
        </div>
        <div class="legend-list">
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #0EA5E9"></i>Scheduled</span><strong><?php echo $aptScheduled; ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #10B981"></i>Confirmed</span><strong><?php echo $aptConfirmed; ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #8B5CF6"></i>Completed</span><strong><?php echo $aptCompleted; ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #F43F5E"></i>Cancelled</span><strong><?php echo $aptCancelledCount; ?></strong></div>
        </div>
    </div>
</div>

<div class="grid-2col">
    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Contracts by Billing Cycle</h3>
        </div>
        <div class="chart-container donut">
            <canvas id="serviceCycleChart"></canvas>
        </div>
        <div class="legend-list">
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #0EA5E9"></i>Monthly</span><strong><?php echo $cycleMonthly; ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #8B5CF6"></i>Quarterly</span><strong><?php echo $cycleQuarterly; ?></strong></div>
            <div class="legend-row"><span><i class="legend-dot" style="--dot: #14B8A6"></i>Yearly</span><strong><?php echo $cycleYearly; ?></strong></div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Team Workload by Jobs</h3>
        </div>
        <div class="chart-container">
            <canvas id="serviceTeamChart"></canvas>
        </div>
    </div>
</div>

<!-- Bottom Grid: Active Service Jobs & Appointments -->
<div class="grid-2col">

    <!-- Active Jobs Card -->
    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Active / Pending Job Orders</h3>
            <a href="service_orders.php" class="card-link">View All Jobs &rarr;</a>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Client</th>
                        <th>Amount</th>
                        <th>Job Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($activeJobs)): ?>
                        <tr><td colspan="4" style="text-align: center; color: var(--text-muted);">No active pending service orders.</td></tr>
                    <?php else: ?>
                        <?php foreach ($activeJobs as $job): ?>
                            <tr>
                                <td><code><?php echo sanitize($job['order_no']); ?></code></td>
                                <td><strong><?php echo sanitize($job['customer_name']); ?></strong></td>
                                <td><?php echo formatCurrency($job['total_amount']); ?></td>
                                <td><?php echo renderStatusBadge($job['status']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Appointments Card -->
    <div class="card">
        <div class="card-head">
            <h3 class="card-title">Upcoming Appointments</h3>
            <a href="appointments.php" class="card-link">View Schedule &rarr;</a>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Appt #</th>
                        <th>Customer</th>
                        <th>Service</th>
                        <th>Date & Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($upcomingAppointments)): ?>
                        <tr><td colspan="4" style="text-align: center; color: var(--text-muted);">No upcoming appointments scheduled.</td></tr>
                    <?php else: ?>
                        <?php foreach ($upcomingAppointments as $apt): ?>
                            <tr>
                                <td><code><?php echo sanitize($apt['appointment_no']); ?></code></td>
                                <td><strong><?php echo sanitize($apt['customer_name']); ?></strong></td>
                                <td><?php echo sanitize($apt['service_name']); ?></td>
                                <td><?php echo date('M d, H:i', strtotime($apt['appointment_date'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

</div><!-- /.dash -->

<script>
document.addEventListener('DOMContentLoaded', () => {
    const css = getComputedStyle(document.querySelector('.app-layout'));
    const cyan = css.getPropertyValue('--c-cyan').trim() || '#0EA5E9';

    DizooraCharts.drawBarChart('serviceRevenueChart',
        <?php echo json_encode($revenueSeries['labels'], $jsonFlags); ?>,
        [
            { name: 'Revenue',  color: cyan,      data: <?php echo json_encode($revenueSeries['values']); ?> },
            { name: 'Expenses', color: '#F59E0B', data: <?php echo json_encode($expenseSeries['values']); ?> }
        ]
    );

    DizooraCharts.drawDonutChart('serviceStatusChart', [
        { label: 'Pending',     value: <?php echo $cntPending; ?>,   color: '#F59E0B' },
        { label: 'In Progress', value: <?php echo $cntProgress; ?>,  color: cyan },
        { label: 'Completed',   value: <?php echo $cntCompleted; ?>, color: '#10B981' },
        { label: 'Cancelled',   value: <?php echo $cntCancelled; ?>, color: '#F43F5E' }
    ], { centerLabel: 'Total jobs' });

    DizooraCharts.drawHBarChart('serviceTopChart', [
        <?php foreach ($topServices as $ts): ?>
        { label: <?php echo json_encode($ts['name'], $jsonFlags); ?>, value: <?php echo (float)$ts['revenue']; ?> },
        <?php endforeach; ?>
    ], { currency: true, empty: 'No service orders yet' });

    DizooraCharts.drawBarChart('serviceJobsChart',
        <?php echo json_encode($jobSeries['labels'], $jsonFlags); ?>,
        [
            { name: 'Job orders', color: cyan, data: <?php echo json_encode($jobSeries['values']); ?> }
        ],
        { currency: false }
    );

    DizooraCharts.drawHBarChart('serviceClientsChart', [
        <?php foreach ($topClients as $i => $client): ?>
        { label: <?php echo json_encode($client['label'], $jsonFlags); ?>, value: <?php echo (float)$client['value']; ?>, color: '<?php echo $chartPalette[$i % 6]; ?>' },
        <?php endforeach; ?>
    ], { currency: true, empty: 'No clients yet' });

    DizooraCharts.drawDonutChart('serviceInvoiceChart', [
        { label: 'Paid',           value: <?php echo $invPaid; ?>,  color: '#10B981' },
        { label: 'Partially Paid', value: <?php echo $invPart; ?>,  color: '#F59E0B' },
        { label: 'Unpaid',         value: <?php echo $invUnpaid; ?>, color: '#F43F5E' }
    ], { centerLabel: 'Invoices' });

    DizooraCharts.drawHBarChart('serviceCategoryChart', [
        <?php foreach ($revenueByCategory as $i => $row): ?>
        { label: <?php echo json_encode($row['label'], $jsonFlags); ?>, value: <?php echo (float)$row['value']; ?>, color: '<?php echo $chartPalette[$i % 6]; ?>' },
        <?php endforeach; ?>
    ], { currency: true, empty: 'No service revenue yet' });

    DizooraCharts.drawHBarChart('serviceDebtorsChart', [
        <?php foreach ($outstandingByClient as $i => $row): ?>
        { label: <?php echo json_encode($row['label'], $jsonFlags); ?>, value: <?php echo (float)$row['value']; ?>, color: '<?php echo $chartPalette[$i % 6]; ?>' },
        <?php endforeach; ?>
    ], { currency: true, empty: 'No unpaid invoices' });

    DizooraCharts.drawDonutChart('serviceAptChart', [
        { label: 'Scheduled', value: <?php echo $aptScheduled; ?>,       color: '#0EA5E9' },
        { label: 'Confirmed', value: <?php echo $aptConfirmed; ?>,       color: '#10B981' },
        { label: 'Completed', value: <?php echo $aptCompleted; ?>,       color: '#8B5CF6' },
        { label: 'Cancelled', value: <?php echo $aptCancelledCount; ?>,  color: '#F43F5E' }
    ], { centerLabel: 'Appointments' });

    DizooraCharts.drawDonutChart('serviceCycleChart', [
        { label: 'Monthly',   value: <?php echo $cycleMonthly; ?>,   color: '#0EA5E9' },
        { label: 'Quarterly', value: <?php echo $cycleQuarterly; ?>, color: '#8B5CF6' },
        { label: 'Yearly',    value: <?php echo $cycleYearly; ?>,    color: '#14B8A6' }
    ], { centerLabel: 'Active contracts' });

    DizooraCharts.drawHBarChart('serviceTeamChart', [
        <?php foreach ($teamWorkload as $i => $row): ?>
        { label: <?php echo json_encode($row['label'], $jsonFlags); ?>, value: <?php echo (int)$row['value']; ?>, color: '<?php echo $chartPalette[$i % 6]; ?>' },
        <?php endforeach; ?>
    ], { currency: false, empty: 'No assigned jobs yet' });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
