<?php
/**
 * Dizoora ERP - Service Orders Management
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
svc_ensure_schema($pdo);
$csrfToken = generateCSRFToken();

// Handle Status Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: service_orders.php');
        exit();
    }

    $orderId = (int)$_POST['order_id'];
    $status = $_POST['status'] ?? 'Pending';

    if ($orderId > 0 && in_array($status, ['Pending', 'In Progress', 'Completed'])) {
        $stmt = $pdo->prepare("UPDATE service_orders SET status = :status WHERE id = :id AND business_id = :bid");
        $stmt->execute([':status' => $status, ':id' => $orderId, ':bid' => $businessId]);
        setFlash('success', 'Job status updated to ' . sanitize($status));
    }
    header('Location: service_orders.php');
    exit();
}

$stmt = $pdo->prepare("SELECT o.*, c.name as customer_name, s.name as staff_name, (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as service_count FROM service_orders o JOIN customers c ON o.customer_id = c.id LEFT JOIN service_staff s ON s.id = o.staff_id WHERE o.business_id = ? ORDER BY o.id DESC");
$stmt->execute([$businessId]);
$orders = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<!-- Dizoora service theme (embedded) -->
<style>
:root {
    --sv-navy: #0F172A;
    --sv-navy2: #1E293B;
    --sv-cyan: #0EA5E9;
    --sv-teal: #14B8A6;
    --sv-line: #E2E8F0;
    --sv-muted: #64748B;
    --sv-tint: #F0F9FF;
}

/* Page header */
.page-header {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    margin: 0 0 10px 0 !important; padding: 10px 14px !important;
    background: #fff; border: 1px solid var(--sv-line);
    border-left: 4px solid var(--sv-teal); border-radius: 8px;
    box-shadow: 0 1px 3px rgba(15,23,42,.06);
}
.page-title {
    margin: 0 !important; font-size: 1.2rem !important; font-weight: 800 !important;
    line-height: 1.2; color: var(--sv-navy) !important; letter-spacing: .1px;
}
.page-subtitle { margin: 2px 0 0 0 !important; font-size: .78rem !important; color: var(--sv-muted) !important; }

/* Cards */
.card { border: 1px solid var(--sv-line); border-radius: 8px; box-shadow: 0 1px 3px rgba(15,23,42,.06); }
.card[style*="padding: 0"] { overflow: hidden; }
.table-responsive { overflow-x: auto; }

/* Tables */
.data-table { width: 100%; border-collapse: separate; border-spacing: 0; }
.data-table thead th {
    background: linear-gradient(180deg, var(--sv-navy2) 0%, var(--sv-navy) 100%) !important;
    color: #fff !important; font-size: .7rem !important; font-weight: 700 !important;
    text-transform: uppercase; letter-spacing: .6px; padding: 9px 12px !important;
    white-space: nowrap; border-bottom: 3px solid var(--sv-cyan) !important;
}
.data-table tbody td {
    padding: 7px 12px !important; font-size: .84rem; line-height: 1.3; vertical-align: middle;
    border-bottom: 1px solid #EEF2F7; white-space: nowrap;
    max-width: 280px; overflow: hidden; text-overflow: ellipsis;
}
.data-table tbody td[style*="text-align: right"] { max-width: none; overflow: visible; }
.data-table tbody tr:nth-child(even) { background: #F8FAFC; }
.data-table tbody tr:hover { background: var(--sv-tint); }
.data-table code {
    background: #E0F2FE; color: #0369A1; padding: 2px 6px; border-radius: 4px;
    font-size: .76rem; font-weight: 700; white-space: nowrap;
}

/* Badges */
.badge { padding: 2px 8px !important; font-size: .7rem !important; font-weight: 700; border-radius: 999px; }

/* Buttons (colors left to the app theme) */
.btn { padding: 7px 14px; font-size: .82rem; font-weight: 600; border-radius: 6px; line-height: 1.2; transition: transform .12s, filter .12s; }
.btn:hover { transform: translateY(-1px); filter: brightness(1.05); }
.btn svg { width: 16px; height: 16px; }
.btn-sm { padding: 4px 10px !important; font-size: .74rem !important; }
.btn-lg { padding: 9px 18px !important; font-size: .88rem !important; }

/* KPI cards (reports) */
.stats-grid { gap: 10px !important; margin-bottom: 0 !important; }
.stat-card { padding: 10px 14px !important; border-top: 3px solid var(--sv-cyan); }
.stat-title { font-size: .68rem !important; font-weight: 700; letter-spacing: .6px; }
.stat-value { font-size: 1.35rem !important; margin-top: 2px; }
div[style*="padding: 16px; background: #0F172A"] { padding: 10px 14px !important; }
div[style*="font-size: 1.8rem"] { font-size: 1.4rem !important; }
div[style*="flex-direction: column; gap: 16px"] { gap: 10px !important; }
.card > h3 {
    font-size: .85rem !important; margin: 0 0 10px 0 !important; padding-left: 8px;
    text-transform: uppercase; letter-spacing: .5px; color: var(--sv-navy);
    border-left: 3px solid var(--sv-teal);
}
.card > div[style*="padding: 20px; border-bottom"] {
    padding: 9px 14px !important; background: #F8FAFC; border-bottom: 1px solid var(--sv-line) !important;
}
.card > div[style*="padding: 20px; border-bottom"] h3 {
    font-size: .85rem !important; margin: 0 !important; padding-left: 8px;
    text-transform: uppercase; letter-spacing: .5px; color: var(--sv-navy);
    border-left: 3px solid var(--sv-teal);
}

/* Forms and modals */
.form-group { margin-bottom: 10px !important; }
.form-label { font-size: .72rem !important; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: #334155 !important; margin-bottom: 3px !important; }
.form-control { padding: 7px 10px !important; font-size: .85rem !important; border-radius: 6px; }
.form-control:focus { border-color: var(--sv-teal) !important; box-shadow: 0 0 0 2px rgba(20,184,166,.18) !important; outline: 0; }
input[readonly].form-control { background: #F1F5F9 !important; }
textarea.form-control { min-height: 60px; }
.modal-header {
    padding: 10px 16px !important; background: linear-gradient(90deg, var(--sv-navy2), var(--sv-navy));
    border-bottom: 3px solid var(--sv-cyan) !important;
}
.modal-title { margin: 0; font-size: 1rem !important; font-weight: 700; color: #fff !important; }
.modal-close { color: #fff !important; }
.modal-body { padding: 14px 16px !important; }
.modal-footer { padding: 10px 16px !important; gap: 8px; border-top: 1px solid var(--sv-line); }
.form-grid-2, .form-grid-3 { gap: 12px !important; margin-bottom: 10px !important; }

/* New job order screen */
.service-item-row {
    margin-bottom: 8px !important; gap: 8px !important; padding: 8px 10px;
    background: #F8FAFC; border: 1px solid var(--sv-line); border-radius: 6px;
}
.card > form > h3 {
    font-size: .78rem !important; margin: 0 0 10px 0 !important; padding: 6px 10px !important;
    text-transform: uppercase; letter-spacing: .6px; color: #fff;
    background: linear-gradient(90deg, var(--sv-navy2), var(--sv-navy));
    border-left: 3px solid var(--sv-cyan) !important; border-bottom: 0 !important; border-radius: 4px;
}

/* ===== Polish pass: badges ===== */
.badge {
    display: inline-flex !important; align-items: center; gap: 5px;
    padding: 3px 10px !important; font-size: .68rem !important; font-weight: 700 !important;
    letter-spacing: .3px; line-height: 1.2; border-radius: 999px !important;
    background: #F1F5F9; color: #475569; border: 1px solid #E2E8F0;
}
.badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; flex: none; }
.badge-success   { background: #DCFCE7 !important; color: #15803D !important; border-color: #BBF7D0 !important; }
.badge-danger    { background: #FEE2E2 !important; color: #B91C1C !important; border-color: #FECACA !important; }
.badge-warning   { background: #FEF3C7 !important; color: #B45309 !important; border-color: #FDE68A !important; }
.badge-info      { background: #E0F2FE !important; color: #0369A1 !important; border-color: #BAE6FD !important; }
.badge-primary   { background: #DBEAFE !important; color: #1D4ED8 !important; border-color: #BFDBFE !important; }
.badge-secondary { background: #EDE9FE !important; color: #6D28D9 !important; border-color: #DDD6FE !important; }

/* ===== Buttons: soft secondary / danger ===== */
.btn-secondary { background: #fff !important; color: #0F766E !important; border: 1px solid #99F6E4 !important; }
.btn-secondary:hover { background: #F0FDFA !important; border-color: var(--sv-teal) !important; }
.btn-danger { background: #FEF2F2 !important; color: #B91C1C !important; border: 1px solid #FECACA !important; }
.btn-danger:hover { background: #FEE2E2 !important; border-color: #F87171 !important; }
.btn-primary { box-shadow: 0 2px 8px rgba(14,165,233,.28); }

/* ===== Header and rows ===== */
.page-header { background: linear-gradient(90deg, #F0FDFA 0%, #FFFFFF 45%); }
.data-table tbody tr { transition: background .12s; }
.data-table tbody tr:hover td:first-child { box-shadow: inset 3px 0 0 var(--sv-teal); }
.data-table td[colspan] {
    white-space: normal; max-width: none; text-align: center !important;
    color: var(--sv-muted) !important; font-style: italic; padding: 16px 12px !important;
}
.data-table select.form-control {
    background-color: #fff; border: 1px solid #CBD5E1; font-weight: 600; color: var(--sv-navy);
    cursor: pointer; min-width: 112px; transition: border-color .12s;
}
.data-table select.form-control:hover { border-color: var(--sv-teal); }
.table-responsive::-webkit-scrollbar { height: 8px; }
.table-responsive::-webkit-scrollbar-thumb { background: #CBD5E1; border-radius: 8px; }
.table-responsive::-webkit-scrollbar-track { background: #F1F5F9; }

/* ===== KPI cards (reports + expenses) ===== */
.stat-card { transition: transform .15s, box-shadow .15s; }
.stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 18px rgba(15,23,42,.10); }
.stat-card:nth-child(1) { border-top-color: var(--sv-cyan); }
.stat-card:nth-child(2) { border-top-color: var(--sv-teal); }
.stat-card:nth-child(3) { border-top-color: #EF4444; }
.stat-card:nth-child(4) { border-top-color: #22C55E; }
.card[style*="margin-bottom: 12px; padding: 10px 14px"] { border-left: 4px solid #EF4444; }

/* ===== Modals ===== */
.modal-box { border-radius: 12px; overflow: hidden; box-shadow: 0 20px 50px rgba(15,23,42,.35); }
.modal-backdrop { backdrop-filter: blur(2px); }
.modal-backdrop.show .modal-box { animation: svPop .18s ease-out; }
.modal-close { opacity: .8; transition: opacity .12s, transform .12s; }
.modal-close:hover { opacity: 1; transform: scale(1.1); }

/* ===== Subtle entrance ===== */
.page-header, .card, .stats-grid { animation: svFade .25s ease-out both; }
@keyframes svFade { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }
@keyframes svPop  { from { opacity: 0; transform: scale(.97); } to { opacity: 1; transform: none; } }
</style>


<div class="page-header">
    <div>
        <h1 class="page-title">Service Orders & Projects</h1>
        <p class="page-subtitle">Track client service jobs, project progress status & billing milestones</p>
    </div>

    <div>
        <a href="orders_create.php" class="btn btn-primary">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            New Job Order
        </a>
    </div>
</div>

<div class="card" style="padding: 10px 12px; margin-bottom: 10px;">
    <input type="text" id="tableSearchInput" class="form-control" placeholder="Search by order number, client, team member or status..." style="max-width: 420px;">
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Order #</th>
                    <th>Client Name</th>
                    <th>Date</th>
                    <th>Services Included</th>
                    <th>Contract Amount</th>
                    <th>Job Status</th>
                    <th>Payment</th>
                    <th style="text-align: right;">Update Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr><td colspan="8" style="text-align: center; color: var(--text-muted); padding: 30px;">No service orders recorded yet. Dispatch your first job order.</td></tr>
                <?php else: ?>
                    <?php foreach ($orders as $o): ?>
                        <tr>
                            <td><a href="order_view.php?id=<?php echo (int)$o['id']; ?>" style="text-decoration:none;" title="Open job details"><code><?php echo sanitize($o['order_no']); ?></code></a></td>
                            <td>
                                <strong><?php echo sanitize($o['customer_name']); ?></strong>
                                <?php if (!empty($o['staff_name'])): ?><div style="font-size:.72rem; color:#64748B;"><?php echo sanitize($o['staff_name']); ?></div><?php endif; ?>
                            </td>
                            <td>
                                <?php echo date('M d, Y', strtotime($o['order_date'])); ?>
                                <?php if (!empty($o['scheduled_date'])): ?><div style="font-size:.72rem; color:#0D9488;">Visit: <?php echo date('M d, H:i', strtotime($o['scheduled_date'])); ?></div><?php endif; ?>
                            </td>
                            <td><span class="badge badge-info"><?php echo $o['service_count']; ?> Services</span></td>
                            <td><strong style="color: var(--gold-light);"><?php echo formatCurrency($o['total_amount']); ?></strong></td>
                            <td><?php echo renderStatusBadge($o['status']); ?></td>
                            <td><?php echo renderStatusBadge($o['payment_status']); ?></td>
                            <td style="text-align: right;">
                                <a href="order_view.php?id=<?php echo (int)$o['id']; ?>" class="btn btn-secondary btn-sm" style="margin-right:6px;">Open</a>
                                <?php if ($o['status'] === 'Cancelled'): ?>
                                    <span class="badge badge-danger">Cancelled</span>
                                <?php else: ?>
                                <form action="service_orders.php" method="POST" style="display: inline-flex; gap: 6px;">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="order_id" value="<?php echo $o['id']; ?>">
                                    <select name="status" class="form-control" style="padding: 4px 8px; font-size: 0.8rem;" onchange="this.form.submit()" <?php echo $o['status'] === 'Cancelled' ? 'disabled' : ''; ?>>
                                        <option value="Pending" <?php echo ($o['status'] === 'Pending') ? 'selected' : ''; ?>>Pending</option>
                                        <option value="In Progress" <?php echo ($o['status'] === 'In Progress') ? 'selected' : ''; ?>>In Progress</option>
                                        <option value="Completed" <?php echo ($o['status'] === 'Completed') ? 'selected' : ''; ?>>Completed</option>
                                    </select>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
