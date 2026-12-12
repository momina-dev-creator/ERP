<?php
/**
 * Dizoora ERP - Create Service Order Screen
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
svc_ensure_schema($pdo);
require_once __DIR__ . '/../finance/finance_bootstrap.php';
$finance = finance_settings($pdo, (int)$businessId);
$taxRate = (float)$finance['tax_rate'];
$taxLabel = $finance['tax_label'];
$userId = (int)($_SESSION['user_id'] ?? 0);
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: orders_create.php');
        exit();
    }

    $customerId = (int)($_POST['customer_id'] ?? 0);
    $orderDate = $_POST['order_date'] ?? date('Y-m-d');
    $status = $_POST['status'] ?? 'Pending';
    $paymentStatus = $_POST['payment_status'] ?? 'Unpaid';
    $notes = trim($_POST['notes'] ?? '');
    $staffId = (int)($_POST['staff_id'] ?? 0);
    $scheduledRaw = trim($_POST['scheduled_date'] ?? '');
    $scheduled = null;
    if ($scheduledRaw !== '') {
        $scheduledTs = strtotime($scheduledRaw);
        if ($scheduledTs) {
            $scheduled = date('Y-m-d H:i:s', $scheduledTs);
        }
    }
    $serviceIds = $_POST['service_ids'] ?? [];
    $quantities = $_POST['quantities'] ?? [];
    $unitPrices = $_POST['unit_prices'] ?? [];

    // The customer and every selected service must belong to this business.
    $ownershipOk = false;
    if ($customerId > 0 && !empty($serviceIds)) {
        $stmtOwnCust = $pdo->prepare("SELECT COUNT(*) FROM customers WHERE id = ? AND business_id = ?");
        $stmtOwnCust->execute([$customerId, $businessId]);
        $requestedServices = array_values(array_unique(array_filter(array_map('intval', (array)$serviceIds), static fn($v) => $v > 0)));
        if ((int)$stmtOwnCust->fetchColumn() === 1 && $requestedServices) {
            $marks = implode(',', array_fill(0, count($requestedServices), '?'));
            $stmtOwnSvc = $pdo->prepare("SELECT COUNT(*) FROM services WHERE business_id = ? AND id IN ($marks)");
            $stmtOwnSvc->execute(array_merge([$businessId], $requestedServices));
            $ownershipOk = ((int)$stmtOwnSvc->fetchColumn() === count($requestedServices));
        }
    }

    if ($customerId > 0 && !empty($serviceIds) && $ownershipOk) {
        try {
            $pdo->beginTransaction();

            if ($staffId > 0) {
                $stmtStaff = $pdo->prepare('SELECT COUNT(*) FROM service_staff WHERE id = ? AND business_id = ?');
                $stmtStaff->execute([$staffId, $businessId]);
                if ((int)$stmtStaff->fetchColumn() !== 1) {
                    throw new RuntimeException('The selected team member is not in this business.');
                }
            }

            $orderNo = 'SORD-' . date('Ymd') . '-' . rand(100, 999);
            $totalAmount = 0;

            foreach ($serviceIds as $idx => $sid) {
                $qty = (int)($quantities[$idx] ?? 1);
                $price = (float)($unitPrices[$idx] ?? 0);
                if ($sid > 0 && $qty > 0) {
                    $totalAmount += ($qty * $price);
                }
            }

            $taxAmount = round($totalAmount * $taxRate / 100, 2);
            $grandTotal = round($totalAmount + $taxAmount, 2);

            // Insert Service Order Header
            $stmtOrder = $pdo->prepare("INSERT INTO service_orders (business_id, order_no, customer_id, total_amount, tax_rate, tax_amount, status, payment_status, order_date, scheduled_date, staff_id, notes) VALUES (:business_id, :ono, :cid, :total, :tax_rate, :tax_amount, :status, :pstatus, :odate, :scheduled, :staff, :notes)");
            $stmtOrder->execute([
                ':business_id' => $businessId,
                ':ono' => $orderNo,
                ':cid' => $customerId,
                ':total' => $grandTotal,
                ':tax_rate' => $taxRate,
                ':tax_amount' => $taxAmount,
                ':status' => $status,
                ':pstatus' => $paymentStatus,
                ':odate' => $orderDate,
                ':scheduled' => $scheduled,
                ':staff' => $staffId > 0 ? $staffId : null,
                ':notes' => $notes
            ]);
            $orderId = (int)$pdo->lastInsertId();
            svc_log_event($pdo, (int)$businessId, $orderId, 'Created', 'Job order ' . $orderNo . ' created', $userId);

            // Insert Line Items
            $stmtItem = $pdo->prepare("INSERT INTO order_items (order_id, service_id, quantity, unit_price, subtotal) VALUES (:order_id, :service_id, :qty, :price, :subtotal)");

            foreach ($serviceIds as $idx => $sid) {
                $qty = (int)($quantities[$idx] ?? 1);
                $price = (float)($unitPrices[$idx] ?? 0);
                if ($sid > 0 && $qty > 0) {
                    $subtotal = $qty * $price;
                    $stmtItem->execute([
                        ':order_id' => $orderId,
                        ':service_id' => $sid,
                        ':qty' => $qty,
                        ':price' => $price,
                        ':subtotal' => $subtotal
                    ]);
                }
            }

            // Automatically Generate Billing Invoice
            $invNo = 'SINV-' . date('Ymd') . '-' . rand(100, 999);
            $dueDate = date('Y-m-d', strtotime('+14 days', strtotime($orderDate)));
            $paidAmt = ($paymentStatus === 'Paid') ? $grandTotal : 0.00;
            $invStatus = ($paymentStatus === 'Paid') ? 'Paid' : 'Unpaid';

            $stmtInvoice = $pdo->prepare("INSERT INTO invoices (business_id, invoice_no, order_id, customer_id, amount, tax_rate, tax_amount, paid_amount, status, due_date) VALUES (:business_id, :inv, :oid, :cid, :amt, :tax_rate, :tax_amount, :pamt, :status, :ddate)");
            $stmtInvoice->execute([
                ':business_id' => $businessId,
                ':inv' => $invNo,
                ':oid' => $orderId,
                ':cid' => $customerId,
                ':amt' => $grandTotal,
                ':tax_rate' => $taxRate,
                ':tax_amount' => $taxAmount,
                ':pamt' => $paidAmt,
                ':status' => $invStatus,
                ':ddate' => $dueDate
            ]);

            finance_post_service_order($pdo, (int)$businessId, (int)$orderId, $orderDate, (float)$totalAmount, $taxAmount, $orderNo, $userId);

            $pdo->commit();
            setFlash('success', 'Service Job Order ' . $orderNo . ' and Invoice ' . $invNo . ' generated successfully!');
            header('Location: order_view.php?id=' . $orderId);
            exit();

        } catch (PDOException $e) {
            $pdo->rollBack();
            setFlash('danger', 'Failed to create service order: ' . $e->getMessage());
        }
    } elseif ($customerId > 0 && !empty($serviceIds)) {
        setFlash('danger', 'The selected customer or service is not available in your business.');
    } else {
        setFlash('danger', 'Please select a customer and at least one service item.');
    }
}

$stmt = $pdo->prepare("SELECT * FROM customers WHERE business_id = ? ORDER BY name ASC");
$stmt->execute([$businessId]);
$customers = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT * FROM services WHERE business_id = ? ORDER BY name ASC");
$stmt->execute([$businessId]);
$services = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT id, name, role FROM service_staff WHERE business_id = ? AND is_active = 1 ORDER BY name ASC");
$stmt->execute([$businessId]);
$staffList = $stmt->fetchAll();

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
        <h1 class="page-title">New Service Job Order</h1>
        <p class="page-subtitle">Dispatch service contracts, assign line items, and generate client billing invoices</p>
    </div>

    <div>
        <a href="service_orders.php" class="btn btn-secondary">&larr; Back to Service Orders</a>
    </div>
</div>

<div class="card" style="padding: 14px;">
    <form action="orders_create.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

        <div class="form-grid-3" style="margin-bottom: 12px;">
            <div class="form-group">
                <label class="form-label">Select Client *</label>
                <select name="customer_id" class="form-control" required>
                    <option value="">Select Client</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Order Date *</label>
                <input type="date" name="order_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label">Initial Job Status *</label>
                <select name="status" class="form-control" required>
                    <option value="Pending">Pending Dispatch</option>
                    <option value="In Progress">In Progress</option>
                    <option value="Completed">Completed</option>
                </select>
            </div>
        </div>

        <div class="form-grid-2" style="margin-bottom: 12px;">
            <div class="form-group">
                <label class="form-label">Scheduled Visit</label>
                <input type="datetime-local" name="scheduled_date" class="form-control">
            </div>
            <div class="form-group">
                <label class="form-label">Assign Team Member</label>
                <select name="staff_id" class="form-control">
                    <option value="0">— Unassigned —</option>
                    <?php foreach ($staffList as $s): ?>
                        <option value="<?php echo (int)$s['id']; ?>"><?php echo sanitize($s['name']); ?><?php echo $s['role'] ? ' (' . sanitize($s['role']) . ')' : ''; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-grid-2" style="margin-bottom: 12px;">
            <div class="form-group">
                <label class="form-label">Payment Status *</label>
                <select name="payment_status" class="form-control" required>
                    <option value="Unpaid">Unpaid (Issue Invoice)</option>
                    <option value="Paid">Paid in Full</option>
                    <option value="Partial">Partial Payment</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Order Notes / Scope Brief</label>
                <input type="text" name="notes" class="form-control" placeholder="Special requirements, scope brief or deliverables...">
            </div>
        </div>

        <h3 style="font-size: 1.1rem; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">Service Line Items</h3>

        <div id="service-items-container">
            <div class="service-item-row" style="display: grid; grid-template-columns: 3fr 1fr 1fr 1fr 40px; gap: 12px; align-items: center; margin-bottom: 12px;">
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Service Title *</label>
                    <select name="service_ids[]" class="form-control service-select" required onchange="updateServiceRate(this)">
                        <option value="">Select Service</option>
                        <?php foreach ($services as $s): ?>
                            <option value="<?php echo $s['id']; ?>" data-price="<?php echo $s['price']; ?>">
                                <?php echo sanitize($s['name']) . ' - ' . formatCurrency($s['price']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Qty / Units</label>
                    <input type="number" name="quantities[]" class="form-control qty-input" value="1" min="1" required onchange="calculateServiceSubtotal(this)">
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Rate (PKR)</label>
                    <input type="number" step="0.01" name="unit_prices[]" class="form-control price-input" value="0.00" required onchange="calculateServiceSubtotal(this)">
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Line Total</label>
                    <input type="text" class="form-control subtotal-display" value="PKR 0.00" readonly style="background: #0F172A; font-weight: 700;">
                </div>
                <div style="margin-top: 24px;">
                    <button type="button" class="btn btn-danger btn-sm" onclick="removeServiceRow(this)" style="padding: 10px;">&times;</button>
                </div>
            </div>
        </div>

        <button type="button" class="btn btn-secondary btn-sm" onclick="addServiceRow()" style="margin-bottom: 12px;">+ Add Service Item</button>

        <div style="display: flex; justify-content: flex-end; align-items: center; gap: 20px; border-top: 1px solid var(--border-color); padding-top: 12px;">
            <div style="text-align: right; line-height: 1.6;">
                <div style="font-size: .8rem; font-weight: 600; color: var(--text-muted);">
                    Subtotal: <span id="service-subtotal-display">PKR 0.00</span> ·
                    <?php echo sanitize($taxLabel); ?> (<?php echo number_format($taxRate, 2); ?>%): <span id="service-tax-display">PKR 0.00</span>
                </div>
                <div style="font-size: 1.3rem; font-weight: 800;">
                    Contract Total: <span id="grand-total-display" style="color: var(--gold-light);">PKR 0.00</span>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-lg">Dispatch Job & Generate Invoice</button>
        </div>
    </form>
</div>

<script>
function updateServiceRate(selectElem) {
    const selectedOption = selectElem.options[selectElem.selectedIndex];
    const price = selectedOption.getAttribute('data-price') || 0;
    const row = selectElem.closest('.service-item-row');
    row.querySelector('.price-input').value = parseFloat(price).toFixed(2);
    calculateServiceSubtotal(selectElem);
}

function calculateServiceSubtotal(elem) {
    const row = elem.closest('.service-item-row');
    const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
    const price = parseFloat(row.querySelector('.price-input').value) || 0;
    const subtotal = qty * price;
    row.querySelector('.subtotal-display').value = 'PKR ' + subtotal.toFixed(2);
    calculateServiceGrandTotal();
}

const SERVICE_TAX_RATE = <?php echo json_encode((float)$taxRate); ?>;

function calculateServiceGrandTotal() {
    let total = 0;
    document.querySelectorAll('.service-item-row').forEach(row => {
        const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
        const price = parseFloat(row.querySelector('.price-input').value) || 0;
        total += (qty * price);
    });
    const tax = total * SERVICE_TAX_RATE / 100;
    document.getElementById('service-subtotal-display').innerText = 'PKR ' + total.toFixed(2);
    document.getElementById('service-tax-display').innerText = 'PKR ' + tax.toFixed(2);
    document.getElementById('grand-total-display').innerText = 'PKR ' + (total + tax).toFixed(2);
}

function addServiceRow() {
    const container = document.getElementById('service-items-container');
    const firstRow = container.querySelector('.service-item-row');
    const newRow = firstRow.cloneNode(true);
    newRow.querySelector('.qty-input').value = 1;
    newRow.querySelector('.price-input').value = '0.00';
    newRow.querySelector('.subtotal-display').value = 'PKR 0.00';
    container.appendChild(newRow);
}

function removeServiceRow(btn) {
    const rows = document.querySelectorAll('.service-item-row');
    if (rows.length > 1) {
        btn.closest('.service-item-row').remove();
        calculateServiceGrandTotal();
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
