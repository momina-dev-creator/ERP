<?php
/**
 * Dizoora ERP - Demo data seeder
 *
 * Fills the product and service workspaces with realistic demo records:
 * categories, units, products, suppliers, customers, purchases, sales,
 * payments, returns, expenses, service orders, invoices, appointments,
 * budgets, fixed assets and a few platform rows.
 *
 * Run from the command line:
 *   php database/seed_demo_data.php            (first product + first service business)
 *   php database/seed_demo_data.php 5 2        (product business 5 + service business 2)
 * Safe to run again: every block checks for its own demo rows first.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this script from the command line.');
}

require_once __DIR__ . '/../config/product_database.php';
require_once __DIR__ . '/../config/service_database.php';
require_once __DIR__ . '/../finance/finance_bootstrap.php';

$product = getProductDBConnection();
$service = getServiceDBConnection();
$taxRate = 17.0;
$yr = date('Y');
$today = new DateTimeImmutable('today');
$day = static function (int $offset) use ($today): string {
    return $today->modify(($offset >= 0 ? '+' : '-') . abs($offset) . ' days')->format('Y-m-d');
};
$userId = 1;
$log = [];

// Create the ledger tables and the chart of accounts before the transactions
// start. Schema changes commit implicitly in MySQL.
$productBid = isset($argv[1]) && (int)$argv[1] > 0
    ? (int)$argv[1]
    : (int)$product->query('SELECT MIN(id) FROM businesses')->fetchColumn();
$serviceBid = isset($argv[2]) && (int)$argv[2] > 0
    ? (int)$argv[2]
    : (int)$service->query('SELECT MIN(id) FROM businesses')->fetchColumn();
finance_ensure_schema($product);
finance_ensure_accounts($product, $productBid);
finance_settings($product, $productBid);
finance_ensure_accounts($service, $serviceBid);
finance_settings($service, $serviceBid);

/* ------------------------------------------------------------------ */
/* Small helpers                                                       */
/* ------------------------------------------------------------------ */

function seed_category(PDO $pdo, int $bid, string $name, string $desc = ''): int
{
    $stmt = $pdo->prepare('SELECT id FROM categories WHERE business_id = ? AND name = ? LIMIT 1');
    $stmt->execute([$bid, $name]);
    $id = (int)$stmt->fetchColumn();
    if ($id) {
        return $id;
    }
    $pdo->prepare('INSERT INTO categories (business_id, name, description) VALUES (?, ?, ?)')
        ->execute([$bid, $name, $desc]);
    return (int)$pdo->lastInsertId();
}

function seed_service_category(PDO $pdo, int $bid, string $name, string $desc = ''): int
{
    $stmt = $pdo->prepare('SELECT id FROM service_categories WHERE business_id = ? AND name = ? LIMIT 1');
    $stmt->execute([$bid, $name]);
    $id = (int)$stmt->fetchColumn();
    if ($id) {
        return $id;
    }
    $pdo->prepare('INSERT INTO service_categories (business_id, name, description) VALUES (?, ?, ?)')
        ->execute([$bid, $name, $desc]);
    return (int)$pdo->lastInsertId();
}

function seed_supplier(PDO $pdo, int $bid, string $name, string $company, string $email, string $phone, string $address): int
{
    $stmt = $pdo->prepare('SELECT id FROM suppliers WHERE business_id = ? AND name = ? LIMIT 1');
    $stmt->execute([$bid, $name]);
    $id = (int)$stmt->fetchColumn();
    if ($id) {
        return $id;
    }
    $pdo->prepare('INSERT INTO suppliers (business_id, name, company, email, phone, address) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$bid, $name, $company, $email, $phone, $address]);
    return (int)$pdo->lastInsertId();
}

function seed_customer(PDO $pdo, int $bid, string $name, string $email, string $phone, string $address): int
{
    $stmt = $pdo->prepare('SELECT id FROM customers WHERE business_id = ? AND name = ? LIMIT 1');
    $stmt->execute([$bid, $name]);
    $id = (int)$stmt->fetchColumn();
    if ($id) {
        return $id;
    }
    $pdo->prepare('INSERT INTO customers (business_id, name, email, phone, address) VALUES (?, ?, ?, ?, ?)')
        ->execute([$bid, $name, $email, $phone, $address]);
    return (int)$pdo->lastInsertId();
}

function seed_product(PDO $pdo, int $bid, string $sku, string $name, int $catId, float $cost, float $price, int $stock, int $min, int $unitId): int
{
    $stmt = $pdo->prepare('SELECT id FROM products WHERE business_id = ? AND sku = ? LIMIT 1');
    $stmt->execute([$bid, $sku]);
    $id = (int)$stmt->fetchColumn();
    if ($id) {
        return $id;
    }
    $pdo->prepare('INSERT INTO products (business_id, sku, name, category_id, cost_price, selling_price, stock_quantity, min_stock_level, unit, base_unit_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$bid, $sku, $name, $catId, $cost, $price, $stock, $min, 'pcs', $unitId]);
    return (int)$pdo->lastInsertId();
}

function seed_service(PDO $pdo, int $bid, int $catId, string $name, string $desc, float $price, int $minutes): int
{
    $stmt = $pdo->prepare('SELECT id FROM services WHERE business_id = ? AND name = ? LIMIT 1');
    $stmt->execute([$bid, $name]);
    $id = (int)$stmt->fetchColumn();
    if ($id) {
        return $id;
    }
    $pdo->prepare('INSERT INTO services (business_id, category_id, name, description, price, duration_mins) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$bid, $catId, $name, $desc, $price, $minutes]);
    return (int)$pdo->lastInsertId();
}

function seed_units(PDO $pdo, int $bid): void
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM units WHERE business_id = ?');
    $stmt->execute([$bid]);
    if ((int)$stmt->fetchColumn() > 0) {
        return;
    }
    $standard = [
        ['Piece', 'pcs', 0], ['Box', 'box', 0], ['Carton', 'ctn', 0], ['Dozen', 'dz', 0],
        ['Pack', 'pack', 0], ['Kilogram', 'kg', 1], ['Gram', 'g', 1], ['Liter', 'L', 1], ['Milliliter', 'mL', 1],
    ];
    $insert = $pdo->prepare('INSERT INTO units (business_id, name, short_name, allow_decimal) VALUES (?, ?, ?, ?)');
    foreach ($standard as $unit) {
        $insert->execute([$bid, $unit[0], $unit[1], $unit[2]]);
    }
}

function seed_alt_unit(PDO $pdo, int $productId, int $unitId, float $factor): void
{
    $stmt = $pdo->prepare('SELECT id FROM product_units WHERE product_id = ? AND unit_id = ? LIMIT 1');
    $stmt->execute([$productId, $unitId]);
    if ($stmt->fetchColumn()) {
        return;
    }
    $pdo->prepare('INSERT INTO product_units (product_id, unit_id, conversion_factor, is_default_sale, is_default_purchase) VALUES (?, ?, ?, 0, 0)')
        ->execute([$productId, $unitId, $factor]);
}

/* ------------------------------------------------------------------ */
/* 1. PRODUCT WORKSPACE                                                */
/* ------------------------------------------------------------------ */

$product->beginTransaction();
try {
    $bid = $productBid;
    $docOffset = $bid === 1 ? 0 : ($bid - 1) * 100;
    $docNo = static function (string $no) use ($docOffset): string {
        if ($docOffset === 0) {
            return $no;
        }
        return preg_replace_callback('/\d+$/', static function ($m) use ($docOffset) {
            return (string)((int)$m[0] + $docOffset);
        }, $no);
    };
    // Product SKUs are unique per business (see sp_ensure_schema).
    $skuPrefix = '';
    seed_units($product, $bid);
    $unitPcs = (int)$product->query("SELECT id FROM units WHERE business_id = $bid AND short_name = 'pcs' LIMIT 1")->fetchColumn();
    $unitBox = (int)$product->query("SELECT id FROM units WHERE business_id = $bid AND short_name = 'box' LIMIT 1")->fetchColumn();
    $unitCtn = (int)$product->query("SELECT id FROM units WHERE business_id = $bid AND short_name = 'ctn' LIMIT 1")->fetchColumn();
    $unitPack = (int)$product->query("SELECT id FROM units WHERE business_id = $bid AND short_name = 'pack' LIMIT 1")->fetchColumn();

    // Existing products get their base unit so the edit form is complete.
    if ($unitPcs) {
        $product->prepare("UPDATE products SET base_unit_id = ?, unit = 'pcs' WHERE business_id = ? AND base_unit_id IS NULL")
            ->execute([$unitPcs, $bid]);
    }

    $catNet = seed_category($product, $bid, 'Networking', 'Routers, switches and network cable');
    $catPack = seed_category($product, $bid, 'Packaging & Shipping', 'Cartons, wrap and shipping supplies');
    $catAcc = seed_category($product, $bid, 'Accessories', 'Cables, chargers and computer accessories');
    $catElec = seed_category($product, $bid, 'Electronics', 'Monitors, keyboards and computer gear');
    $catOffice = seed_category($product, $bid, 'Office Supplies', 'Paper, pens and desk items');
    $catTools = seed_category($product, $bid, 'Hardware & Tools', 'Power tools and safety gear');

    // Extra demo products.
    $products = [
        'PRD-1001' => ['UltraHD LED Monitor 27"', $catElec, 180, 260, 45, 10],
        'PRD-1002' => ['Wireless Mechanical Keyboard', $catElec, 45, 85, 3, 8],
        'PRD-1003' => ['Ergonomic Executive Chair', $catOffice, 120, 210, 18, 5],
        'PRD-1004' => ['Precision Heavy Duty Drill', $catTools, 65, 115, 2, 6],
        'PRD-1005' => ['USB-C Docking Hub Pro', $catElec, 35, 75, 60, 15],
        'NET-2001' => ['WiFi 6 Router AX3000', $catNet, 70, 125, 40, 10],
        'NET-2002' => ['8-Port Gigabit Switch', $catNet, 32, 60, 55, 12],
        'NET-2003' => ['Cat6 Cable Box 305m', $catNet, 48, 92, 9, 5],
        'ACC-3001' => ['USB-C Cable 2m', $catAcc, 3.5, 9.5, 180, 40],
        'ACC-3002' => ['Laptop Sleeve 15 inch', $catAcc, 9, 22, 75, 20],
        'PACK-4001' => ['Bubble Wrap Roll 100m', $catPack, 8, 18, 25, 8],
        'PACK-4002' => ['Shipping Carton 12x12', $catPack, 1.2, 3.5, 400, 100],
        'OFF-5001' => ['A4 Copy Paper 500 Sheets', $catOffice, 4.5, 8, 120, 30],
        'OFF-5002' => ['Gel Pen Pack of 10', $catOffice, 2.2, 5, 90, 25],
        'HW-6001' => ['Cordless Angle Grinder', $catTools, 55, 98, 12, 4],
        'HW-6002' => ['Safety Helmet', $catTools, 7.5, 16, 30, 10],
        'EL-7001' => ['65W USB-C Charger', $catElec, 14, 29, 65, 15],
        'EL-7002' => ['1TB Portable SSD', $catElec, 52, 95, 22, 8],
        'EL-7003' => ['Webcam 1080p', $catElec, 18, 39, 3, 6],
    ];
    $ids = [];
    foreach ($products as $sku => $p) {
        $ids[$sku] = seed_product($product, $bid, $skuPrefix . $sku, $p[0], (int)$p[1], (float)$p[2], (float)$p[3], (int)$p[4], (int)$p[5], $unitPcs ?: 1);
    }

    if ($unitBox) {
        seed_alt_unit($product, $ids['OFF-5001'], $unitBox, 5);
        seed_alt_unit($product, $ids['PACK-4002'], $unitBox, 25);
        seed_alt_unit($product, $ids['EL-7002'], $unitBox, 10);
    }
    if ($unitCtn) {
        seed_alt_unit($product, $ids['OFF-5001'], $unitCtn, 25);
        seed_alt_unit($product, $ids['ACC-3001'], $unitCtn, 100);
    }
    if ($unitPack) {
        seed_alt_unit($product, $ids['ACC-3001'], $unitPack, 10);
    }

    $supplierIds = [
        1 => seed_supplier($product, $bid, 'TechGlobal Wholesalers', 'TechGlobal Inc.', 'sales@techglobal.com', '+92 300 1122334', 'Warehouse 4, Industrial Area, Lahore'),
        2 => seed_supplier($product, $bid, 'OfficeCraft Direct', 'OfficeCraft Supplies', 'orders@officecraft.pk', '+92 321 5566778', 'Office 12, Blue Area, Islamabad'),
        3 => seed_supplier($product, $bid, 'Metro Office Depot', 'Metro Supply Co.', 'metro@officedepot.pk', '+92 333 4455667', 'Sector I-9, Islamabad'),
        4 => seed_supplier($product, $bid, 'PrimeTech Distribution', 'PrimeTech Pvt Ltd', 'deals@primetech.pk', '+92 42 35771234', 'Ferozepur Road, Lahore'),
        5 => seed_supplier($product, $bid, 'Global Packaging Co.', 'Global Pack', 'hello@globalpack.pk', '+92 345 9988776', 'Port Qasim Road, Karachi'),
    ];

    $customerIds = [
        1 => seed_customer($product, $bid, 'Nexus Retailers', 'buying@nexusretail.com', '+92 300 7001122', 'Gulberg III, Lahore'),
        2 => seed_customer($product, $bid, 'Vanguard Corp', 'procurement@vanguard.com', '+92 321 7003344', 'Clifton Block 5, Karachi'),
        3 => seed_customer($product, $bid, 'BrightMart Stores', 'sales@brightmart.pk', '+92 333 7005566', 'F-10 Markaz, Islamabad'),
        4 => seed_customer($product, $bid, 'Summit Traders', 'info@summittraders.pk', '+92 345 7007788', 'Saddar, Rawalpindi'),
        5 => seed_customer($product, $bid, 'Orion Tech Solutions', 'accounts@oriontech.pk', '+92 42 35119900', 'Johar Town, Lahore'),
        6 => seed_customer($product, $bid, 'Crescent Retail Group', 'ops@crescentretail.pk', '+92 51 2299887', 'Bahria Town, Rawalpindi'),
        7 => seed_customer($product, $bid, 'Green Valley School', 'admin@greenvalley.edu.pk', '+92 51 2233445', 'Model Town, Islamabad'),
    ];

    $productRows = [];
    $stmt = $product->prepare('SELECT id, sku, cost_price, selling_price, stock_quantity, min_stock_level, base_unit_id FROM products WHERE business_id = ?');
    $stmt->execute([$bid]);
    foreach ($stmt->fetchAll() as $row) {
        $key = $row['sku'];
        if ($skuPrefix !== '' && strpos($key, $skuPrefix) === 0) {
            $key = substr($key, strlen($skuPrefix));
        }
        $productRows[$key] = $row;
    }

    // Older demo sales and purchases had no line items. Fill them so every view page has data.
    $oldSaleLines = [
        'INV-2026-101' => [['PRD-1001', 6, 260]],
        'INV-2026-102' => [['PRD-1002', 10, 85]],
        'INV-2026-103' => [['PRD-1003', 3, 210]],
    ];
    $stmtSale = $product->prepare('SELECT id FROM sales WHERE business_id = ? AND invoice_no = ? LIMIT 1');
    $stmtCount = $product->prepare('SELECT COUNT(*) FROM sale_items WHERE sale_id = ?');
    foreach ($oldSaleLines as $invoiceNo => $lines) {
        $stmtSale->execute([$bid, $invoiceNo]);
        $saleId = (int)$stmtSale->fetchColumn();
        if (!$saleId) {
            continue;
        }
        $stmtCount->execute([$saleId]);
        if ((int)$stmtCount->fetchColumn() > 0) {
            continue;
        }
        foreach ($lines as $line) {
            $p = $productRows[$line[0]];
            $product->prepare('INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, subtotal, unit_id, conversion_factor)
                VALUES (?, ?, ?, ?, ?, ?, 1)')
                ->execute([$saleId, $p['id'], $line[1], $line[2], $line[1] * $line[2], $p['base_unit_id'] ?: $unitPcs]);
        }
    }

    $oldPurchaseLines = [
        'PO-2026-001' => [['PRD-1001', 20, 180]],
        'PO-2026-002' => [['PRD-1003', 20, 120]],
    ];
    $stmtPo = $product->prepare('SELECT id FROM purchases WHERE business_id = ? AND reference_no = ? LIMIT 1');
    foreach ($oldPurchaseLines as $ref => $lines) {
        $stmtPo->execute([$bid, $ref]);
        $purchaseId = (int)$stmtPo->fetchColumn();
        if (!$purchaseId) {
            continue;
        }
        $stmtItems = $product->prepare('SELECT COUNT(*) FROM purchase_items WHERE purchase_id = ?');
        $stmtItems->execute([$purchaseId]);
        if ((int)$stmtItems->fetchColumn() > 0) {
            continue;
        }
        foreach ($lines as $line) {
            $p = $productRows[$line[0]];
            $product->prepare('INSERT INTO purchase_items (purchase_id, product_id, quantity, unit_cost, total_cost, unit_id, conversion_factor)
                VALUES (?, ?, ?, ?, ?, ?, 1)')
                ->execute([$purchaseId, $p['id'], $line[1], $line[2], $line[1] * $line[2], $p['base_unit_id'] ?: $unitPcs]);
        }
    }

    // Post the older demo documents to the ledger once.
    $backfilled = finance_backfill($product, $bid, 'product', $userId);

    /* ---------------- Purchases ---------------- */
    $newPurchases = [
        ['ref' => "PO-$yr-003", 'supplier' => 1, 'date' => $day(-67), 'paid' => 1.0, 'status' => 'Received', 'items' => [['PRD-1001', 20, 180], ['PRD-1002', 30, 45]]],
        ['ref' => "PO-$yr-004", 'supplier' => 2, 'date' => $day(-54), 'paid' => 0.0, 'status' => 'Received', 'items' => [['OFF-5001', 100, 4.5], ['OFF-5002', 50, 2.2]]],
        ['ref' => "PO-$yr-005", 'supplier' => 4, 'date' => $day(-39), 'paid' => 1500.0, 'status' => 'Received', 'items' => [['NET-2002', 30, 32], ['NET-2001', 20, 70]]],
        ['ref' => "PO-$yr-006", 'supplier' => 5, 'date' => $day(-21), 'paid' => 0.0, 'status' => 'Received', 'items' => [['PACK-4001', 40, 8], ['PACK-4002', 300, 1.2]]],
        ['ref' => "PO-$yr-007", 'supplier' => 3, 'date' => $day(-7), 'paid' => 1.0, 'status' => 'Received', 'items' => [['EL-7002', 25, 52], ['EL-7001', 40, 14]]],
    ];
    $stmtRef = $product->prepare('SELECT id FROM purchases WHERE business_id = ? AND reference_no = ? LIMIT 1');
    $purchaseIds = [];
    foreach ($newPurchases as $po) {
        $poNo = $docNo($po['ref']);
        $stmtRef->execute([$bid, $poNo]);
        $existingPurchase = (int)$stmtRef->fetchColumn();
        if ($existingPurchase) {
            $purchaseIds[$po['ref']] = $existingPurchase;
            continue;
        }
        $net = 0.0;
        foreach ($po['items'] as $item) {
            $net += $item[1] * $item[2];
        }
        $net = round($net, 2);
        $tax = round($net * $taxRate / 100, 2);
        $total = round($net + $tax, 2);
        $paid = $po['paid'] === 1.0 ? $total : $po['paid'];

        $product->prepare('INSERT INTO purchases (business_id, reference_no, supplier_id, total_amount, paid_amount, tax_rate, tax_amount, status, purchase_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$bid, $poNo, $po['supplier'], $total, $paid, $taxRate, $tax, $po['status'], $po['date']]);
        $purchaseId = (int)$product->lastInsertId();
        $purchaseIds[$po['ref']] = $purchaseId;

        foreach ($po['items'] as $item) {
            $p = $productRows[$item[0]];
            $product->prepare('INSERT INTO purchase_items (purchase_id, product_id, quantity, unit_cost, total_cost, unit_id, conversion_factor)
                VALUES (?, ?, ?, ?, ?, ?, 1)')
                ->execute([$purchaseId, $p['id'], $item[1], $item[2], $item[1] * $item[2], $p['base_unit_id'] ?: $unitPcs]);
            $product->prepare('UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ? AND business_id = ?')
                ->execute([$item[1], $p['id'], $bid]);
            $product->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, 'In', ?, ?)")
                ->execute([$bid, $p['id'], $item[1], 'Purchase Order ' . $poNo]);
        }
        finance_post_purchase($product, $bid, $purchaseId, $po['date'], $net, $tax, $poNo, $userId);
    }

    /* ---------------- Sales ---------------- */
    $newSales = [
        ['no' => "INV-$yr-104", 'customer' => 1, 'date' => $day(-64), 'paid' => 'full', 'items' => [['PRD-1001', 2, 260], ['PRD-1002', 3, 85]]],
        ['no' => "INV-$yr-105", 'customer' => 3, 'date' => $day(-50), 'paid' => 'later', 'items' => [['OFF-5001', 20, 8], ['OFF-5002', 10, 5], ['PRD-1005', 2, 75]]],
        ['no' => "INV-$yr-106", 'customer' => 4, 'date' => $day(-36), 'paid' => 'part', 'items' => [['PRD-1003', 3, 210]]],
        ['no' => "INV-$yr-107", 'customer' => 2, 'date' => $day(-26), 'paid' => 'full', 'items' => [['NET-2001', 2, 125], ['ACC-3001', 10, 9.5], ['NET-2002', 1, 60]]],
        ['no' => "INV-$yr-108", 'customer' => 5, 'date' => $day(-14), 'paid' => 'none', 'items' => [['EL-7002', 3, 95], ['EL-7001', 5, 29], ['EL-7003', 2, 39]]],
        ['no' => "INV-$yr-109", 'customer' => 6, 'date' => $day(-9), 'paid' => 'full', 'items' => [['ACC-3002', 10, 22], ['PACK-4002', 50, 3.5]]],
        ['no' => "INV-$yr-110", 'customer' => 1, 'date' => $day(0), 'paid' => 'full', 'items' => [['PRD-1001', 1, 260], ['PRD-1002', 2, 85]]],
        ['no' => "INV-$yr-111", 'customer' => 3, 'date' => $day(0), 'paid' => 'none', 'items' => [['PRD-1004', 1, 115], ['HW-6001', 1, 98]]],
    ];
    $stmtInv = $product->prepare('SELECT id FROM sales WHERE business_id = ? AND invoice_no = ? LIMIT 1');
    $saleIds = [];
    $saleItemIds = [];
    foreach ($newSales as $sale) {
        $invNo = $docNo($sale['no']);
        $stmtInv->execute([$bid, $invNo]);
        $existing = (int)$stmtInv->fetchColumn();
        if ($existing) {
            $saleIds[$sale['no']] = $existing;
            continue;
        }
        $net = 0.0;
        $cogs = 0.0;
        foreach ($sale['items'] as $item) {
            $net += $item[1] * $item[2];
            $cogs += $item[1] * (float)$productRows[$item[0]]['cost_price'];
        }
        $net = round($net, 2);
        $tax = round($net * $taxRate / 100, 2);
        $total = round($net + $tax, 2);
        $cogs = round($cogs, 2);
        $paid = 0.0;
        $status = 'Pending';
        if ($sale['paid'] === 'full') {
            $paid = $total;
            $status = 'Paid';
        } elseif ($sale['paid'] === 'part') {
            $paid = 500.0;
            $status = 'Partial';
        }

        $product->prepare('INSERT INTO sales (business_id, invoice_no, customer_id, total_amount, paid_amount, tax_rate, tax_amount, payment_status, sale_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$bid, $invNo, $sale['customer'], $total, $paid, $taxRate, $tax, $status, $sale['date']]);
        $saleId = (int)$product->lastInsertId();
        $saleIds[$sale['no']] = $saleId;

        foreach ($sale['items'] as $item) {
            $p = $productRows[$item[0]];
            $product->prepare('INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, subtotal, unit_id, conversion_factor)
                VALUES (?, ?, ?, ?, ?, ?, 1)')
                ->execute([$saleId, $p['id'], $item[1], $item[2], $item[1] * $item[2], $p['base_unit_id'] ?: $unitPcs]);
            if ($sale['no'] === "INV-$yr-104" && $item[0] === 'PRD-1002') {
                $saleItemIds['keyboard'] = (int)$product->lastInsertId();
            }
            $product->prepare('UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND business_id = ?')
                ->execute([$item[1], $p['id'], $bid]);
            $product->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, 'Out', ?, ?)")
                ->execute([$bid, $p['id'], $item[1], 'Sale ' . $invNo]);
        }
        finance_post_sale($product, $bid, $saleId, $sale['date'], $net, $tax, $cogs, $invNo, $userId);
    }

    // The keyboard line of invoice 104 is the demo sales return.
    $saleItemIds = [];
    if (!empty($saleIds["INV-$yr-104"])) {
        $stmtKey = $product->prepare('SELECT si.id FROM sale_items si JOIN products p ON p.id = si.product_id
            WHERE si.sale_id = ? AND p.sku = ? LIMIT 1');
        $stmtKey->execute([$saleIds["INV-$yr-104"], $skuPrefix . 'PRD-1002']);
        $saleItemIds['keyboard'] = (int)$stmtKey->fetchColumn();
    }

    /* ---------------- Payments ---------------- */
    $paymentsIn = [
        ['customer' => 4, 'amount' => 500.0, 'date' => $day(-35), 'method' => 'Bank Transfer', 'ref' => "INV-$yr-106", 'no' => 'RCPT-000001'],
        ['customer' => 4, 'amount' => 237.10, 'date' => $day(-10), 'method' => 'Bank Transfer', 'ref' => "INV-$yr-106", 'no' => 'RCPT-000002'],
        ['customer' => 3, 'amount' => 421.20, 'date' => $day(-20), 'method' => 'Cash', 'ref' => "INV-$yr-105", 'no' => 'RCPT-000003'],
    ];
    $stmtPay = $product->prepare('SELECT id FROM finance_payments WHERE business_id = ? AND payment_no = ? LIMIT 1');
    foreach ($paymentsIn as $pay) {
        $stmtPay->execute([$bid, $pay['no']]);
        if ($stmtPay->fetchColumn()) {
            continue;
        }
        $payRef = $docNo($pay['ref']);
        $product->prepare('INSERT INTO finance_payments (business_id, payment_no, payment_date, direction, party_type, party_id, amount, method, reference, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$bid, $pay['no'], $pay['date'], 'in', 'customer', $pay['customer'], $pay['amount'], $pay['method'], $payRef, 'Customer receipt']);
        $paymentId = (int)$product->lastInsertId();
        $journalId = finance_post_receipt($product, $bid, $paymentId, $pay['date'], $pay['amount'], $pay['no'] . ' · ' . $payRef, $userId);
        $product->prepare('UPDATE finance_payments SET journal_id = ? WHERE id = ?')->execute([$journalId, $paymentId]);
    }

    $paymentsOut = [
        ['supplier' => 4, 'amount' => 1500.0, 'date' => $day(-34), 'method' => 'Bank Transfer', 'ref' => "PO-$yr-005", 'no' => 'PAY-000001'],
        ['supplier' => 5, 'amount' => 795.60, 'date' => $day(-15), 'method' => 'Cheque', 'ref' => "PO-$yr-006", 'no' => 'PAY-000002'],
    ];
    foreach ($paymentsOut as $pay) {
        $stmtPay->execute([$bid, $pay['no']]);
        if ($stmtPay->fetchColumn()) {
            continue;
        }
        $payRef = $docNo($pay['ref']);
        $product->prepare('INSERT INTO finance_payments (business_id, payment_no, payment_date, direction, party_type, party_id, amount, method, reference, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$bid, $pay['no'], $pay['date'], 'out', 'supplier', $pay['supplier'], $pay['amount'], $pay['method'], $payRef, 'Supplier payment']);
        $paymentId = (int)$product->lastInsertId();
        $journalId = finance_post_supplier_payment($product, $bid, $paymentId, $pay['date'], $pay['amount'], $pay['no'] . ' · ' . $payRef, $userId);
        $product->prepare('UPDATE finance_payments SET journal_id = ? WHERE id = ?')->execute([$journalId, $paymentId]);
    }

    // Supplier payment settles purchase order 006.
    if (isset($purchaseIds["PO-$yr-006"])) {
        $product->prepare('UPDATE purchases SET paid_amount = total_amount WHERE id = ? AND business_id = ?')
            ->execute([$purchaseIds["PO-$yr-006"], $bid]);
    }

    // Payments settle invoice 105 and invoice 106.
    if (isset($saleIds["INV-$yr-105"])) {
        $product->prepare("UPDATE sales SET paid_amount = total_amount, payment_status = 'Paid' WHERE id = ? AND business_id = ?")
            ->execute([$saleIds["INV-$yr-105"], $bid]);
    }
    if (isset($saleIds["INV-$yr-106"])) {
        $product->prepare("UPDATE sales SET paid_amount = total_amount, payment_status = 'Paid' WHERE id = ? AND business_id = ?")
            ->execute([$saleIds["INV-$yr-106"], $bid]);
    }

    /* ---------------- Sales return + credit note ---------------- */
    $returnSaleId = $saleIds["INV-$yr-104"] ?? 0;
    $stmtCn = $product->prepare('SELECT id FROM sales_returns WHERE business_id = ? AND sale_id = ? LIMIT 1');
    $stmtCn->execute([$bid, $returnSaleId]);
    if ($returnSaleId > 0 && !empty($saleItemIds['keyboard']) && !$stmtCn->fetchColumn()) {
        $saleId = $returnSaleId;
        $date = $day(-18);
        $subtotal = 85.0;
        $tax = round($subtotal * $taxRate / 100, 2);
        $total = round($subtotal + $tax, 2);
        $cost = 45.0;

        $product->prepare('INSERT INTO sales_returns (business_id, sale_id, return_no, return_date, reason, subtotal, tax_amount, total_amount, cost_returned, restock, journal_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NULL)')
            ->execute([$bid, $saleId, 'SR-000001', $date, 'Customer changed mind', $subtotal, $tax, $total, $cost]);
        $returnId = (int)$product->lastInsertId();
        $product->prepare('INSERT INTO sales_return_items (return_id, sale_item_id, product_id, quantity, unit_price, subtotal)
            VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$returnId, $saleItemIds['keyboard'], $productRows['PRD-1002']['id'], 1, 85, 85]);

        $product->prepare('INSERT INTO finance_credit_notes (business_id, note_no, note_date, customer_id, sales_id, reason, subtotal, tax_amount, total_amount, cost_reversed, restock, journal_id)
            VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, 1, NULL)')
            ->execute([$bid, $date, 1, $saleId, 'Customer changed mind', $subtotal, $tax, $total, $cost]);
        $noteId = (int)$product->lastInsertId();
        $noteNo = 'CN-' . str_pad((string)$noteId, 6, '0', STR_PAD_LEFT);
        $journalId = finance_post_credit_note($product, $bid, $noteId, $date, $subtotal, $tax, $cost, $noteNo, $userId);
        $product->prepare('UPDATE finance_credit_notes SET note_no = ?, journal_id = ? WHERE id = ?')->execute([$noteNo, $journalId, $noteId]);
        $product->prepare('UPDATE sales_returns SET return_no = ?, journal_id = ? WHERE id = ?')
            ->execute(['SR-' . str_pad((string)$returnId, 6, '0', STR_PAD_LEFT), $journalId, $returnId]);

        $product->prepare('UPDATE products SET stock_quantity = stock_quantity + 1 WHERE id = ? AND business_id = ?')
            ->execute([$productRows['PRD-1002']['id'], $bid]);
        $product->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, 'In', 1, ?)")
            ->execute([$bid, $productRows['PRD-1002']['id'], 'Sales return SR-' . str_pad((string)$returnId, 6, '0', STR_PAD_LEFT)]);
    }

    /* ---------------- Purchase return ---------------- */
    $returnPurchaseId = $purchaseIds["PO-$yr-003"] ?? 0;
    $stmtPr = $product->prepare('SELECT id FROM purchase_returns WHERE business_id = ? AND purchase_id = ? LIMIT 1');
    $stmtPr->execute([$bid, $returnPurchaseId]);
    if ($returnPurchaseId > 0 && !$stmtPr->fetchColumn()) {
        $purchaseId = $returnPurchaseId;
        $stmtItem = $product->prepare('SELECT id, product_id, quantity FROM purchase_items WHERE purchase_id = ? AND product_id = ? LIMIT 1');
        $stmtItem->execute([$purchaseId, $productRows['PRD-1001']['id']]);
        $poItem = $stmtItem->fetch();
        if ($poItem) {
            $date = $day(-58);
            $qty = 2;
            $unitCost = 180.0;
            $subtotal = $qty * $unitCost;
            $tax = round($subtotal * $taxRate / 100, 2);
            $total = round($subtotal + $tax, 2);

            $product->prepare('INSERT INTO purchase_returns (business_id, purchase_id, return_no, return_date, reason, subtotal, tax_amount, total_amount, journal_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL)')
                ->execute([$bid, $purchaseId, 'PR-000001', $date, 'Damaged screens on delivery', $subtotal, $tax, $total]);
            $returnId = (int)$product->lastInsertId();
            $product->prepare('INSERT INTO purchase_return_items (return_id, purchase_item_id, product_id, quantity, unit_cost, subtotal)
                VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$returnId, $poItem['id'], $productRows['PRD-1001']['id'], $qty, $unitCost, $subtotal]);

            $journalId = finance_post_journal($product, $bid, $date, 'Purchase return PR-000001 on ' . $docNo("PO-$yr-003"), 'purchase_return', $returnId, [
                ['code' => '2000', 'description' => 'Return to supplier', 'debit' => $total],
                ['code' => '1300', 'description' => 'Stock returned', 'credit' => $subtotal],
                ['code' => '2100', 'description' => 'Tax reversed', 'credit' => $tax],
            ], $userId);
            $product->prepare('UPDATE purchase_returns SET return_no = ?, journal_id = ? WHERE id = ?')
                ->execute(['PR-' . str_pad((string)$returnId, 6, '0', STR_PAD_LEFT), $journalId, $returnId]);

            $product->prepare('UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND business_id = ?')
                ->execute([$qty, $productRows['PRD-1001']['id'], $bid]);
            $product->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, 'Out', ?, ?)")
                ->execute([$bid, $productRows['PRD-1001']['id'], $qty, 'Purchase return PR-' . str_pad((string)$returnId, 6, '0', STR_PAD_LEFT)]);
        }
    }

    /* ---------------- Expenses ---------------- */
    $expenses = [
        ['Office Rent - October', 'Rent', 2500.00, $day(-70)],
        ['Internet & Phone', 'Utilities', 180.00, $day(-62)],
        ['Marketing Flyers', 'Marketing', 350.00, $day(-36)],
        ['Warehouse Electricity', 'Utilities', 470.00, $day(-13)],
        ['Staff Refreshments', 'Office', 140.00, $day(-8)],
        ['Vehicle Fuel', 'Transport', 260.00, $day(-2)],
    ];
    $stmtExp = $product->prepare('SELECT id FROM expenses WHERE business_id = ? AND title = ? LIMIT 1');
    foreach ($expenses as $exp) {
        $stmtExp->execute([$bid, $exp[0]]);
        if ($stmtExp->fetchColumn()) {
            continue;
        }
        $product->prepare('INSERT INTO expenses (business_id, title, category, amount, expense_date, notes) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$bid, $exp[0], $exp[1], $exp[2], $exp[3], 'Demo record']);
        $expenseId = (int)$product->lastInsertId();
        finance_post_expense($product, $bid, $expenseId, $exp[3], $exp[2], $exp[0], $exp[1], $userId);
    }

    /* ---------------- Opening capital journal ---------------- */
    $stmtOpening = $product->prepare("SELECT id FROM finance_journals WHERE business_id = ? AND source = 'manual' AND memo = 'Opening capital' LIMIT 1");
    $stmtOpening->execute([$bid]);
    if (!$stmtOpening->fetchColumn()) {
        finance_post_journal($product, $bid, $day(-100), 'Opening capital', 'manual', null, [
            ['code' => '1000', 'description' => 'Capital paid into the business', 'debit' => 250000.00],
            ['code' => '3000', 'description' => 'Owner capital', 'credit' => 250000.00],
        ], $userId);
    }

    /* ---------------- Budgets ---------------- */
    $accounts = [];
    $stmtAcc = $product->prepare('SELECT id, code FROM finance_accounts WHERE business_id = ?');
    $stmtAcc->execute([$bid]);
    foreach ($stmtAcc->fetchAll() as $row) {
        $accounts[$row['code']] = (int)$row['id'];
    }
    $budgets = [
        ['4000', date('Y-m', strtotime($day(-30))), 45000.00],
        ['5000', date('Y-m', strtotime($day(-30))), 22000.00],
        ['6000', date('Y-m', strtotime($day(-30))), 6000.00],
        ['4000', date('Y-m'), 60000.00],
        ['5000', date('Y-m'), 30000.00],
        ['6000', date('Y-m'), 8000.00],
    ];
    $stmtBudget = $product->prepare('SELECT id FROM finance_budgets WHERE business_id = ? AND account_id = ? AND period = ? LIMIT 1');
    foreach ($budgets as $b) {
        if (empty($accounts[$b[0]])) {
            continue;
        }
        $stmtBudget->execute([$bid, $accounts[$b[0]], $b[1]]);
        if ($stmtBudget->fetchColumn()) {
            continue;
        }
        $product->prepare('INSERT INTO finance_budgets (business_id, account_id, period, amount) VALUES (?, ?, ?, ?)')
            ->execute([$bid, $accounts[$b[0]], $b[1], $b[2]]);
    }

    /* ---------------- Fixed assets ---------------- */
    $assets = [
        ['Warehouse Shelving', 'Equipment', $day(-300), 450000.00, 20000.00, 120],
        ['Delivery Van', 'Vehicle', $day(-380), 3200000.00, 400000.00, 96],
        ['Laptop Fleet (5 units)', 'IT Equipment', $day(-240), 900000.00, 50000.00, 36],
    ];
    $stmtAsset = $product->prepare('SELECT id FROM finance_assets WHERE business_id = ? AND name = ? LIMIT 1');
    foreach ($assets as $a) {
        $stmtAsset->execute([$bid, $a[0]]);
        if ($stmtAsset->fetchColumn()) {
            continue;
        }
        $product->prepare('INSERT INTO finance_assets (business_id, name, category, purchase_date, cost, salvage_value, useful_life_months, accumulated_depreciation, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)')
            ->execute([$bid, $a[0], $a[1], $a[2], $a[3], $a[4], $a[5], 'Active']);
    }

    // Show the sales tax rate used by the demo documents.
    $product->prepare("UPDATE finance_settings SET tax_label = 'Sales Tax', tax_rate = ?, tax_number = 'NTN-4482910-6' WHERE business_id = ?")
        ->execute([$taxRate, $bid]);

    /* ---------------- Platform rows ---------------- */
    $attachments = [
        [$docNo("INV-$yr-110") . '-notes.csv', 'demo_invoice_110_notes_' . $bid . '.csv', "Invoice,Amount\nProducts,430.00\nSales Tax,73.10\nTotal,503.10\n", $saleIds["INV-$yr-110"] ?? 0],
        [$docNo("INV-$yr-109") . '-summary.csv', 'demo_invoice_109_summary_' . $bid . '.csv', "Item,Qty,Price\nLaptop Sleeve 15 inch,10,220.00\nShipping Carton 12x12,50,175.00\n", $saleIds["INV-$yr-109"] ?? 0],
    ];
    $uploadDir = __DIR__ . '/../uploads/platform';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
    }
    foreach ($attachments as $att) {
        if (empty($att[3])) {
            continue;
        }
        $stmtAtt = $product->prepare('SELECT id FROM platform_attachments WHERE business_id = ? AND doc_type = ? AND doc_id = ? AND original_name = ? LIMIT 1');
        $stmtAtt->execute([$bid, 'sale', $att[3], $att[0]]);
        if ($stmtAtt->fetchColumn()) {
            continue;
        }
        @file_put_contents($uploadDir . '/' . $att[1], $att[2]);
        $product->prepare('INSERT INTO platform_attachments (business_id, doc_type, doc_id, original_name, stored_name, mime, size)
            VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$bid, 'sale', $att[3], $att[0], $att[1], 'text/csv', strlen($att[2])]);
    }

    $stmtToken = $product->prepare("SELECT id FROM platform_api_tokens WHERE business_id = ? AND name = 'Storefront Sync' LIMIT 1");
    $stmtToken->execute([$bid]);
    if (!$stmtToken->fetchColumn()) {
        $product->prepare('INSERT INTO platform_api_tokens (business_id, name, token_hash, token_prefix) VALUES (?, ?, ?, ?)')
            ->execute([$bid, 'Storefront Sync', hash('sha256', 'demo-storefront-token-' . $bid), 'dzk_demo']);
    }

    $product->commit();
    $log[] = 'Product workspace: demo data ready.';
} catch (Throwable $e) {
    $product->rollBack();
    fwrite(STDERR, 'Product workspace failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

/* ------------------------------------------------------------------ */
/* 2. SERVICE WORKSPACE                                                */
/* ------------------------------------------------------------------ */

$service->beginTransaction();
try {
    $bid = $serviceBid;
    $docOffset = $bid === 1 ? 0 : ($bid - 1) * 100;
    $docNo = static function (string $no) use ($docOffset): string {
        if ($docOffset === 0) {
            return $no;
        }
        return preg_replace_callback('/\d+$/', static function ($m) use ($docOffset) {
            return (string)((int)$m[0] + $docOffset);
        }, $no);
    };

    $catCloud = seed_service_category($service, $bid, 'Cloud & DevOps', 'Hosting, cloud and automation work');
    $catSupport = seed_service_category($service, $bid, 'Support & Maintenance', 'Monthly support and on-site work');
    $catIt = seed_service_category($service, $bid, 'IT & Software', 'Software and infrastructure projects');
    $catAdvice = seed_service_category($service, $bid, 'Digital Advisory', 'Strategy and consulting sessions');
    $catDesign = seed_service_category($service, $bid, 'Design & Branding', 'Brand and interface design');

    $serviceIds = [
        5 => seed_service($service, $bid, $catCloud, 'Managed Cloud Hosting Plan', 'Monthly hosting, backup and monitoring', 950.00, 60),
        6 => seed_service($service, $bid, $catCloud, 'DevOps Automation Setup', 'Build and release pipeline setup', 2800.00, 600),
        7 => seed_service($service, $bid, $catSupport, 'Monthly IT Support (5 users)', 'Help desk cover for a small team', 900.00, 60),
        8 => seed_service($service, $bid, $catSupport, 'On-Site Network Setup', 'Router, switch and Wi-Fi installation', 1600.00, 300),
    ];
    $serviceIds[1] = seed_service($service, $bid, $catIt, 'Cloud Infrastructure Migration', 'Move servers and data to the cloud', 3500.00, 480);
    $serviceIds[2] = seed_service($service, $bid, $catIt, 'Enterprise Security Audit', 'Security review and report', 1800.00, 240);
    $serviceIds[3] = seed_service($service, $bid, $catAdvice, 'Digital Strategy Consultation', 'Roadmap session with the leadership team', 1200.00, 120);
    $serviceIds[4] = seed_service($service, $bid, $catDesign, 'Brand & UI Design Systems', 'Brand guidelines and interface kit', 2500.00, 360);

    $customerIds = [
        1 => seed_customer($service, $bid, 'AeroTech Global', 'contact@aerotech.com', '+92 300 9001122', 'Sector F-7, Islamabad'),
        2 => seed_customer($service, $bid, 'Horizon Healthcare', 'info@horizonhealth.org', '+92 321 9003344', 'DHA Phase 6, Karachi'),
        3 => seed_customer($service, $bid, 'Nimbus Logistics', 'ops@nimbuslogistics.pk', '+92 333 9005566', 'Badami Bagh, Lahore'),
        4 => seed_customer($service, $bid, 'Cedar & Co. Legal', 'office@cedarco.pk', '+92 345 9007788', 'Constitution Avenue, Islamabad'),
        5 => seed_customer($service, $bid, 'Brightline Media', 'hello@brightlinemedia.pk', '+92 42 35882211', 'Gulberg II, Lahore'),
        6 => seed_customer($service, $bid, 'Unity Schools', 'admin@unityschools.edu.pk', '+92 51 2288776', 'H-8, Islamabad'),
    ];

    // Fill line items for the older demo orders.
    $oldOrders = [
        'SORD-2026-01' => [[1, 1, 3500], [2, 1, 1800]],
        'SORD-2026-02' => [[4, 1, 2500]],
        'SORD-2026-03' => [[3, 1, 1200]],
    ];
    $stmtOrder = $service->prepare('SELECT id FROM service_orders WHERE business_id = ? AND order_no = ? LIMIT 1');
    $stmtItems = $service->prepare('SELECT COUNT(*) FROM order_items WHERE order_id = ?');
    foreach ($oldOrders as $orderNo => $lines) {
        $stmtOrder->execute([$bid, $orderNo]);
        $orderId = (int)$stmtOrder->fetchColumn();
        if (!$orderId) {
            continue;
        }
        $stmtItems->execute([$orderId]);
        if ((int)$stmtItems->fetchColumn() > 0) {
            continue;
        }
        foreach ($lines as $line) {
            $service->prepare('INSERT INTO order_items (order_id, service_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)')
                ->execute([$orderId, $serviceIds[$line[0]], $line[1], $line[2], $line[1] * $line[2]]);
        }
    }

    $backfilled = finance_backfill($service, $bid, 'service', $userId);

    $newOrders = [
        ['no' => "SORD-$yr-04", 'customer' => 3, 'date' => $day(-37), 'status' => 'Completed', 'payment' => 'Paid', 'paid' => 1.0, 'lines' => [[1, 1, 3500]]],
        ['no' => "SORD-$yr-05", 'customer' => 4, 'date' => $day(-29), 'status' => 'In Progress', 'payment' => 'Partial', 'paid' => 1500.0, 'lines' => [[3, 1, 1200], [2, 1, 1800]]],
        ['no' => "SORD-$yr-06", 'customer' => 5, 'date' => $day(-16), 'status' => 'Completed', 'payment' => 'Paid', 'paid' => 1.0, 'lines' => [[4, 1, 2500]]],
        ['no' => "SORD-$yr-07", 'customer' => 1, 'date' => $day(-8), 'status' => 'In Progress', 'payment' => 'Unpaid', 'paid' => 0.0, 'lines' => [[5, 1, 950], [6, 1, 2800]]],
        ['no' => "SORD-$yr-08", 'customer' => 2, 'date' => $day(-2), 'status' => 'Completed', 'payment' => 'Paid', 'paid' => 1.0, 'lines' => [[7, 1, 900], [8, 1, 1600]]],
    ];
    $orderIds = [];
    $stmtInv = $service->prepare('SELECT id FROM invoices WHERE business_id = ? AND invoice_no = ? LIMIT 1');
    $invoiceSeq = 104;
    foreach ($newOrders as $order) {
        $orderNo = $docNo($order['no']);
        $stmtOrder->execute([$bid, $orderNo]);
        $existing = (int)$stmtOrder->fetchColumn();
        if ($existing) {
            $orderIds[$order['no']] = $existing;
            $invoiceSeq++;
            continue;
        }
        $net = 0.0;
        foreach ($order['lines'] as $line) {
            $net += $line[1] * $line[2];
        }
        $net = round($net, 2);
        $tax = round($net * $taxRate / 100, 2);
        $total = round($net + $tax, 2);
        $paid = $order['paid'] === 1.0 ? $total : $order['paid'];

        $service->prepare('INSERT INTO service_orders (business_id, order_no, customer_id, total_amount, tax_rate, tax_amount, status, payment_status, order_date, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$bid, $orderNo, $order['customer'], $total, $taxRate, $tax, $order['status'], $order['payment'], $order['date'], 'Demo record']);
        $orderId = (int)$service->lastInsertId();
        $orderIds[$order['no']] = $orderId;

        foreach ($order['lines'] as $line) {
            $service->prepare('INSERT INTO order_items (order_id, service_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)')
                ->execute([$orderId, $serviceIds[$line[0]], $line[1], $line[2], $line[1] * $line[2]]);
        }
        finance_post_service_order($service, $bid, $orderId, $order['date'], $net, $tax, $orderNo, $userId);

        $invoiceNo = $docNo("SINV-$yr-" . $invoiceSeq);
        $stmtInv->execute([$bid, $invoiceNo]);
        if (!$stmtInv->fetchColumn()) {
            $status = $paid >= $total ? 'Paid' : ($paid > 0 ? 'Partially Paid' : 'Unpaid');
            $service->prepare('INSERT INTO invoices (business_id, invoice_no, order_id, customer_id, amount, tax_rate, tax_amount, paid_amount, status, due_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$bid, $invoiceNo, $orderId, $order['customer'], $total, $taxRate, $tax, $paid, $status, $day(15)]);
        }
        $invoiceSeq++;
    }

    // Payments for the two open invoices.
    $servicePayments = [
        ['customer' => 4, 'amount' => 1500.0, 'date' => $day(-12), 'method' => 'Bank Transfer', 'ref' => 'SORD-' . $yr . '-05', 'no' => 'RCPT-000001'],
        ['customer' => 2, 'amount' => 2925.0, 'date' => $day(-1), 'method' => 'Online', 'ref' => 'SORD-' . $yr . '-08', 'no' => 'RCPT-000002'],
    ];
    $stmtPay = $service->prepare('SELECT id FROM finance_payments WHERE business_id = ? AND payment_no = ? LIMIT 1');
    foreach ($servicePayments as $pay) {
        $stmtPay->execute([$bid, $pay['no']]);
        if ($stmtPay->fetchColumn()) {
            continue;
        }
        $payRef = $docNo($pay['ref']);
        $service->prepare('INSERT INTO finance_payments (business_id, payment_no, payment_date, direction, party_type, party_id, amount, method, reference, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$bid, $pay['no'], $pay['date'], 'in', 'customer', $pay['customer'], $pay['amount'], $pay['method'], $payRef, 'Customer receipt']);
        $paymentId = (int)$service->lastInsertId();
        $journalId = finance_post_receipt($service, $bid, $paymentId, $pay['date'], $pay['amount'], $pay['no'] . ' · ' . $payRef, $userId);
        $service->prepare('UPDATE finance_payments SET journal_id = ? WHERE id = ?')->execute([$journalId, $paymentId]);
    }

    // Appointments (two in the past, three in the next days).
    $appointments = [
        ['no' => "APT-$yr-503", 'customer' => 3, 'service' => 5, 'date' => $day(-6) . ' 10:00:00', 'status' => 'Completed', 'notes' => 'Monthly hosting review'],
        ['no' => "APT-$yr-504", 'customer' => 4, 'service' => 3, 'date' => $day(-3) . ' 15:30:00', 'status' => 'Confirmed', 'notes' => 'Strategy follow-up'],
        ['no' => "APT-$yr-505", 'customer' => 5, 'service' => 8, 'date' => $day(1) . ' 09:30:00', 'status' => 'Scheduled', 'notes' => 'New office network'],
        ['no' => "APT-$yr-506", 'customer' => 6, 'service' => 7, 'date' => $day(3) . ' 11:00:00', 'status' => 'Confirmed', 'notes' => 'Support kickoff'],
        ['no' => "APT-$yr-507", 'customer' => 1, 'service' => 4, 'date' => $day(6) . ' 14:00:00', 'status' => 'Scheduled', 'notes' => 'Brand workshop'],
    ];
    $stmtApt = $service->prepare('SELECT id FROM appointments WHERE business_id = ? AND appointment_no = ? LIMIT 1');
    foreach ($appointments as $apt) {
        $aptNo = $docNo($apt['no']);
        $stmtApt->execute([$bid, $aptNo]);
        if ($stmtApt->fetchColumn()) {
            continue;
        }
        $service->prepare('INSERT INTO appointments (business_id, appointment_no, customer_id, service_id, appointment_date, status, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$bid, $aptNo, $apt['customer'], $serviceIds[$apt['service']], $apt['date'], $apt['status'], $apt['notes']]);
    }

    // Expenses.
    $expenses = [
        ['Cloud Hosting & Backups', 'Hosting', 450.00, $day(-40)],
        ['Office Rent - November', 'Rent', 2200.00, $day(-30)],
        ['Team Training Day', 'Training', 800.00, $day(-15)],
        ['Marketing Ads', 'Marketing', 600.00, $day(-5)],
    ];
    $stmtExp = $service->prepare('SELECT id FROM expenses WHERE business_id = ? AND title = ? LIMIT 1');
    foreach ($expenses as $exp) {
        $stmtExp->execute([$bid, $exp[0]]);
        if ($stmtExp->fetchColumn()) {
            continue;
        }
        $service->prepare('INSERT INTO expenses (business_id, title, category, amount, expense_date, notes) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$bid, $exp[0], $exp[1], $exp[2], $exp[3], 'Demo record']);
        $expenseId = (int)$service->lastInsertId();
        finance_post_expense($service, $bid, $expenseId, $exp[3], $exp[2], $exp[0], $exp[1], $userId);
    }

    // Opening capital journal.
    $stmtOpening = $service->prepare("SELECT id FROM finance_journals WHERE business_id = ? AND source = 'manual' AND memo = 'Opening capital' LIMIT 1");
    $stmtOpening->execute([$bid]);
    if (!$stmtOpening->fetchColumn()) {
        finance_post_journal($service, $bid, $day(-100), 'Opening capital', 'manual', null, [
            ['code' => '1000', 'description' => 'Capital paid into the business', 'debit' => 150000.00],
            ['code' => '3000', 'description' => 'Owner capital', 'credit' => 150000.00],
        ], $userId);
    }

    // Budgets and assets.
    $accounts = [];
    $stmtAcc = $service->prepare('SELECT id, code FROM finance_accounts WHERE business_id = ?');
    $stmtAcc->execute([$bid]);
    foreach ($stmtAcc->fetchAll() as $row) {
        $accounts[$row['code']] = (int)$row['id'];
    }
    $budgets = [
        ['4100', date('Y-m'), 20000.00],
        ['6000', date('Y-m'), 7000.00],
        ['4100', date('Y-m', strtotime($day(-30))), 15000.00],
        ['6000', date('Y-m', strtotime($day(-30))), 5000.00],
    ];
    $stmtBudget = $service->prepare('SELECT id FROM finance_budgets WHERE business_id = ? AND account_id = ? AND period = ? LIMIT 1');
    foreach ($budgets as $b) {
        if (empty($accounts[$b[0]])) {
            continue;
        }
        $stmtBudget->execute([$bid, $accounts[$b[0]], $b[1]]);
        if ($stmtBudget->fetchColumn()) {
            continue;
        }
        $service->prepare('INSERT INTO finance_budgets (business_id, account_id, period, amount) VALUES (?, ?, ?, ?)')
            ->execute([$bid, $accounts[$b[0]], $b[1], $b[2]]);
    }

    $assets = [
        ['Office Workstations (6 units)', 'IT Equipment', $day(-320), 780000.00, 40000.00, 48],
        ['Server Rack & UPS', 'IT Equipment', $day(-260), 520000.00, 25000.00, 60],
    ];
    $stmtAsset = $service->prepare('SELECT id FROM finance_assets WHERE business_id = ? AND name = ? LIMIT 1');
    foreach ($assets as $a) {
        $stmtAsset->execute([$bid, $a[0]]);
        if ($stmtAsset->fetchColumn()) {
            continue;
        }
        $service->prepare('INSERT INTO finance_assets (business_id, name, category, purchase_date, cost, salvage_value, useful_life_months, accumulated_depreciation, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)')
            ->execute([$bid, $a[0], $a[1], $a[2], $a[3], $a[4], $a[5], 'Active']);
    }

    $service->prepare("UPDATE finance_settings SET tax_label = 'Sales Tax', tax_rate = ?, tax_number = 'NTN-7711223-4' WHERE business_id = ?")
        ->execute([$taxRate, $bid]);

    $service->commit();
    $log[] = 'Service workspace: demo data ready.';
} catch (Throwable $e) {
    $service->rollBack();
    fwrite(STDERR, 'Service workspace failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

/* ------------------------------------------------------------------ */
/* Summary                                                             */
/* ------------------------------------------------------------------ */

echo implode(PHP_EOL, $log) . PHP_EOL;
foreach ([['Product', $product], ['Service', $service]] as [$label, $pdo]) {
    echo PHP_EOL . $label . ' workspace:' . PHP_EOL;
    foreach (['categories', 'service_categories', 'products', 'services', 'suppliers', 'customers', 'purchases', 'sales', 'service_orders', 'invoices', 'appointments', 'expenses', 'finance_journals', 'finance_payments', 'finance_budgets', 'finance_assets', 'stock_logs'] as $table) {
        try {
            $count = (int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
            printf("  %-20s %d\n", $table, $count);
        } catch (Throwable $e) {
            // Table not used by this workspace.
        }
    }
}
