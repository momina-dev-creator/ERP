<?php
/**
 * Dizoora ERP - Printable service quote
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
svc_ensure_schema($pdo);
$quoteId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT q.*, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone, c.address AS customer_address
    FROM service_quotes q JOIN customers c ON c.id = q.customer_id
    WHERE q.id = ? AND q.business_id = ?');
$stmt->execute([$quoteId, $businessId]);
$quote = $stmt->fetch();

if (!$quote) {
    setFlash('danger', 'Quote not found in this business.');
    header('Location: quotes.php');
    exit();
}

$stmt = $pdo->prepare('SELECT qi.*, s.name AS service_name, s.description AS service_description
    FROM service_quote_items qi LEFT JOIN services s ON s.id = qi.service_id
    WHERE qi.quote_id = ? ORDER BY qi.id ASC');
$stmt->execute([$quoteId]);
$items = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT business_name, address, phone, logo FROM businesses WHERE id = ?');
$stmt->execute([$businessId]);
$business = $stmt->fetch() ?: ['business_name' => $_SESSION['business_name'] ?? 'Service Business', 'address' => '', 'phone' => '', 'logo' => null];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Quote <?php echo sanitize($quote['quote_no']); ?></title>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #EEF2F7; color: #0F172A; font-family: "Segoe UI", Arial, sans-serif; font-size: 14px; }
    .bar { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; justify-content: space-between; gap: 10px;
        padding: 10px 18px; background: #0F172A; color: #fff; box-shadow: 0 2px 8px rgba(15,23,42,.2); }
    .bar strong { font-size: .95rem; }
    .bar .actions { display: flex; gap: 8px; }
    .btn { display: inline-block; padding: 7px 14px; border-radius: 6px; border: 1px solid #334155; background: #1E293B;
        color: #fff; text-decoration: none; font-size: .8rem; font-weight: 600; cursor: pointer; }
    .btn-primary { background: #0EA5E9; border-color: #0EA5E9; }
    .btn-light { background: #fff; border-color: #fff; color: #0F172A; }
    .paper { max-width: 820px; margin: 22px auto 40px; background: #fff; padding: 34px 38px; border-radius: 8px;
        box-shadow: 0 8px 30px rgba(15,23,42,.12); border-top: 4px solid #14B8A6; }
    .head { display: flex; justify-content: space-between; gap: 20px; border-bottom: 2px solid #E2E8F0; padding-bottom: 16px; }
    .brand { display: flex; gap: 12px; align-items: flex-start; }
    .logo { width: 54px; height: 54px; border-radius: 8px; object-fit: contain; background: #F1F5F9; padding: 4px; }
    .brand h1 { margin: 0; font-size: 1.35rem; }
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
    .notes { margin-top: 22px; padding: 12px 14px; background: #F0FDFA; border-left: 3px solid #14B8A6; font-size: .82rem; color: #334155; white-space: pre-line; }
    .sign { margin-top: 34px; display: flex; justify-content: space-between; gap: 40px; }
    .sign div { flex: 1; border-top: 1px solid #94A3B8; padding-top: 6px; font-size: .76rem; color: #64748B; }
    .foot { margin-top: 26px; border-top: 1px solid #E2E8F0; padding-top: 10px; display: flex; justify-content: space-between; gap: 12px; font-size: .76rem; color: #64748B; }
    @media print {
        @page { margin: 12mm; }
        body { background: #fff; }
        .bar { display: none !important; }
        .paper { box-shadow: none; margin: 0; max-width: none; padding: 0; border-top: 0; }
    }
</style>
</head>
<body>

<div class="bar">
    <strong>Quote <?php echo sanitize($quote['quote_no']); ?></strong>
    <div class="actions">
        <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save PDF</button>
        <a class="btn" href="quote_view.php?id=<?php echo $quoteId; ?>">Back to Quote</a>
        <a class="btn btn-light" href="quotes.php">All Quotes</a>
    </div>
</div>

<div class="paper">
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
            <div class="label">Quotation</div>
            <h2><?php echo sanitize($quote['quote_no']); ?></h2>
            <p>Quote date: <?php echo date('M d, Y', strtotime($quote['quote_date'])); ?></p>
            <p>Valid until: <?php echo !empty($quote['valid_until']) ? date('M d, Y', strtotime($quote['valid_until'])) : 'No expiry'; ?></p>
            <p>Status: <?php echo sanitize($quote['status']); ?></p>
        </div>
    </div>

    <div class="parties">
        <div class="party">
            <h3>Prepared For</h3>
            <p class="name"><?php echo sanitize($quote['customer_name']); ?></p>
            <?php if (!empty($quote['customer_address'])): ?><p><?php echo sanitize($quote['customer_address']); ?></p><?php endif; ?>
            <?php if (!empty($quote['customer_phone'])): ?><p><?php echo sanitize($quote['customer_phone']); ?></p><?php endif; ?>
            <?php if (!empty($quote['customer_email'])): ?><p><?php echo sanitize($quote['customer_email']); ?></p><?php endif; ?>
        </div>
        <div class="party" style="text-align:right;">
            <h3>Quotation Summary</h3>
            <p class="name"><?php echo count($items); ?> service line(s)</p>
            <p>This is a price offer, not a tax invoice.</p>
            <p>Prices are valid until the date shown.</p>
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
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <strong><?php echo sanitize($item['service_name'] ?? 'Service'); ?></strong>
                            <?php if (!empty($item['description'])): ?><div class="sub"><?php echo sanitize($item['description']); ?></div>
                            <?php elseif (!empty($item['service_description'])): ?><div class="sub"><?php echo sanitize($item['service_description']); ?></div><?php endif; ?>
                        </td>
                        <td><?php echo (int)$item['quantity']; ?></td>
                        <td class="right"><?php echo formatCurrency($item['unit_price']); ?></td>
                        <td class="right"><?php echo formatCurrency($item['subtotal']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="totals">
        <div class="row"><span>Subtotal</span><span><?php echo formatCurrency($quote['subtotal']); ?></span></div>
        <div class="row"><span>Tax (<?php echo (float)$quote['tax_rate']; ?>%)</span><span><?php echo formatCurrency($quote['tax_amount']); ?></span></div>
        <div class="row total"><span>Total</span><span><?php echo formatCurrency($quote['total_amount']); ?></span></div>
    </div>

    <?php if (!empty($quote['notes'])): ?>
        <div class="notes"><strong>Notes and terms</strong><br><?php echo nl2br(sanitize($quote['notes'])); ?></div>
    <?php endif; ?>

    <div class="sign">
        <div>Client acceptance (name and signature)</div>
        <div>Date</div>
    </div>

    <div class="foot">
        <div>Thank you for the opportunity to quote.</div>
        <div><?php echo sanitize($business['business_name']); ?> · <?php echo sanitize($business['phone'] ?? ''); ?></div>
    </div>
</div>

</body>
</html>
