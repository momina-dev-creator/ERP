<?php
/**
 * Dizoora ERP - Create Sales Order / Invoice Screen
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
require_once __DIR__ . '/module_helper.php';
finance_settings($pdo, (int)$businessId);
sp_ensure_schema($pdo);
$finance = finance_settings($pdo, (int)$businessId);
$taxRate = (float)$finance['tax_rate'];
$taxLabel = $finance['tax_label'];
$userId = (int)($_SESSION['user_id'] ?? 0);
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: sales_create.php');
        exit();
    }

    $customerId = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;
    $saleDate = $_POST['sale_date'] ?? date('Y-m-d');
    $received = round((float)($_POST['received_amount'] ?? 0), 2);
    $productIds = $_POST['product_ids'] ?? [];
    $unitIds = $_POST['unit_ids'] ?? [];
    $quantities = $_POST['quantities'] ?? [];

    if (!empty($productIds)) {
        try {
            $pdo->beginTransaction();

            $invoiceNo = sp_next_number($pdo, 'sales', 'invoice_no', 'INV-' . date('Y'));
            $totalAmount = 0;

            // Verify stock availability & calculate total
            $stmtProduct = $pdo->prepare("SELECT id, name, selling_price, cost_price, stock_quantity FROM products WHERE id = :id");
            $stmtAltFactor = $pdo->prepare("SELECT conversion_factor FROM product_units WHERE product_id = ? AND unit_id = ?");
            $validatedItems = [];
            $cogsTotal = 0.0;

            foreach ($productIds as $idx => $pid) {
                $pid = (int)$pid;
                $uid = !empty($unitIds[$idx]) ? (int)$unitIds[$idx] : null;
                $qty = (int)($quantities[$idx] ?? 0);
                if ($pid > 0 && $qty > 0) {
                    $stmtProduct->execute([':id' => $pid]);
                    $prod = $stmtProduct->fetch();

                    if (!$prod) {
                        throw new Exception("Product ID {$pid} not found.");
                    }

                    $factor = 1.0;
                    if ($uid) {
                        $stmtAltFactor->execute([$pid, $uid]);
                        $foundFactor = $stmtAltFactor->fetchColumn();
                        if ($foundFactor !== false) {
                            $factor = (float)$foundFactor;
                        }
                    }
                    $baseQty = (int)round($qty * $factor);

                    if ($prod['stock_quantity'] < $baseQty) {
                        throw new Exception("Insufficient stock for product '{$prod['name']}'. Available: {$prod['stock_quantity']} base units, Requested: {$baseQty} base units.");
                    }

                    $unitPrice = (float)$prod['selling_price'] * $factor;
                    $subtotal = $qty * $unitPrice;
                    $totalAmount += $subtotal;
                    $cogsTotal += (float)$prod['cost_price'] * $baseQty;

                    $validatedItems[] = [
                        'id' => $pid,
                        'unit_id' => $uid,
                        'factor' => $factor,
                        'qty' => $qty,
                        'base_qty' => $baseQty,
                        'price' => $unitPrice,
                        'subtotal' => $subtotal
                    ];
                }
            }

            if (empty($validatedItems)) {
                throw new Exception("Please select at least one valid product.");
            }

            $taxAmount = round($totalAmount * $taxRate / 100, 2);
            $grandTotal = round($totalAmount + $taxAmount, 2);
            if ($received < 0) {
                throw new Exception('The amount received cannot be negative.');
            }
            if ($received > $grandTotal + 0.004) {
                throw new Exception('The amount received is more than the invoice total of ' . formatCurrency($grandTotal) . '.');
            }

            // Insert Sales Header
            $stmtSale = $pdo->prepare("INSERT INTO sales (business_id, invoice_no, customer_id, total_amount, paid_amount, tax_rate, tax_amount, payment_status, sale_date) VALUES (:business_id, :inv, :customer_id, :total, :paid, :tax_rate, :tax_amount, :status, :sdate)");
            $stmtSale->execute([
                ':business_id' => $businessId,
                ':inv' => $invoiceNo,
                ':customer_id' => $customerId,
                ':total' => $grandTotal,
                ':paid' => 0,
                ':tax_rate' => $taxRate,
                ':tax_amount' => $taxAmount,
                ':status' => 'Pending',
                ':sdate' => $saleDate
            ]);
            $saleId = $pdo->lastInsertId();

            // Insert Sale Items & Deduct Stock
            $stmtItem = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, unit_id, conversion_factor, quantity, unit_price, subtotal) VALUES (:sale_id, :product_id, :unit_id, :factor, :qty, :price, :subtotal)");
            $stmtDeduct = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - :qty WHERE id = :id");
            $stmtLog = $pdo->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (:bid, :pid, 'Out', :qty, :reason)");

            foreach ($validatedItems as $item) {
                $stmtItem->execute([
                    ':sale_id' => $saleId,
                    ':product_id' => $item['id'],
                    ':unit_id' => $item['unit_id'],
                    ':factor' => $item['factor'],
                    ':qty' => $item['qty'],
                    ':price' => $item['price'],
                    ':subtotal' => $item['subtotal']
                ]);

                $stmtDeduct->execute([':qty' => $item['base_qty'], ':id' => $item['id']]);
                $stmtLog->execute([':bid' => $businessId, ':pid' => $item['id'], ':qty' => $item['base_qty'], ':reason' => 'Sale Order ' . $invoiceNo]);
            }

            finance_post_sale($pdo, (int)$businessId, (int)$saleId, $saleDate, (float)$totalAmount, $taxAmount, $cogsTotal, $invoiceNo, $userId);

            if ($received > 0) {
                sp_record_payment($pdo, (int)$businessId, $userId, 'sale', (int)$saleId, $received, $saleDate, 'Cash', 'Paid at counter', 'Invoice ' . $invoiceNo);
            }

            $pdo->commit();
            setFlash('success', 'Sales invoice ' . $invoiceNo . ' saved. Received ' . formatCurrency($received) . '.');
            header('Location: sales.php');
            exit();

        } catch (Exception $e) {
            $pdo->rollBack();
            setFlash('danger', $e->getMessage());
        }
    } else {
        setFlash('danger', 'Please select at least one product.');
    }
}

$stmt = $pdo->prepare("SELECT * FROM customers WHERE business_id = ? ORDER BY name ASC");
$stmt->execute([$businessId]);
$customers = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT p.*, COALESCE(u.short_name, p.unit, 'pcs') AS base_short FROM products p LEFT JOIN units u ON p.base_unit_id = u.id WHERE p.business_id = ? AND p.stock_quantity > 0 ORDER BY p.name ASC");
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

<div class="dash t-cyan">

<?php sp_nav('sales', 'new'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">New Sale Invoice</h1>
        <p class="page-subtitle">Generate customer invoice, calculate order total, and automatically deduct stock inventory</p>
    </div>

    <div>
        <a href="sales.php" class="btn btn-secondary">&larr; Back to Sales History</a>
    </div>
</div>

<div class="card">
    <form action="sales_create.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

        <div class="form-grid-3" style="margin-bottom: 24px;">
            <div class="form-group">
                <label class="form-label">Select Customer</label>
                <select name="customer_id" class="form-control">
                    <option value="">Walk-in Retail Client</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Sale Date *</label>
                <input type="date" name="sale_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label">Amount Received Now (PKR)</label>
                <input type="number" step="0.01" min="0" name="received_amount" class="form-control" value="0.00" placeholder="0.00">
                <div class="muted" style="font-size:.72rem;margin-top:3px;">Full, part or zero. The status follows the amount.</div>
            </div>
        </div>

        <h3 class="section-title">Order Items</h3>

        <div id="sales-items-container">
            <div class="sale-item-row line-row" style="display: grid; grid-template-columns: 2.5fr 1.3fr 1fr 1fr 1fr 40px; gap: 12px; align-items: center; margin-bottom: 12px;">
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Product SKU *</label>
                    <select name="product_ids[]" class="form-control product-select" required onchange="updateSalePrice(this)">
                        <option value="">Select Product</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?php echo $p['id']; ?>" data-price="<?php echo $p['selling_price']; ?>" data-stock="<?php echo $p['stock_quantity']; ?>">
                                <?php echo sanitize($p['name']) . ' (Stock: ' . $p['stock_quantity'] . ' ' . sanitize($p['base_short']) . ') - PKR ' . number_format((float)$p['selling_price'], 2); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Unit</label>
                    <select name="unit_ids[]" class="form-control unit-select" onchange="updateSaleUnitPrice(this)">
                        <option value="" data-factor="1">Base Unit</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Quantity</label>
                    <input type="number" name="quantities[]" class="form-control qty-input" value="1" min="1" required onchange="calculateSaleSubtotal(this)">
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Selling Price (PKR)</label>
                    <input type="number" step="0.01" class="form-control price-input is-computed" value="0.00" readonly>
                </div>
                <div>
                    <label class="form-label" style="font-size: 0.8rem;">Line Subtotal</label>
                    <input type="text" class="form-control subtotal-display is-computed" value="PKR 0.00" readonly>
                </div>
                <div style="margin-top: 24px;">
                    <button type="button" class="btn btn-danger btn-sm" onclick="removeSaleRow(this)" style="padding: 10px;">&times;</button>
                </div>
            </div>
        </div>

        <button type="button" class="btn btn-secondary btn-sm" onclick="addSaleRow()" style="margin-bottom: 24px;">+ Add Product Item</button>

        <div class="form-footer-bar">
            <div class="grand-total" style="text-align: right; line-height: 1.6;">
                <div style="font-size: .82rem; font-weight: 600; color: var(--muted);">
                    Subtotal: <span id="sale-subtotal-display">PKR 0.00</span><br>
                    <?php echo sanitize($taxLabel); ?> (<?php echo number_format($taxRate, 2); ?>%): <span id="sale-tax-display">PKR 0.00</span>
                </div>
                Invoice Total: <span id="grand-total-display">PKR 0.00</span>
            </div>
            <button type="submit" class="btn btn-primary btn-lg">Process & Complete Sale</button>
        </div>
    </form>
</div>

<script>
const productUnitsMap = <?php echo json_encode($productUnitsMap); ?>;

function updateSalePrice(selectElem) {
    const selectedOption = selectElem.options[selectElem.selectedIndex];
    const basePrice = parseFloat(selectedOption.getAttribute('data-price')) || 0;
    const row = selectElem.closest('.sale-item-row');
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

    row.querySelector('.price-input').value = basePrice.toFixed(2);
    calculateSaleSubtotal(selectElem);
}

function updateSaleUnitPrice(unitSelect) {
    const row = unitSelect.closest('.sale-item-row');
    const prodSelect = row.querySelector('.product-select');
    const selectedProd = prodSelect.options[prodSelect.selectedIndex];
    const basePrice = parseFloat(selectedProd ? selectedProd.getAttribute('data-price') : 0) || 0;
    const selectedUnit = unitSelect.options[unitSelect.selectedIndex];
    const factor = parseFloat(selectedUnit ? selectedUnit.getAttribute('data-factor') : 1) || 1;
    row.querySelector('.price-input').value = (basePrice * factor).toFixed(2);
    calculateSaleSubtotal(unitSelect);
}

function calculateSaleSubtotal(elem) {
    const row = elem.closest('.sale-item-row');
    const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
    const price = parseFloat(row.querySelector('.price-input').value) || 0;
    const subtotal = qty * price;
    row.querySelector('.subtotal-display').value = 'PKR ' + subtotal.toFixed(2);
    calculateSaleGrandTotal();
}

const SALE_TAX_RATE = <?php echo json_encode((float)$taxRate); ?>;

function calculateSaleGrandTotal() {
    let total = 0;
    document.querySelectorAll('.sale-item-row').forEach(row => {
        const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
        const price = parseFloat(row.querySelector('.price-input').value) || 0;
        total += (qty * price);
    });
    const tax = total * SALE_TAX_RATE / 100;
    document.getElementById('sale-subtotal-display').innerText = 'PKR ' + total.toFixed(2);
    document.getElementById('sale-tax-display').innerText = 'PKR ' + tax.toFixed(2);
    document.getElementById('grand-total-display').innerText = 'PKR ' + (total + tax).toFixed(2);
}

function addSaleRow() {
    const container = document.getElementById('sales-items-container');
    const firstRow = container.querySelector('.sale-item-row');
    const newRow = firstRow.cloneNode(true);
    newRow.querySelector('.qty-input').value = 1;
    newRow.querySelector('.price-input').value = '0.00';
    newRow.querySelector('.subtotal-display').value = 'PKR 0.00';
    container.appendChild(newRow);
}

function removeSaleRow(btn) {
    const rows = document.querySelectorAll('.sale-item-row');
    if (rows.length > 1) {
        btn.closest('.sale-item-row').remove();
        calculateSaleGrandTotal();
    }
}
</script>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
