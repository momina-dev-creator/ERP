<?php
/**
 * Dizoora ERP - Service Invoices & Billing
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
require_once __DIR__ . '/../finance/finance_bootstrap.php';
require_once __DIR__ . '/service_schema.php';
svc_ensure_schema($pdo);
$finance = finance_settings($pdo, (int)$businessId);
$userId = (int)($_SESSION['user_id'] ?? 0);
$csrfToken = generateCSRFToken();

// Handle Payment Record Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'record_payment') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: invoices.php');
        exit();
    }

    $invoiceId = (int)$_POST['invoice_id'];
    $paymentAmount = round((float)($_POST['payment_amount'] ?? 0), 2);
    $paymentMethod = $_POST['payment_method'] ?? 'Bank Transfer';
    $paymentDate = $_POST['payment_date'] ?? date('Y-m-d');
    $allowedMethods = ['Cash', 'Bank Transfer', 'Card', 'Cheque', 'Online Transfer', 'Other'];
    if (!in_array($paymentMethod, $allowedMethods, true)) {
        $paymentMethod = 'Other';
    }
    $paymentTs = strtotime($paymentDate);
    if (!$paymentTs || date('Y-m-d', $paymentTs) > date('Y-m-d')) {
        $paymentDate = date('Y-m-d');
    } else {
        $paymentDate = date('Y-m-d', $paymentTs);
    }

    if ($invoiceId > 0 && $paymentAmount > 0) {
        try {
            $pdo->beginTransaction();

            // Fetch invoice
            $stmtInv = $pdo->prepare("SELECT * FROM invoices WHERE id = :id AND business_id = :bid");
            $stmtInv->execute([':id' => $invoiceId, ':bid' => $businessId]);
            $inv = $stmtInv->fetch();

            if ($inv && !empty($inv['voided_at'])) {
                $pdo->rollBack();
                setFlash('danger', 'This invoice is void and cannot take a payment.');
            } elseif ($inv && $paymentAmount > ((float)$inv['amount'] - (float)$inv['paid_amount']) + 0.004) {
                $pdo->rollBack();
                setFlash('danger', 'The payment is more than the balance due.');
            } elseif ($inv) {
                $newPaid = $inv['paid_amount'] + $paymentAmount;
                $newStatus = ($newPaid >= $inv['amount']) ? 'Paid' : 'Partially Paid';

                $stmtUpdInv = $pdo->prepare("UPDATE invoices SET paid_amount = :paid, status = :status WHERE id = :id AND business_id = :bid");
                $stmtUpdInv->execute([':paid' => $newPaid, ':status' => $newStatus, ':id' => $invoiceId, ':bid' => $businessId]);

                // Also update service_orders payment status
                $stmtUpdOrd = $pdo->prepare("UPDATE service_orders SET payment_status = :pstatus WHERE id = :oid AND business_id = :bid");
                $stmtUpdOrd->execute([':pstatus' => ($newStatus === 'Paid' ? 'Paid' : 'Partial'), ':oid' => $inv['order_id'], ':bid' => $businessId]);

                // Post the receipt to the ledger as a customer payment.
                $stmtPay = $pdo->prepare("INSERT INTO finance_payments
                    (business_id, payment_no, payment_date, direction, party_type, party_id, amount, method, reference, notes, journal_id)
                    VALUES (?, NULL, ?, 'in', 'customer', ?, ?, ?, ?, ?, NULL)");
                $stmtPay->execute([
                    $businessId,
                    $paymentDate,
                    (int)$inv['customer_id'],
                    $paymentAmount,
                    $paymentMethod,
                    $inv['invoice_no'],
                    'Payment against invoice ' . $inv['invoice_no'],
                ]);
                $paymentId = (int)$pdo->lastInsertId();
                $paymentNo = 'RCPT-' . str_pad((string)$paymentId, 6, '0', STR_PAD_LEFT);
                $journalId = finance_post_receipt($pdo, (int)$businessId, $paymentId, $paymentDate, $paymentAmount, $paymentNo . ' · ' . $inv['invoice_no'], $userId);
                $pdo->prepare("UPDATE finance_payments SET payment_no = ?, journal_id = ? WHERE id = ? AND business_id = ?")
                    ->execute([$paymentNo, $journalId, $paymentId, $businessId]);

                $pdo->commit();
                svc_log_event($pdo, (int)$businessId, (int)$inv['order_id'], 'Payment', formatCurrency($paymentAmount) . ' received by ' . $paymentMethod, $userId);
                setFlash('success', 'Payment of ' . formatCurrency($paymentAmount) . ' recorded for Invoice #' . sanitize($inv['invoice_no']));
            } else {
                $pdo->rollBack();
                setFlash('danger', 'Invoice not found.');
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            setFlash('danger', 'Failed to record payment: ' . $e->getMessage());
        }
    }
    header('Location: invoices.php');
    exit();
}

// Void an unpaid invoice and cancel its job. Paid invoices must be credited first.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'void_invoice') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: invoices.php');
        exit();
    }
    $invoiceId = (int)($_POST['invoice_id'] ?? 0);
    $reason = trim($_POST['void_reason'] ?? '');

    try {
        $stmtInv = $pdo->prepare('SELECT * FROM invoices WHERE id = ? AND business_id = ?');
        $stmtInv->execute([$invoiceId, $businessId]);
        $inv = $stmtInv->fetch();
        if (!$inv) {
            throw new RuntimeException('Invoice not found.');
        }
        if (!empty($inv['voided_at'])) {
            throw new RuntimeException('This invoice is already void.');
        }
        if ((float)$inv['paid_amount'] > 0.004) {
            throw new RuntimeException('This invoice has payments. It cannot be voided.');
        }
        if ($reason === '') {
            throw new RuntimeException('Write a short reason for the void.');
        }

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE invoices SET voided_at = NOW(), void_reason = ? WHERE id = ? AND business_id = ?')
            ->execute([$reason, $invoiceId, $businessId]);
        $pdo->prepare("UPDATE service_orders SET status = 'Cancelled', cancelled_at = NOW(), cancel_reason = ? WHERE id = ? AND business_id = ?")
            ->execute(['Invoice voided: ' . $reason, (int)$inv['order_id'], $businessId]);
        finance_delete_source($pdo, (int)$businessId, 'service_order', (int)$inv['order_id']);
        svc_log_event($pdo, (int)$businessId, (int)$inv['order_id'], 'Invoice void', $reason, $userId);
        $pdo->commit();
        setFlash('success', 'Invoice voided and its job cancelled.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }
    header('Location: invoices.php');
    exit();
}

$stmt = $pdo->prepare("SELECT i.*, c.name as customer_name, o.order_no FROM invoices i JOIN customers c ON i.customer_id = c.id JOIN service_orders o ON i.order_id = o.id WHERE i.business_id = ? ORDER BY i.id DESC");
$stmt->execute([$businessId]);
$invoices = $stmt->fetchAll();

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
        <h1 class="page-title">Invoices & Client Billing</h1>
        <p class="page-subtitle">Manage billing invoices, track receivables, due dates & record incoming payments</p>
    </div>
</div>

<div class="card" style="padding: 10px 12px; margin-bottom: 10px;">
    <input type="text" id="tableSearchInput" class="form-control" placeholder="Search by invoice, job order, client or status..." style="max-width: 420px;">
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Invoice #</th>
                    <th>Job Order #</th>
                    <th>Client Name</th>
                    <th>Due Date</th>
                    <th>Total Billed</th>
                    <th>Paid Amount</th>
                    <th>Balance Due</th>
                    <th>Status</th>
                    <th style="text-align: right;">Record Payment</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($invoices)): ?>
                    <tr><td colspan="9" style="text-align: center; color: var(--text-muted); padding: 30px;">No invoices generated yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($invoices as $inv): 
                        $balance = $inv['amount'] - $inv['paid_amount'];
                    ?>
                        <tr>
                            <td>
                                <a href="invoice_view.php?id=<?php echo (int)$inv['id']; ?>" target="_blank" style="text-decoration:none;" title="Open printable invoice"><code><?php echo sanitize($inv['invoice_no']); ?></code></a>
                                <?php if (!empty($inv['voided_at'])): ?><br><span class="badge badge-danger">Void</span><?php endif; ?>
                            </td>
                            <td><a href="order_view.php?id=<?php echo (int)$inv['order_id']; ?>" style="text-decoration:none;"><code><?php echo sanitize($inv['order_no']); ?></code></a></td>
                            <td><strong><?php echo sanitize($inv['customer_name']); ?></strong></td>
                            <td><?php echo date('M d, Y', strtotime($inv['due_date'])); ?></td>
                            <td><?php echo formatCurrency($inv['amount']); ?></td>
                            <td><strong style="color: var(--success);"><?php echo formatCurrency($inv['paid_amount']); ?></strong></td>
                            <td><strong style="color: <?php echo ($balance > 0) ? 'var(--danger)' : 'var(--text-muted)'; ?>;"><?php echo formatCurrency($balance); ?></strong></td>
                            <td><?php echo renderStatusBadge($inv['status']); ?></td>
                            <td style="text-align: right; white-space: nowrap;">
                                <a href="invoice_view.php?id=<?php echo (int)$inv['id']; ?>" target="_blank" class="btn btn-secondary btn-sm">Invoice</a>
                                <?php if (!empty($inv['voided_at'])): ?>
                                    <span class="badge badge-danger">Void</span>
                                <?php elseif ($balance > 0): ?>
                                    <button class="btn btn-secondary btn-sm" onclick="payInvoice(<?php echo $inv['id']; ?>, '<?php echo sanitize($inv['invoice_no']); ?>', <?php echo $balance; ?>)">Receive Payment</button>
                                    <button class="btn btn-danger btn-sm" onclick="voidInvoice(<?php echo $inv['id']; ?>, '<?php echo sanitize($inv['invoice_no']); ?>')">Void</button>
                                <?php else: ?>
                                    <span class="badge badge-success">Settled</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal-backdrop" id="paymentModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Record Client Payment</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form action="invoices.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="record_payment">
                <input type="hidden" name="invoice_id" id="payInvId" value="">

                <div class="form-group">
                    <label class="form-label">Invoice Number</label>
                    <input type="text" id="payInvNo" class="form-control" readonly style="background: #0F172A; font-weight: 700;">
                </div>

                <div class="form-group">
                    <label class="form-label">Remaining Balance Due</label>
                    <input type="text" id="payBalance" class="form-control" readonly style="background: #0F172A; color: var(--danger); font-weight: 700;">
                </div>

                <div class="form-group">
                    <label class="form-label">Payment Received Amount (PKR) *</label>
                    <input type="number" step="0.01" name="payment_amount" id="payAmount" class="form-control" required placeholder="0.00">
                </div>

                <div class="form-grid-2" style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                    <div class="form-group">
                        <label class="form-label">Payment Method</label>
                        <select name="payment_method" class="form-control">
                            <option value="Cash">Cash</option>
                            <option value="Bank Transfer" selected>Bank Transfer</option>
                            <option value="Card">Card</option>
                            <option value="Cheque">Cheque</option>
                            <option value="Online Transfer">Online Transfer</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Payment Date</label>
                        <input type="date" name="payment_date" id="payDate" class="form-control" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Payment Record</button>
            </div>
        </form>
    </div>
</div>

<script>
function payInvoice(id, invNo, balance) {
    document.getElementById('payInvId').value = id;
    document.getElementById('payInvNo').value = invNo;
    document.getElementById('payBalance').value = 'PKR ' + parseFloat(balance).toFixed(2);
    document.getElementById('payAmount').value = parseFloat(balance).toFixed(2);
    document.getElementById('payDate').value = '<?php echo date('Y-m-d'); ?>';
    document.getElementById('paymentModal').classList.add('show');
}

function voidInvoice(id, invNo) {
    var reason = prompt('Void invoice ' + invNo + '. Write the reason:');
    if (reason === null) return;
    if (reason.trim() === '') { alert('A reason is required.'); return; }
    var form = document.getElementById('voidForm');
    form.elements.invoice_id.value = id;
    form.elements.void_reason.value = reason.trim();
    form.submit();
}
</script>

<form method="POST" id="voidForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
    <input type="hidden" name="action" value="void_invoice">
    <input type="hidden" name="invoice_id" value="">
    <input type="hidden" name="void_reason" value="">
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
