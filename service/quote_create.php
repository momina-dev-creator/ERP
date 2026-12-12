<?php
/**
 * Dizoora ERP - New Service Quote
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
svc_ensure_schema($pdo);
require_once __DIR__ . '/../finance/finance_bootstrap.php';
$finance = finance_settings($pdo, (int)$businessId);
$defaultTaxRate = (float)$finance['tax_rate'];
$taxLabel = $finance['tax_label'];
$userId = (int)($_SESSION['user_id'] ?? 0);
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security check failed. Try again.');
        header('Location: quote_create.php');
        exit();
    }

    $customerId = (int)($_POST['customer_id'] ?? 0);
    $quoteDate = $_POST['quote_date'] ?? date('Y-m-d');
    $validUntil = trim($_POST['valid_until'] ?? '');
    $taxRate = (float)($_POST['tax_rate'] ?? $defaultTaxRate);
    $notes = trim($_POST['notes'] ?? '');
    $serviceIds = $_POST['service_ids'] ?? [];
    $quantities = $_POST['quantities'] ?? [];
    $unitPrices = $_POST['unit_prices'] ?? [];
    $descriptions = $_POST['descriptions'] ?? [];

    try {
        if ($customerId <= 0) {
            throw new RuntimeException('Select a client.');
        }
        if (!strtotime($quoteDate)) {
            throw new RuntimeException('Enter a valid quote date.');
        }
        if ($validUntil !== '' && !strtotime($validUntil)) {
            throw new RuntimeException('Enter a valid expiry date.');
        }
        if ($taxRate < 0 || $taxRate > 100) {
            throw new RuntimeException('Tax rate must be between 0 and 100.');
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE id = ? AND business_id = ?');
        $stmt->execute([$customerId, $businessId]);
        if ((int)$stmt->fetchColumn() !== 1) {
            throw new RuntimeException('The selected client is not in this business.');
        }

        $lines = [];
        $subtotal = 0.0;
        foreach ($serviceIds as $idx => $sid) {
            $sid = (int)$sid;
            $qty = (int)($quantities[$idx] ?? 0);
            $price = round((float)($unitPrices[$idx] ?? 0), 2);
            if ($sid <= 0 || $qty <= 0) {
                continue;
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM services WHERE id = ? AND business_id = ?');
            $stmt->execute([$sid, $businessId]);
            if ((int)$stmt->fetchColumn() !== 1) {
                throw new RuntimeException('A selected service is not in this business.');
            }
            $lineTotal = round($qty * $price, 2);
            $subtotal += $lineTotal;
            $lines[] = [
                'service_id' => $sid,
                'description' => trim((string)($descriptions[$idx] ?? '')),
                'quantity' => $qty,
                'unit_price' => $price,
                'subtotal' => $lineTotal,
            ];
        }
        if (empty($lines)) {
            throw new RuntimeException('Add at least one service line.');
        }

        $subtotal = round($subtotal, 2);
        $taxAmount = round($subtotal * $taxRate / 100, 2);
        $total = round($subtotal + $taxAmount, 2);
        $quoteNo = svc_next_number($pdo, (int)$businessId, 'service_quotes', 'quote_no', 'QTN');

        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO service_quotes
            (business_id, quote_no, customer_id, quote_date, valid_until, status, subtotal, tax_rate, tax_amount, total_amount, notes, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $businessId, $quoteNo, $customerId, date('Y-m-d', strtotime($quoteDate)),
                $validUntil !== '' ? date('Y-m-d', strtotime($validUntil)) : null,
                'Draft', $subtotal, $taxRate, $taxAmount, $total, $notes !== '' ? $notes : null, $userId,
            ]);
        $quoteId = (int)$pdo->lastInsertId();

        $stmtItem = $pdo->prepare('INSERT INTO service_quote_items (quote_id, service_id, description, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($lines as $line) {
            $stmtItem->execute([$quoteId, $line['service_id'], $line['description'] !== '' ? $line['description'] : null, $line['quantity'], $line['unit_price'], $line['subtotal']]);
        }
        $pdo->commit();

        setFlash('success', 'Quote ' . $quoteNo . ' created.');
        header('Location: quote_view.php?id=' . $quoteId);
        exit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }
}

$stmt = $pdo->prepare('SELECT id, name FROM customers WHERE business_id = ? ORDER BY name ASC');
$stmt->execute([$businessId]);
$customers = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, name, price FROM services WHERE business_id = ? ORDER BY name ASC');
$stmt->execute([$businessId]);
$services = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="service_ui.css?v=<?php echo filemtime(__DIR__ . '/service_ui.css'); ?>">

<div class="svc-page">

<div class="page-header">
    <div>
        <h1 class="page-title">New Quote</h1>
        <p class="page-subtitle">Give the client a clear price and a validity date</p>
    </div>
    <div class="page-actions">
        <a href="quotes.php" class="btn btn-secondary">Back to Quotes</a>
    </div>
</div>

<div class="card" style="padding: 14px;">
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

        <div class="svc-grid-3">
            <div class="form-group">
                <label class="form-label">Client *</label>
                <select name="customer_id" class="form-control" required>
                    <option value="">Select client</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?php echo (int)$c['id']; ?>"><?php echo sanitize($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Quote Date *</label>
                <input type="date" name="quote_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Valid Until</label>
                <input type="date" name="valid_until" class="form-control" value="<?php echo date('Y-m-d', strtotime('+14 days')); ?>">
            </div>
        </div>

        <div class="svc-grid">
            <div class="form-group">
                <label class="form-label"><?php echo sanitize($taxLabel); ?> Rate (%)</label>
                <input type="number" name="tax_rate" id="quoteTaxRate" class="form-control" min="0" max="100" step="0.001" value="<?php echo $defaultTaxRate; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Notes / Terms</label>
                <input type="text" name="notes" class="form-control" placeholder="e.g. 50% advance, work starts within 5 days">
            </div>
        </div>

        <h3 style="margin: 6px 0 10px; font-size: .95rem; color:#0F172A;">Quote Lines</h3>

        <div id="quote-items">
            <div class="quote-row" style="display:grid; grid-template-columns: 2.2fr 2fr .7fr 1fr 1fr 38px; gap:8px; align-items:end; padding:8px; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; margin-bottom:8px;">
                <div>
                    <label class="form-label">Service *</label>
                    <select name="service_ids[]" class="form-control quote-service" required onchange="quotePickService(this)">
                        <option value="">Select service</option>
                        <?php foreach ($services as $s): ?>
                            <option value="<?php echo (int)$s['id']; ?>" data-price="<?php echo (float)$s['price']; ?>"><?php echo sanitize($s['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label">Line Note</label>
                    <input type="text" name="descriptions[]" class="form-control" placeholder="Optional detail">
                </div>
                <div>
                    <label class="form-label">Qty</label>
                    <input type="number" name="quantities[]" class="form-control quote-qty" value="1" min="1" required onchange="quoteTotals()">
                </div>
                <div>
                    <label class="form-label">Unit Price</label>
                    <input type="number" name="unit_prices[]" class="form-control quote-price" value="0.00" min="0" step="0.01" required onchange="quoteTotals()">
                </div>
                <div>
                    <label class="form-label">Line Total</label>
                    <input type="text" class="form-control quote-line-total" value="PKR 0.00" readonly>
                </div>
                <div>
                    <button type="button" class="btn btn-danger btn-sm" onclick="quoteRemoveRow(this)" style="width:100%; padding:8px;">&times;</button>
                </div>
            </div>
        </div>

        <button type="button" class="btn btn-secondary btn-sm" onclick="quoteAddRow()" style="margin-bottom:12px;">+ Add Line</button>

        <div style="display:flex; justify-content:flex-end; gap:24px; align-items:center; border-top:1px solid #E2E8F0; padding-top:12px;">
            <div style="text-align:right; font-size:.85rem; color:#475569; line-height:1.7;">
                Subtotal: <strong id="quoteSubtotal">PKR 0.00</strong><br>
                <?php echo sanitize($taxLabel); ?>: <strong id="quoteTax">PKR 0.00</strong><br>
                <span style="font-size:1.05rem; color:#0F172A;">Total: <strong id="quoteTotal">PKR 0.00</strong></span>
            </div>
            <button type="submit" class="btn btn-primary">Save Quote</button>
        </div>
    </form>
</div>

</div><!-- /.svc-page -->

<script>
function quotePickService(select) {
    var row = select.closest('.quote-row');
    var opt = select.options[select.selectedIndex];
    var price = parseFloat(opt.getAttribute('data-price') || 0);
    row.querySelector('.quote-price').value = price.toFixed(2);
    quoteTotals();
}

function quoteTotals() {
    var subtotal = 0;
    document.querySelectorAll('.quote-row').forEach(function (row) {
        var qty = parseFloat(row.querySelector('.quote-qty').value) || 0;
        var price = parseFloat(row.querySelector('.quote-price').value) || 0;
        var line = qty * price;
        subtotal += line;
        row.querySelector('.quote-line-total').value = 'PKR ' + line.toFixed(2);
    });
    var rate = parseFloat(document.getElementById('quoteTaxRate').value) || 0;
    var tax = subtotal * rate / 100;
    document.getElementById('quoteSubtotal').innerText = 'PKR ' + subtotal.toFixed(2);
    document.getElementById('quoteTax').innerText = 'PKR ' + tax.toFixed(2);
    document.getElementById('quoteTotal').innerText = 'PKR ' + (subtotal + tax).toFixed(2);
}

function quoteAddRow() {
    var box = document.getElementById('quote-items');
    var row = box.querySelector('.quote-row').cloneNode(true);
    row.querySelector('.quote-service').value = '';
    row.querySelector('input[name="descriptions[]"]').value = '';
    row.querySelector('.quote-qty').value = 1;
    row.querySelector('.quote-price').value = '0.00';
    row.querySelector('.quote-line-total').value = 'PKR 0.00';
    box.appendChild(row);
    quoteTotals();
}

function quoteRemoveRow(btn) {
    var rows = document.querySelectorAll('.quote-row');
    if (rows.length > 1) {
        btn.closest('.quote-row').remove();
        quoteTotals();
    }
}

document.getElementById('quoteTaxRate').addEventListener('input', quoteTotals);
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
