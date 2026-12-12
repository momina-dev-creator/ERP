<?php
/**
 * Dizoora ERP - Printable service invoice
 *
 * A clean invoice page for the client. Use the Print button and
 * "Save as PDF" in the browser print window to make a PDF.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
require_once __DIR__ . '/../finance/finance_bootstrap.php';
svc_ensure_schema($pdo);
$csrfToken = generateCSRFToken();
$invoiceId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare("SELECT i.*, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone,
        c.address AS customer_address, o.order_no, o.order_date, o.notes AS job_notes, o.status AS job_status,
        st.name AS staff_name
    FROM invoices i
    JOIN customers c ON c.id = i.customer_id
    JOIN service_orders o ON o.id = i.order_id
    LEFT JOIN service_staff st ON st.id = o.staff_id
    WHERE i.id = ? AND i.business_id = ?");
$stmt->execute([$invoiceId, $businessId]);
$invoice = $stmt->fetch();

if (!$invoice) {
    setFlash('danger', 'Invoice not found in this business.');
    header('Location: invoices.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_due_date') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security check failed. Try again.');
    } elseif (!empty($invoice['voided_at']) || $invoice['status'] === 'Paid') {
        setFlash('danger', 'A paid or void invoice cannot change its due date.');
    } else {
        $due = $_POST['due_date'] ?? '';
        $ts = strtotime($due);
        if (!$ts) {
            setFlash('danger', 'Enter a valid due date.');
        } else {
            $pdo->prepare('UPDATE invoices SET due_date = ? WHERE id = ? AND business_id = ?')
                ->execute([date('Y-m-d', $ts), $invoiceId, $businessId]);
            if (function_exists('svc_log_event')) {
                svc_log_event($pdo, (int)$businessId, (int)$invoice['order_id'], 'Invoice', 'Due date changed to ' . date('M d, Y', $ts), (int)($_SESSION['user_id'] ?? 0));
            }
            setFlash('success', 'Due date updated.');
        }
    }
    header('Location: invoice_view.php?id=' . $invoiceId);
    exit();
}

$stmt = $pdo->prepare("SELECT oi.*, sv.name AS service_name, sv.description AS service_description
    FROM order_items oi LEFT JOIN services sv ON sv.id = oi.service_id
    WHERE oi.order_id = ? ORDER BY oi.id ASC");
$stmt->execute([(int)$invoice['order_id']]);
$items = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT * FROM finance_payments
    WHERE business_id = ? AND direction = 'in' AND party_type = 'customer' AND reference = ?
    ORDER BY payment_date ASC, id ASC");
$stmt->execute([$businessId, $invoice['invoice_no']]);
$payments = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT business_name, address, phone, logo FROM businesses WHERE id = ?');
$stmt->execute([$businessId]);
$business = $stmt->fetch() ?: ['business_name' => $_SESSION['business_name'] ?? 'Service Business', 'address' => '', 'phone' => '', 'logo' => null];

$net = round((float)$invoice['amount'] - (float)$invoice['tax_amount'], 2);
$balance = max(0, (float)$invoice['amount'] - (float)$invoice['paid_amount']);
$isVoid = !empty($invoice['voided_at']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Invoice <?php echo sanitize($invoice['invoice_no']); ?></title>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #EEF2F7; color: #0F172A; font-family: "Segoe UI", Arial, sans-serif; font-size: 14px; }
    .bar { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; justify-content: space-between; gap: 10px;
        padding: 10px 18px; background: #0F172A; color: #fff; box-shadow: 0 2px 8px rgba(15,23,42,.2); }
    .bar strong { font-size: .95rem; letter-spacing: .2px; }
    .bar .actions { display: flex; gap: 8px; }
    .btn { display: inline-block; padding: 7px 14px; border-radius: 6px; border: 1px solid #334155; background: #1E293B;
        color: #fff; text-decoration: none; font-size: .8rem; font-weight: 600; cursor: pointer; }
    .btn-primary { background: #0EA5E9; border-color: #0EA5E9; }
    .btn-light { background: #fff; border-color: #fff; color: #0F172A; }
    .paper { max-width: 820px; margin: 22px auto 40px; background: #fff; padding: 34px 38px; border-radius: 8px;
        box-shadow: 0 8px 30px rgba(15,23,42,.12); border-top: 4px solid #14B8A6; position: relative; }
    .head { display: flex; justify-content: space-between; gap: 20px; border-bottom: 2px solid #E2E8F0; padding-bottom: 16px; }
    .brand { display: flex; gap: 12px; align-items: flex-start; }
    .logo { width: 54px; height: 54px; border-radius: 8px; object-fit: contain; background: #F1F5F9; padding: 4px; }
    .brand h1 { margin: 0; font-size: 1.35rem; color: #0F172A; letter-spacing: .2px; }
    .brand p { margin: 2px 0 0; font-size: .78rem; color: #64748B; white-space: pre-line; }
    .doc { text-align: right; }
    .doc .label { font-size: .68rem; font-weight: 800; letter-spacing: 1.5px; text-transform: uppercase; color: #14B8A6; }
    .doc h2 { margin: 2px 0 6px; font-size: 1.5rem; }
    .doc p { margin: 2px 0; font-size: .8rem; color: #475569; }
    .parties { display: flex; justify-content: space-between; gap: 24px; padding: 18px 0; }
    .party h3 { margin: 0 0 6px; font-size: .68rem; text-transform: uppercase; letter-spacing: .8px; color: #64748B; }
    .party p { margin: 1px 0; font-size: .85rem; }
    .party .name { font-weight: 800; font-size: .95rem; }
    table { width: 100%; border-collapse: collapse; margin-top: 6px; }
    thead th { background: #0F172A; color: #fff; text-align: left; font-size: .68rem; text-transform: uppercase;
        letter-spacing: .6px; padding: 8px 10px; }
    thead th.right { text-align: right; }
    tbody td { padding: 8px 10px; border-bottom: 1px solid #EEF2F7; font-size: .85rem; vertical-align: top; }
    tbody td.right { text-align: right; white-space: nowrap; }
    tbody tr:nth-child(even) { background: #F8FAFC; }
    .sub { color: #64748B; font-size: .76rem; }
    .totals { width: 300px; margin-left: auto; margin-top: 12px; }
    .totals .row { display: flex; justify-content: space-between; padding: 5px 0; font-size: .88rem; border-bottom: 1px dashed #E2E8F0; }
    .totals .row.total { border-bottom: 0; border-top: 2px solid #0F172A; margin-top: 4px; padding-top: 8px; font-size: 1rem; font-weight: 800; }
    .totals .row.paid { color: #15803D; }
    .totals .row.balance { color: #B91C1C; font-weight: 800; }
    .notes { margin-top: 22px; padding: 12px 14px; background: #F0FDFA; border-left: 3px solid #14B8A6; font-size: .82rem; color: #334155; white-space: pre-line; }
    .foot { margin-top: 26px; border-top: 1px solid #E2E8F0; padding-top: 10px; display: flex; justify-content: space-between; gap: 12px; font-size: .76rem; color: #64748B; }
    .void { position: absolute; top: 40%; left: 50%; transform: translate(-50%, -50%) rotate(-18deg); border: 6px solid #EF4444;
        color: #EF4444; font-size: 4rem; font-weight: 900; letter-spacing: 6px; padding: 4px 26px; border-radius: 10px; opacity: .28; pointer-events: none; }
    .due-form { display: flex; align-items: center; gap: 8px; margin-top: 8px; }
    .due-form input[type=date] { padding: 5px 8px; border: 1px solid #CBD5E1; border-radius: 5px; font-size: .8rem; }
    .due-form button { padding: 5px 10px; border: 1px solid #99F6E4; background: #F0FDFA; color: #0F766E; border-radius: 5px; font-size: .76rem; font-weight: 700; cursor: pointer; }
    .paid-list { margin-top: 10px; font-size: .8rem; color: #475569; }
    @media print {
        @page { margin: 12mm; }
        body { background: #fff; }
        .bar, .no-print { display: none !important; }
        .paper { box-shadow: none; margin: 0; max-width: none; padding: 0; border-top: 0; }
        .void { opacity: .35; }
    }
</style>
</head>
<body>

<div class="bar no-print">
    <strong>Invoice <?php echo sanitize($invoice['invoice_no']); ?></strong>
    <div class="actions">
        <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save PDF</button>
        <a class="btn" href="order_view.php?id=<?php echo (int)$invoice['order_id']; ?>">Back to Job</a>
        <a class="btn btn-light" href="invoices.php">All Invoices</a>
    </div>
</div>

<div class="paper">
    <?php if ($isVoid): ?><div class="void">VOID</div><?php endif; ?>

    <div class="head">
        <div class="brand">
            <?php if (!empty($business['logo']) && file_exists(__DIR__ . '/../' . $business['logo'])): ?>
                <img class="logo" src="../<?php echo sanitize($business['logo']); ?>" alt="Logo">
            <?php endif; ?>
            <div>
                <h1><?php echo sanitize($business['business_name']); ?></h1>
                <p><?php echo sanitize($business['address'] ?? ''); ?><?php echo !empty($business['phone']) ? "\n" . sanitize($business['phone']) : ''; ?></p>
            </div>
        </div>
        <div class="doc">
            <div class="label">Service Invoice</div>
            <h2><?php echo sanitize($invoice['invoice_no']); ?></h2>
            <p>Invoice date: <?php echo date('M d, Y', strtotime($invoice['created_at'])); ?></p>
            <p>Due date: <?php echo date('M d, Y', strtotime($invoice['due_date'])); ?></p>
            <p>Job order: <?php echo sanitize($invoice['order_no']); ?></p>
        </div>
    </div>

    <div class="parties">
        <div class="party">
            <h3>Bill To</h3>
            <p class="name"><?php echo sanitize($invoice['customer_name']); ?></p>
            <?php if (!empty($invoice['customer_address'])): ?><p><?php echo sanitize($invoice['customer_address']); ?></p><?php endif; ?>
            <?php if (!empty($invoice['customer_phone'])): ?><p><?php echo sanitize($invoice['customer_phone']); ?></p><?php endif; ?>
            <?php if (!empty($invoice['customer_email'])): ?><p><?php echo sanitize($invoice['customer_email']); ?></p><?php endif; ?>
        </div>
        <div class="party" style="text-align:right;">
            <h3>Service Details</h3>
            <p class="name"><?php echo date('M d, Y', strtotime($invoice['order_date'])); ?></p>
            <p>Technician: <?php echo sanitize($invoice['staff_name'] ?? 'Not assigned'); ?></p>
            <p>Job status: <?php echo sanitize($invoice['job_status']); ?></p>
            <p><strong>Status: <?php echo $isVoid ? 'VOID' : sanitize($invoice['status']); ?></strong></p>
            <?php if (!$isVoid && $invoice['status'] !== 'Paid'): ?>
                <form method="POST" class="due-form no-print">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="action" value="set_due_date">
                    <input type="hidden" name="id" value="<?php echo $invoiceId; ?>">
                    <input type="date" name="due_date" value="<?php echo sanitize($invoice['due_date']); ?>">
                    <button type="submit">Set due date</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Service</th>
                <th>Qty</th>
                <th class="right">Unit Price</th>
                <th class="right">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($items)): ?>
                <tr><td colspan="4" style="text-align:center; color:#64748B;">No line items.</td></tr>
            <?php else: ?>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td>
                            <strong><?php echo sanitize($it['service_name'] ?? 'Service'); ?></strong>
                            <?php if (!empty($it['service_description'])): ?><div class="sub"><?php echo sanitize($it['service_description']); ?></div><?php endif; ?>
                        </td>
                        <td><?php echo (int)$it['quantity']; ?></td>
                        <td class="right"><?php echo formatCurrency($it['unit_price']); ?></td>
                        <td class="right"><?php echo formatCurrency($it['subtotal']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="totals">
        <div class="row"><span>Subtotal</span><span><?php echo formatCurrency($net); ?></span></div>
        <div class="row"><span><?php echo (float)$invoice['tax_rate'] > 0 ? 'Tax (' . (float)$invoice['tax_rate'] . '%)' : 'Tax'; ?></span><span><?php echo formatCurrency($invoice['tax_amount']); ?></span></div>
        <div class="row total"><span>Total</span><span><?php echo formatCurrency($invoice['amount']); ?></span></div>
        <div class="row paid"><span>Paid</span><span><?php echo formatCurrency($invoice['paid_amount']); ?></span></div>
        <div class="row balance"><span>Balance Due</span><span><?php echo formatCurrency($balance); ?></span></div>
    </div>

    <?php if (!empty($payments)): ?>
        <div class="paid-list">
            <strong>Payments received</strong>
            <?php foreach ($payments as $p): ?>
                <div><?php echo date('M d, Y', strtotime($p['payment_date'])); ?> · <?php echo sanitize($p['method']); ?> · <?php echo formatCurrency($p['amount']); ?><?php echo !empty($p['payment_no']) ? ' · ' . sanitize($p['payment_no']) : ''; ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($invoice['job_notes'])): ?>
        <div class="notes"><strong>Job notes</strong><br><?php echo nl2br(sanitize($invoice['job_notes'])); ?></div>
    <?php endif; ?>

    <?php if ($isVoid): ?>
        <div class="notes" style="background:#FEF2F2; border-left-color:#EF4444;">
            <strong>Void invoice.</strong> <?php echo sanitize($invoice['void_reason'] ?? 'This invoice is cancelled.'); ?>
        </div>
    <?php endif; ?>

    <div class="foot">
        <div>Thank you for your business.</div>
        <div><?php echo sanitize($business['business_name']); ?> · <?php echo sanitize($business['phone'] ?? ''); ?></div>
    </div>
</div>

<script>
    // Print with a clean document title, for a tidy PDF file name.
    window.addEventListener('beforeprint', function () {
        document.title = 'Invoice-<?php echo sanitize($invoice['invoice_no']); ?>';
    });
</script>
</body>
</html>
