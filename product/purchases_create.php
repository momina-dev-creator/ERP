<?php
/**
 * Dizoora ERP - Create Purchase Order Screen
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
require_once __DIR__ . '/module_helper.php';
finance_settings($pdo, (int)$businessId);
sp_ensure_schema($pdo);
$finance = finance_settings($pdo, (int)$businessId);
$defaultTaxRate = (float)$finance['tax_rate'];
$taxLabel = $finance['tax_label'];
$userId = (int)($_SESSION['user_id'] ?? 0);
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: purchases_create.php');
        exit();
    }

    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $purchaseDate = $_POST['purchase_date'] ?? date('Y-m-d');
    $status = $_POST['status'] ?? 'Received';
    $taxRate = max(0.0, min(100.0, (float)($_POST['tax_rate'] ?? 0)));
    $paidNow = round((float)($_POST['paid_now'] ?? 0), 2);
    $productIds = $_POST['product_ids'] ?? [];
    $unitIds = $_POST['unit_ids'] ?? [];
    $quantities = $_POST['quantities'] ?? [];
    $unitCosts = $_POST['unit_costs'] ?? [];

    if ($supplierId > 0 && !empty($productIds)) {
        try {
            $pdo->beginTransaction();

            $refNo = sp_next_number($pdo, 'purchases', 'reference_no', 'PO-' . date('Y'));
            $totalAmount = 0;

            // Calculate total
            foreach ($productIds as $idx => $pid) {
                $qty = (int)($quantities[$idx] ?? 0);
                $cost = (float)($unitCosts[$idx] ?? 0);
                if ($pid > 0 && $qty > 0) {
                    $totalAmount += ($qty * $cost);
                }
            }

            $netAmount = $totalAmount;
            $taxAmount = round($netAmount * $taxRate / 100, 2);
            $grandTotal = round($netAmount + $taxAmount, 2);

            if ($paidNow < 0) {
                throw new Exception('The paid amount cannot be negative.');
            }
            if ($paidNow > $grandTotal + 0.004) {
                throw new Exception('The paid amount is more than the order total of ' . formatCurrency($grandTotal) . '.');
            }
            if ($paidNow > 0 && $status !== 'Received') {
                throw new Exception('Receive the goods before you pay the supplier.');
            }

            // Insert purchase header
            $stmtHead = $pdo->prepare("INSERT INTO purchases (business_id, reference_no, supplier_id, total_amount, tax_rate, tax_amount, status, purchase_date) VALUES (:business_id, :ref, :supplier_id, :total, :tax_rate, :tax_amount, :status, :pdate)");
            $stmtHead->execute([
                ':business_id' => $businessId,
                ':ref' => $refNo,
                ':supplier_id' => $supplierId,
                ':total' => $grandTotal,
                ':tax_rate' => $taxRate,
                ':tax_amount' => $taxAmount,
                ':status' => $status,
                ':pdate' => $purchaseDate
            ]);
            $purchaseId = $pdo->lastInsertId();

            // Insert purchase items & update stock
            $stmtItem = $pdo->prepare("INSERT INTO purchase_items (purchase_id, product_id, unit_id, conversion_factor, quantity, unit_cost, total_cost) VALUES (:purchase_id, :product_id, :unit_id, :factor, :qty, :cost, :total)");
            $stmtStock = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + :qty, cost_price = :cost WHERE id = :id");
            $stmtLog = $pdo->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (:bid, :pid, 'In', :qty, :reason)");
            $stmtAltFactor = $pdo->prepare("SELECT conversion_factor FROM product_units WHERE product_id = ? AND unit_id = ?");

            foreach ($productIds as $idx => $pid) {
                $pid = (int)$pid;
                $uid = !empty($unitIds[$idx]) ? (int)$unitIds[$idx] : null;
                $qty = (int)($quantities[$idx] ?? 0);
                $cost = (float)($unitCosts[$idx] ?? 0);
                if ($pid > 0 && $qty > 0) {
                    $factor = 1.0;
                    if ($uid) {
                        $stmtAltFactor->execute([$pid, $uid]);
                        $foundFactor = $stmtAltFactor->fetchColumn();
                        if ($foundFactor !== false) {
                            $factor = (float)$foundFactor;
                        }
                    }
                    $baseQty = (int)round($qty * $factor);
                    $unitCostInBase = ($factor > 0) ? ($cost / $factor) : $cost;
                    $subtotal = $qty * $cost;
                    $stmtItem->execute([
                        ':purchase_id' => $purchaseId,
                        ':product_id' => $pid,
                        ':unit_id' => $uid,
                        ':factor' => $factor,
                        ':qty' => $qty,
                        ':cost' => $cost,
                        ':total' => $subtotal
                    ]);

                    if ($status === 'Received') {
                        $stmtStock->execute([':qty' => $baseQty, ':cost' => $unitCostInBase, ':id' => $pid]);
                        $stmtLog->execute([':bid' => $businessId, ':pid' => $pid, ':qty' => $baseQty, ':reason' => 'Purchase Order ' . $refNo]);
                    }
                }
            }

            // A pending order is a draft, so the supplier bill is posted only when the goods arrive.
            if ($status === 'Received') {
                finance_post_purchase($pdo, (int)$businessId, (int)$purchaseId, $purchaseDate, (float)$netAmount, $taxAmount, $refNo, $userId);
                if ($paidNow > 0) {
                    sp_record_payment($pdo, (int)$businessId, $userId, 'purchase', (int)$purchaseId, $paidNow, $purchaseDate, 'Cash', 'Paid at order', 'Purchase ' . $refNo);
                }
            }

            $pdo->commit();
            setFlash('success', $status === 'Received'
                ? 'Purchase order ' . $refNo . ' received. Stock is updated and the bill is posted.'
                : 'Purchase order ' . $refNo . ' saved as pending. Receive it when the goods arrive.');
            header('Location: purchases.php');
            exit();

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('danger', 'Error creating purchase order: ' . $e->getMessage());
        }
    } else {
        setFlash('danger', 'Please select a supplier and at least one valid product.');
    }
}

$stmt = $pdo->prepare("SELECT * FROM suppliers WHERE business_id = ? ORDER BY name ASC");
$stmt->execute([$businessId]);
$suppliers = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT p.*, COALESCE(u.short_name, p.unit, 'pcs') AS base_short FROM products p LEFT JOIN units u ON p.base_unit_id = u.id WHERE p.business_id = ? ORDER BY p.name ASC");
$stmt->execute([$businessId]);
$products = $stmt->fetchAll();

// Build units map per product (base unit + alternative units)
$productUnitsMap = [];
foreach ($products as $p) {
    $pid = (int)$p['id'];
    $productUnitsMap[$pid] = [[
        'unit_id' => $p['base_unit_id'] ?: '',
        'label' => $p['base_short'] . ' (Base)',
        'factor' => 1
    ]];
}
$puRows = $pdo->query("SELECT pu.product_id, pu.unit_id, pu.conversion_factor, u.short_name FROM product_units pu JOIN units u ON pu.unit_id = u.id ORDER BY pu.conversion_factor ASC")->fetchAll();
foreach ($puRows as $pu) {
    $pid = (int)$pu['product_id'];
    if (isset($productUnitsMap[$pid])) {
        $productUnitsMap[$pid][] = [
            'unit_id' => (int)$pu['unit_id'],
            'label' => $pu['short_name'] . ' (= ' . (float)$pu['conversion_factor'] . ' base)',
            'factor' => (float)$pu['conversion_factor']
        ];
    }
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-violet">

<?php sp_nav('purchases', 'new'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">New Purchase Order</h1>
        <p class="page-subtitle">Procure stock items from suppliers, update warehouse inventory and record cost price</p>
    </div>

    <div>
        <a href="purchases.php" class="btn btn-secondary">&larr; Back to Purchases</a>
    </div>
</div>

<div class="card">
    <form action="purchases_create.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

        <div class="form-grid-3" style="margin-bottom: 24px;">
            <div class="form-group">
                <label class="form-label">Select Supplier *</label>
                <select name="supplier_id" class="form-control" required>
                    <option value="">Select Supplier</option>
                    <?php foreach ($suppliers as $s): ?>
                        <option value="<?php echo $s['id']; ?>"><?php echo sanitize($s['name']) . ($s['company'] ? ' (' . sanitize($s['company']) . ')' : ''); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Purchase Date *</label>
                <input type="date" name="purchase_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label">Order Status *</label>
                <select name="status" class="form-control" required>
                    <option value="Received">Received (Update Stock Immediately)</option>
                    <option value="Pending">Pending (Draft Order)</option>
                </select>
            </div>
        </div>

        <h3 class="section-title">Order Line Items</h3>

        <div id="purchase-items-container">
            <div class="purchase-item-row line-row" style="display: grid; grid-template-columns: 2.5fr 1.3fr 1fr 1fr 1fr 40px; gap: 12px; align-items: center; margin-bottom: 12px;">
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Product</label>
                    <select name="product_ids[]" class="form-control product-select" required onchange="updateRowPrice(this)">
                        <option value="">Select Product</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?php echo $p['id']; ?>" data-cost="<?php echo $p['cost_price']; ?>">
                                <?php echo sanitize($p['name']) . ' [' . sanitize($p['sku']) . ']'; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Unit</label>
                    <select name="unit_ids[]" class="form-control unit-select" onchange="updateRowUnitCost(this)">
                        <option value="" data-factor="1">Base Unit</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Quantity</label>
                    <input type="number" name="quantities[]" class="form-control qty-input" value="1" min="1" required onchange="calculateRowSubtotal(this)">
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Unit Cost (PKR)</label>
                    <input type="number" step="0.01" name="unit_costs[]" class="form-control cost-input" value="0.00" required onchange="calculateRowSubtotal(this)">
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Subtotal</label>
                    <input type="text" class="form-control subtotal-display is-computed" value="PKR 0.00" readonly>
                </div>
                <div style="margin-top: 24px;">
                    <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)" style="padding: 10px;">&times;</button>
                </div>
            </div>
        </div>

        <button type="button" class="btn btn-secondary btn-sm" onclick="addPurchaseRow()" style="margin-bottom: 24px;">+ Add Another Product</button>

        <div class="form-footer-bar">
            <div class="form-group" style="margin: 0; width: 140px;">
                <label class="form-label">Paid Now (PKR)</label>
                <input type="number" step="0.01" min="0" name="paid_now" class="form-control" value="0.00">
            </div>
            <div class="form-group" style="margin: 0; width: 120px;">
                <label class="form-label"><?php echo sanitize($taxLabel); ?> %</label>
                <input type="number" step="0.001" min="0" max="100" name="tax_rate" id="purchaseTaxRate" class="form-control" value="<?php echo number_format($defaultTaxRate, 3, '.', ''); ?>" oninput="calculateGrandTotal()">
            </div>
            <div class="grand-total" style="text-align: right; line-height: 1.6;">
                <div style="font-size: .82rem; font-weight: 600; color: var(--muted);">
                    Subtotal: <span id="purchase-subtotal-display">PKR 0.00</span><br>
                    Tax: <span id="purchase-tax-display">PKR 0.00</span>
                </div>
                Grand Total: <span id="grand-total-display">PKR 0.00</span>
            </div>
            <button type="submit" class="btn btn-primary btn-lg">Submit Purchase Order</button>
        </div>
    </form>
</div>

<script>
const productUnitsMap = <?php echo json_encode($productUnitsMap); ?>;

function updateRowPrice(selectElem) {
    const selectedOption = selectElem.options[selectElem.selectedIndex];
    const baseCost = parseFloat(selectedOption.getAttribute('data-cost')) || 0;
    const row = selectElem.closest('.purchase-item-row');
    const unitSelect = row.querySelector('.unit-select');
    const pid = selectElem.value;

    unitSelect.innerHTML = '';
    const units = productUnitsMap[pid] || [{ unit_id: '', label: 'Base Unit', factor: 1 }];
    units.forEach(u => {
        const opt = document.createElement('option');
        opt.value = u.unit_id;
        opt.textContent = u.label;
        opt.setAttribute('data-factor', u.factor);
        unitSelect.appendChild(opt);
    });

    row.querySelector('.cost-input').value = baseCost.toFixed(2);
    calculateRowSubtotal(selectElem);
}

function updateRowUnitCost(unitSelect) {
    const row = unitSelect.closest('.purchase-item-row');
    const prodSelect = row.querySelector('.product-select');
    const selectedProd = prodSelect.options[prodSelect.selectedIndex];
    const baseCost = parseFloat(selectedProd ? selectedProd.getAttribute('data-cost') : 0) || 0;
    const selectedUnit = unitSelect.options[unitSelect.selectedIndex];
    const factor = parseFloat(selectedUnit ? selectedUnit.getAttribute('data-factor') : 1) || 1;
    row.querySelector('.cost-input').value = (baseCost * factor).toFixed(2);
    calculateRowSubtotal(unitSelect);
}

function calculateRowSubtotal(elem) {
    const row = elem.closest('.purchase-item-row');
    const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
    const cost = parseFloat(row.querySelector('.cost-input').value) || 0;
    const subtotal = qty * cost;
    row.querySelector('.subtotal-display').value = 'PKR ' + subtotal.toFixed(2);
    calculateGrandTotal();
}

function calculateGrandTotal() {
    let total = 0;
    document.querySelectorAll('.purchase-item-row').forEach(row => {
        const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
        const cost = parseFloat(row.querySelector('.cost-input').value) || 0;
        total += (qty * cost);
    });
    const rate = parseFloat(document.getElementById('purchaseTaxRate').value) || 0;
    const tax = total * rate / 100;
    document.getElementById('purchase-subtotal-display').innerText = 'PKR ' + total.toFixed(2);
    document.getElementById('purchase-tax-display').innerText = 'PKR ' + tax.toFixed(2);
    document.getElementById('grand-total-display').innerText = 'PKR ' + (total + tax).toFixed(2);
}

function addPurchaseRow() {
    const container = document.getElementById('purchase-items-container');
    const firstRow = container.querySelector('.purchase-item-row');
    const newRow = firstRow.cloneNode(true);
    newRow.querySelector('.qty-input').value = 1;
    newRow.querySelector('.cost-input').value = '0.00';
    newRow.querySelector('.subtotal-display').value = 'PKR 0.00';
    container.appendChild(newRow);
}

function removeRow(btn) {
    const rows = document.querySelectorAll('.purchase-item-row');
    if (rows.length > 1) {
        btn.closest('.purchase-item-row').remove();
        calculateGrandTotal();
    }
}
</script>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
