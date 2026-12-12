<?php
/**
 * Dizoora ERP - Service Job Order detail
 *
 * One job on one page: client, schedule, team member, line items,
 * invoice, payments, notes and history. Edit the job or cancel it.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
require_once __DIR__ . '/../finance/finance_bootstrap.php';
$finance = finance_settings($pdo, (int)$businessId);
svc_ensure_schema($pdo);
$userId = (int)($_SESSION['user_id'] ?? 0);
$csrfToken = generateCSRFToken();

$orderId = (int)($_GET['id'] ?? $_POST['order_id'] ?? 0);
if ($orderId <= 0) {
    setFlash('danger', 'Select a job order to open.');
    header('Location: service_orders.php');
    exit();
}

$stmt = $pdo->prepare("SELECT o.*, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone,
        c.address AS customer_address, s.name AS staff_name
    FROM service_orders o
    JOIN customers c ON c.id = o.customer_id
    LEFT JOIN service_staff s ON s.id = o.staff_id
    WHERE o.id = ? AND o.business_id = ?");
$stmt->execute([$orderId, $businessId]);
$order = $stmt->fetch();

if (!$order) {
    setFlash('danger', 'Job order not found in this business.');
    header('Location: service_orders.php');
    exit();
}

$stmt = $pdo->prepare("SELECT * FROM invoices WHERE order_id = ? AND business_id = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$orderId, $businessId]);
$invoice = $stmt->fetch() ?: null;
$balance = $invoice ? max(0, (float)$invoice['amount'] - (float)$invoice['paid_amount']) : 0.0;

/** Payment methods offered on the page. */
function svc_payment_methods(): array
{
    return ['Cash', 'Bank Transfer', 'Card', 'Cheque', 'Online Transfer', 'Other'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security check failed. Try again.');
        header('Location: order_view.php?id=' . $orderId);
        exit();
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_job') {
        try {
            if ($order['status'] === 'Cancelled') {
                throw new RuntimeException('This job is cancelled. You cannot edit it.');
            }

            $clientId = (int)($_POST['customer_id'] ?? 0);
            $orderDate = $_POST['order_date'] ?? '';
            $scheduledRaw = trim($_POST['scheduled_date'] ?? '');
            $staffId = (int)($_POST['staff_id'] ?? 0);
            $status = $_POST['status'] ?? $order['status'];
            $notes = trim($_POST['notes'] ?? '');

            $allowedStatus = ['Pending', 'In Progress', 'Completed'];
            if (!in_array($status, $allowedStatus, true)) {
                throw new RuntimeException('Select a valid job status.');
            }
            if ($clientId <= 0 || $orderDate === '' || !strtotime($orderDate)) {
                throw new RuntimeException('Select a client and a valid order date.');
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE id = ? AND business_id = ?');
            $stmt->execute([$clientId, $businessId]);
            if ((int)$stmt->fetchColumn() !== 1) {
                throw new RuntimeException('The selected client is not in this business.');
            }
            if ($staffId > 0) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM service_staff WHERE id = ? AND business_id = ?');
                $stmt->execute([$staffId, $businessId]);
                if ((int)$stmt->fetchColumn() !== 1) {
                    throw new RuntimeException('The selected team member is not in this business.');
                }
            }
            $scheduled = null;
            if ($scheduledRaw !== '') {
                $ts = strtotime($scheduledRaw);
                if (!$ts) {
                    throw new RuntimeException('Enter a valid schedule date and time.');
                }
                $scheduled = date('Y-m-d H:i:s', $ts);
            }

            $pdo->beginTransaction();
            $pdo->prepare('UPDATE service_orders SET customer_id = ?, order_date = ?, scheduled_date = ?, staff_id = ?, status = ?, notes = ? WHERE id = ? AND business_id = ?')
                ->execute([$clientId, $orderDate, $scheduled, $staffId > 0 ? $staffId : null, $status, $notes !== '' ? $notes : null, $orderId, $businessId]);

            if ($status !== $order['status']) {
                svc_log_event($pdo, (int)$businessId, $orderId, 'Status', 'Status changed from ' . $order['status'] . ' to ' . $status, $userId);
            }
            if ($staffId !== (int)($order['staff_id'] ?? 0)) {
                $staffName = 'Unassigned';
                if ($staffId > 0) {
                    $stmt = $pdo->prepare('SELECT name FROM service_staff WHERE id = ? AND business_id = ?');
                    $stmt->execute([$staffId, $businessId]);
                    $staffName = (string)$stmt->fetchColumn();
                }
                svc_log_event($pdo, (int)$businessId, $orderId, 'Assignment', 'Assigned to ' . $staffName, $userId);
            }
            $pdo->commit();
            setFlash('success', 'Job order updated.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('danger', $e->getMessage());
        }
        header('Location: order_view.php?id=' . $orderId);
        exit();
    }

    if ($action === 'record_payment') {
        try {
            if (!$invoice) {
                throw new RuntimeException('This job has no invoice.');
            }
            if (!empty($invoice['voided_at'])) {
                throw new RuntimeException('This invoice is void and cannot take a payment.');
            }
            $amount = round((float)($_POST['payment_amount'] ?? 0), 2);
            $method = $_POST['payment_method'] ?? 'Bank Transfer';
            $paymentDate = $_POST['payment_date'] ?? date('Y-m-d');

            $methods = svc_payment_methods();
            if (!in_array($method, $methods, true)) {
                $method = 'Other';
            }
            if ($amount <= 0) {
                throw new RuntimeException('Enter a payment amount above zero.');
            }
            if ($amount > $balance + 0.004) {
                throw new RuntimeException('The payment is more than the balance due.');
            }
            $ts = strtotime($paymentDate);
            if (!$ts || date('Y-m-d', $ts) > date('Y-m-d')) {
                throw new RuntimeException('Enter a valid payment date. Future dates are not allowed.');
            }
            $paymentDate = date('Y-m-d', $ts);

            $pdo->beginTransaction();
            $newPaid = round((float)$invoice['paid_amount'] + $amount, 2);
            $newStatus = ($newPaid >= (float)$invoice['amount'] - 0.004) ? 'Paid' : 'Partially Paid';
            $pdo->prepare('UPDATE invoices SET paid_amount = ?, status = ? WHERE id = ? AND business_id = ?')
                ->execute([$newPaid, $newStatus, $invoice['id'], $businessId]);
            $pdo->prepare('UPDATE service_orders SET payment_status = ? WHERE id = ? AND business_id = ?')
                ->execute([$newStatus === 'Paid' ? 'Paid' : 'Partial', $orderId, $businessId]);

            $pdo->prepare("INSERT INTO finance_payments
                (business_id, payment_no, payment_date, direction, party_type, party_id, amount, method, reference, notes, journal_id)
                VALUES (?, NULL, ?, 'in', 'customer', ?, ?, ?, ?, ?, NULL)")
                ->execute([
                    $businessId, $paymentDate, (int)$invoice['customer_id'], $amount, $method,
                    $invoice['invoice_no'], 'Payment against invoice ' . $invoice['invoice_no'],
                ]);
            $paymentId = (int)$pdo->lastInsertId();
            $paymentNo = 'RCPT-' . str_pad((string)$paymentId, 6, '0', STR_PAD_LEFT);
            $journalId = finance_post_receipt($pdo, (int)$businessId, $paymentId, $paymentDate, $amount, $paymentNo . ' · ' . $invoice['invoice_no'], $userId);
            $pdo->prepare('UPDATE finance_payments SET payment_no = ?, journal_id = ? WHERE id = ? AND business_id = ?')
                ->execute([$paymentNo, $journalId, $paymentId, $businessId]);
            svc_log_event($pdo, (int)$businessId, $orderId, 'Payment', formatCurrency($amount) . ' received by ' . $method, $userId);
            $pdo->commit();
            setFlash('success', 'Payment of ' . formatCurrency($amount) . ' recorded.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('danger', $e->getMessage());
        }
        header('Location: order_view.php?id=' . $orderId);
        exit();
    }

    if ($action === 'cancel_job') {
        try {
            if ($order['status'] === 'Cancelled') {
                throw new RuntimeException('This job is already cancelled.');
            }
            $reason = trim($_POST['cancel_reason'] ?? '');
            if ($reason === '') {
                throw new RuntimeException('Write a short reason for the cancellation.');
            }
            if ($invoice && (float)$invoice['paid_amount'] > 0.004) {
                throw new RuntimeException('This invoice has payments. Refund or credit the invoice before you cancel the job.');
            }

            $pdo->beginTransaction();
            $pdo->prepare('UPDATE service_orders SET status = ?, cancelled_at = NOW(), cancel_reason = ? WHERE id = ? AND business_id = ?')
                ->execute(['Cancelled', $reason, $orderId, $businessId]);

            if ($invoice) {
                $pdo->prepare('UPDATE invoices SET status = ?, voided_at = NOW(), void_reason = ? WHERE id = ? AND business_id = ?')
                    ->execute(['Unpaid', 'Job cancelled: ' . $reason, $invoice['id'], $businessId]);
            }
            // Remove the revenue posting so cancelled work does not sit in income.
            finance_delete_source($pdo, (int)$businessId, 'service_order', $orderId);
            svc_log_event($pdo, (int)$businessId, $orderId, 'Cancelled', $reason, $userId);
            $pdo->commit();
            setFlash('success', 'Job cancelled and its invoice voided.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('danger', $e->getMessage());
        }
        header('Location: order_view.php?id=' . $orderId);
        exit();
    }
}

// Fresh copy after a POST redirect.
$stmt = $pdo->prepare("SELECT o.*, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone,
        c.address AS customer_address, s.name AS staff_name
    FROM service_orders o
    JOIN customers c ON c.id = o.customer_id
    LEFT JOIN service_staff s ON s.id = o.staff_id
    WHERE o.id = ? AND o.business_id = ?");
$stmt->execute([$orderId, $businessId]);
$order = $stmt->fetch();

$stmt = $pdo->prepare("SELECT oi.*, sv.name AS service_name, sv.description AS service_description
    FROM order_items oi LEFT JOIN services sv ON sv.id = oi.service_id
    WHERE oi.order_id = ? ORDER BY oi.id ASC");
$stmt->execute([$orderId]);
$items = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT * FROM invoices WHERE order_id = ? AND business_id = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$orderId, $businessId]);
$invoice = $stmt->fetch() ?: null;
$balance = $invoice ? max(0, (float)$invoice['amount'] - (float)$invoice['paid_amount']) : 0.0;
$invoiceVoided = $invoice && !empty($invoice['voided_at']);

$payments = [];
if ($invoice) {
    $stmt = $pdo->prepare("SELECT * FROM finance_payments
        WHERE business_id = ? AND direction = 'in' AND party_type = 'customer' AND reference = ?
        ORDER BY payment_date ASC, id ASC");
    $stmt->execute([$businessId, $invoice['invoice_no']]);
    $payments = $stmt->fetchAll();
}

$events = [];
try {
    $stmt = $pdo->prepare('SELECT * FROM service_order_events WHERE order_id = ? AND business_id = ? ORDER BY id DESC LIMIT 30');
    $stmt->execute([$orderId, $businessId]);
    $events = $stmt->fetchAll();
} catch (PDOException $e) {
    $events = [];
}

$stmt = $pdo->prepare('SELECT id, name FROM customers WHERE business_id = ? ORDER BY name ASC');
$stmt->execute([$businessId]);
$customers = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, name, role FROM service_staff WHERE business_id = ? AND is_active = 1 ORDER BY name ASC');
$stmt->execute([$businessId]);
$staffList = $stmt->fetchAll();

$canCancel = $order['status'] !== 'Cancelled' && (!$invoice || (float)$invoice['paid_amount'] <= 0.004);

$firstServiceId = (int)($items[0]['service_id'] ?? 0);
$scheduleUrl = 'appointments.php?order_id=' . $orderId . '&customer_id=' . (int)$order['customer_id']
    . ($firstServiceId > 0 ? '&service_id=' . $firstServiceId : '')
    . (!empty($order['scheduled_date']) ? '&date=' . date('Y-m-d\TH:i', strtotime($order['scheduled_date'])) : '');

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="service_ui.css?v=<?php echo filemtime(__DIR__ . '/service_ui.css'); ?>">

<div class="svc-page">

<div class="page-header">
    <div>
        <h1 class="page-title">Job <?php echo sanitize($order['order_no']); ?></h1>
        <p class="page-subtitle"><?php echo sanitize($order['customer_name']); ?> · opened <?php echo date('M d, Y', strtotime($order['order_date'])); ?></p>
    </div>
    <div class="page-actions">
        <a href="service_orders.php" class="btn btn-secondary">Back to Orders</a>
        <?php if ($order['status'] !== 'Cancelled'): ?>
            <a href="<?php echo htmlspecialchars($scheduleUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary">Schedule Visit</a>
        <?php endif; ?>
        <?php if ($invoice): ?>
            <a href="invoice_view.php?id=<?php echo (int)$invoice['id']; ?>" class="btn btn-secondary" target="_blank">Print Invoice</a>
        <?php endif; ?>
        <?php if ($canCancel): ?>
            <button type="button" class="btn btn-danger" onclick="openCancelModal()">Cancel Job</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($order['status'] === 'Cancelled'): ?>
    <div class="card" style="padding: 10px 14px; border-left: 4px solid #EF4444; margin-bottom: 12px;">
        <strong style="color:#B91C1C;">This job is cancelled.</strong>
        <span style="color:#475569;">Reason: <?php echo sanitize($order['cancel_reason'] ?? 'Not recorded'); ?></span>
    </div>
<?php endif; ?>

<?php if ($invoiceVoided): ?>
    <div class="card" style="padding: 10px 14px; border-left: 4px solid #F59E0B; margin-bottom: 12px;">
        <strong style="color:#B45309;">The invoice for this job is void.</strong>
        <span style="color:#475569;"><?php echo sanitize($invoice['void_reason'] ?? ''); ?></span>
    </div>
<?php endif; ?>

<div class="svc-grid">
    <div>
        <div class="card" style="padding: 14px; margin-bottom: 12px;">
            <div class="card-head">
                <h3 class="card-title" style="margin:0; font-size: 1rem;">Job Details</h3>
                <?php echo renderStatusBadge($order['status']); ?>
            </div>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="save_job">
                <input type="hidden" name="order_id" value="<?php echo $orderId; ?>">

                <div class="svc-grid">
                    <div class="form-group">
                        <label class="form-label">Client</label>
                        <select name="customer_id" class="form-control" <?php echo $order['status'] === 'Cancelled' ? 'disabled' : ''; ?>>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$c['id'] === (int)$order['customer_id'] ? 'selected' : ''; ?>><?php echo sanitize($c['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Order Date</label>
                        <input type="date" name="order_date" class="form-control" value="<?php echo sanitize($order['order_date']); ?>" <?php echo $order['status'] === 'Cancelled' ? 'disabled' : ''; ?>>
                    </div>
                </div>

                <div class="svc-grid">
                    <div class="form-group">
                        <label class="form-label">Scheduled Visit</label>
                        <input type="datetime-local" name="scheduled_date" class="form-control"
                            value="<?php echo !empty($order['scheduled_date']) ? date('Y-m-d\TH:i', strtotime($order['scheduled_date'])) : ''; ?>"
                            <?php echo $order['status'] === 'Cancelled' ? 'disabled' : ''; ?>>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Assigned Team Member</label>
                        <select name="staff_id" class="form-control" <?php echo $order['status'] === 'Cancelled' ? 'disabled' : ''; ?>>
                            <option value="0">— Unassigned —</option>
                            <?php foreach ($staffList as $s): ?>
                                <option value="<?php echo (int)$s['id']; ?>" <?php echo (int)$s['id'] === (int)($order['staff_id'] ?? 0) ? 'selected' : ''; ?>>
                                    <?php echo sanitize($s['name']); ?><?php echo $s['role'] ? ' (' . sanitize($s['role']) . ')' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-control" <?php echo $order['status'] === 'Cancelled' ? 'disabled' : ''; ?>>
                        <?php foreach (['Pending', 'In Progress', 'Completed'] as $st): ?>
                            <option value="<?php echo $st; ?>" <?php echo $order['status'] === $st ? 'selected' : ''; ?>><?php echo $st; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Job Notes</label>
                    <textarea name="notes" class="form-control" rows="3" placeholder="Scope, access details, client requests" <?php echo $order['status'] === 'Cancelled' ? 'disabled' : ''; ?>><?php echo sanitize($order['notes'] ?? ''); ?></textarea>
                </div>

                <?php if ($order['status'] !== 'Cancelled'): ?>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                <?php endif; ?>
            </form>
        </div>

        <div class="card" style="padding: 0; margin-bottom: 12px;">
            <div style="padding: 12px 14px; border-bottom: 1px solid #E2E8F0;">
                <h3 class="card-title" style="margin:0; font-size: 1rem;">Services on this Job</h3>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr><th>Service</th><th>Qty</th><th>Unit Price</th><th style="text-align:right;">Subtotal</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr><td colspan="4" class="empty-note">No line items on this job.</td></tr>
                        <?php else: ?>
                            <?php foreach ($items as $it): ?>
                                <tr>
                                    <td><strong><?php echo sanitize($it['service_name'] ?? 'Removed service'); ?></strong></td>
                                    <td><?php echo (int)$it['quantity']; ?></td>
                                    <td><?php echo formatCurrency($it['unit_price']); ?></td>
                                    <td style="text-align:right;"><?php echo formatCurrency($it['subtotal']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div style="padding: 12px 14px;">
                <div class="summary-row"><span>Services</span><strong><?php echo formatCurrency((float)$order['total_amount'] - (float)$order['tax_amount']); ?></strong></div>
                <div class="summary-row"><span>Tax (<?php echo (float)$order['tax_rate']; ?>%)</span><strong><?php echo formatCurrency($order['tax_amount']); ?></strong></div>
                <div class="summary-row"><span>Total</span><strong><?php echo formatCurrency($order['total_amount']); ?></strong></div>
            </div>
        </div>
    </div>

    <div>
        <div class="card" style="padding: 14px; margin-bottom: 12px;">
            <h3 class="card-title" style="margin:0 0 8px; font-size: 1rem;">Client</h3>
            <div class="summary-row"><span>Name</span><strong><?php echo sanitize($order['customer_name']); ?></strong></div>
            <div class="summary-row"><span>Phone</span><strong><?php echo sanitize($order['customer_phone'] ?? '—'); ?></strong></div>
            <div class="summary-row"><span>Email</span><strong style="word-break:break-all;"><?php echo sanitize($order['customer_email'] ?? '—'); ?></strong></div>
            <div class="summary-row"><span>Address</span><strong style="text-align:right;"><?php echo sanitize($order['customer_address'] ?? '—'); ?></strong></div>
        </div>

        <div class="card" style="padding: 14px; margin-bottom: 12px;">
            <h3 class="card-title" style="margin:0 0 8px; font-size: 1rem;">Invoice</h3>
            <?php if (!$invoice): ?>
                <p style="color:#64748B; font-size:.85rem; margin:0;">No invoice for this job.</p>
            <?php else: ?>
                <div class="summary-row"><span>Invoice</span><strong><code style="background:#E0F2FE;color:#0369A1;padding:2px 6px;border-radius:4px;"><?php echo sanitize($invoice['invoice_no']); ?></code></strong></div>
                <div class="summary-row"><span>Due Date</span><strong><?php echo date('M d, Y', strtotime($invoice['due_date'])); ?></strong></div>
                <div class="summary-row"><span>Total</span><strong><?php echo formatCurrency($invoice['amount']); ?></strong></div>
                <div class="summary-row"><span>Paid</span><strong style="color:#15803D;"><?php echo formatCurrency($invoice['paid_amount']); ?></strong></div>
                <div class="summary-row"><span>Balance</span><strong style="color:<?php echo $balance > 0 ? '#B91C1C' : '#64748B'; ?>;"><?php echo formatCurrency($balance); ?></strong></div>
                <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:10px;">
                    <a href="invoice_view.php?id=<?php echo (int)$invoice['id']; ?>" class="btn btn-secondary btn-sm" target="_blank">View / Print</a>
                    <?php if ($balance > 0 && !$invoiceVoided): ?>
                        <button type="button" class="btn btn-primary btn-sm" onclick="openPaymentModal()">Receive Payment</button>
                    <?php endif; ?>
                </div>

                <?php if (!empty($payments)): ?>
                    <div style="margin-top:12px; border-top:1px solid #E2E8F0; padding-top:8px;">
                        <div style="font-size:.72rem; font-weight:700; text-transform:uppercase; color:#64748B; margin-bottom:4px;">Payments</div>
                        <?php foreach ($payments as $p): ?>
                            <div class="summary-row">
                                <span><?php echo date('M d, Y', strtotime($p['payment_date'])); ?> · <?php echo sanitize($p['method']); ?></span>
                                <strong><?php echo formatCurrency($p['amount']); ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="card" style="padding: 14px;">
            <h3 class="card-title" style="margin:0 0 8px; font-size: 1rem;">History</h3>
            <?php if (empty($events)): ?>
                <p style="color:#64748B; font-size:.85rem; margin:0;">No activity recorded yet.</p>
            <?php else: ?>
                <div class="timeline">
                    <?php foreach ($events as $ev): ?>
                        <div class="timeline-item">
                            <div class="timeline-dot"></div>
                            <div>
                                <div class="timeline-text"><strong><?php echo sanitize($ev['event']); ?></strong><?php echo $ev['detail'] ? ' · ' . sanitize($ev['detail']) : ''; ?></div>
                                <div class="timeline-meta"><?php echo date('M d, Y H:i', strtotime($ev['created_at'])); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Payment modal -->
<div class="modal-backdrop" id="paymentModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Receive Client Payment</h3>
            <button type="button" class="modal-close" onclick="closePaymentModal()">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="record_payment">
                <input type="hidden" name="order_id" value="<?php echo $orderId; ?>">
                <div class="summary-row"><span>Invoice</span><strong><?php echo sanitize($invoice['invoice_no'] ?? ''); ?></strong></div>
                <div class="summary-row"><span>Balance Due</span><strong><?php echo formatCurrency($balance); ?></strong></div>
                <div class="form-group">
                    <label class="form-label">Amount *</label>
                    <input type="number" name="payment_amount" class="form-control" min="0.01" max="<?php echo $balance; ?>" step="0.01" value="<?php echo number_format($balance, 2, '.', ''); ?>" required>
                </div>
                <div class="svc-grid">
                    <div class="form-group">
                        <label class="form-label">Method</label>
                        <select name="payment_method" class="form-control">
                            <?php foreach (svc_payment_methods() as $m): ?>
                                <option value="<?php echo $m; ?>" <?php echo $m === 'Bank Transfer' ? 'selected' : ''; ?>><?php echo $m; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Payment Date</label>
                        <input type="date" name="payment_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closePaymentModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Record Payment</button>
            </div>
        </form>
    </div>
</div>

<!-- Cancel modal -->
<?php if ($canCancel): ?>
<div class="modal-backdrop" id="cancelModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Cancel this Job</h3>
            <button type="button" class="modal-close" onclick="closeCancelModal()">&times;</button>
        </div>
        <form method="POST" onsubmit="return confirm('Cancel the job and void its invoice?');">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="cancel_job">
                <input type="hidden" name="order_id" value="<?php echo $orderId; ?>">
                <p style="font-size:.85rem; color:#475569; margin-top:0;">The job is marked cancelled, the unpaid invoice is void, and its revenue is removed from the ledger.</p>
                <div class="form-group">
                    <label class="form-label">Reason *</label>
                    <textarea name="cancel_reason" class="form-control" rows="3" required placeholder="e.g. Client postponed the work"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeCancelModal()">Keep Job</button>
                <button type="submit" class="btn btn-danger">Cancel Job</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

</div><!-- /.svc-page -->

<script>
function openPaymentModal() { document.getElementById('paymentModal').classList.add('show'); }
function closePaymentModal() { document.getElementById('paymentModal').classList.remove('show'); }
function openCancelModal() { var m = document.getElementById('cancelModal'); if (m) m.classList.add('show'); }
function closeCancelModal() { var m = document.getElementById('cancelModal'); if (m) m.classList.remove('show'); }
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
