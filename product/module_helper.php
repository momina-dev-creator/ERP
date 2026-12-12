<?php
/**
 * Dizoora ERP - Sales & Purchase module
 *
 * Shared helpers for sales invoices and purchase orders:
 * schema additions, document numbers, module tabs, goods receipt
 * and invoice / supplier payments.
 */

require_once __DIR__ . '/../finance/finance_bootstrap.php';

function sp_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
    return (bool)$stmt->fetchColumn();
}

function sp_column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->query('SHOW COLUMNS FROM `' . $table . '` LIKE ' . $pdo->quote($column));
    return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Add the columns this module needs. Safe to run on every request.
 */
function sp_ensure_schema(PDO $pdo): void
{
    if (sp_table_exists($pdo, 'sales') && !sp_column_exists($pdo, 'sales', 'paid_amount')) {
        $pdo->exec('ALTER TABLE sales ADD COLUMN paid_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER total_amount');
        // Older invoices marked Paid had no payment record yet.
        $pdo->exec("UPDATE sales SET paid_amount = total_amount WHERE payment_status = 'Paid'");
    }

    if (sp_table_exists($pdo, 'purchases') && !sp_column_exists($pdo, 'purchases', 'paid_amount')) {
        $pdo->exec('ALTER TABLE purchases ADD COLUMN paid_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER total_amount');
    }

    if (sp_table_exists($pdo, 'finance_payments') && !sp_column_exists($pdo, 'finance_payments', 'doc_ref')) {
        $pdo->exec('ALTER TABLE finance_payments ADD COLUMN doc_ref VARCHAR(50) NULL AFTER reference');
    }

    if (sp_table_exists($pdo, 'sales') && !sp_column_exists($pdo, 'sales', 'voided_at')) {
        $pdo->exec('ALTER TABLE sales ADD COLUMN voided_at DATETIME NULL, ADD COLUMN void_reason VARCHAR(255) NULL');
    }

    if (sp_table_exists($pdo, 'purchases') && !sp_column_exists($pdo, 'purchases', 'voided_at')) {
        $pdo->exec('ALTER TABLE purchases ADD COLUMN voided_at DATETIME NULL, ADD COLUMN void_reason VARCHAR(255) NULL');
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS sales_returns (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        sale_id INT NOT NULL,
        return_no VARCHAR(24) NULL,
        return_date DATE NOT NULL,
        reason VARCHAR(255) NULL,
        subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        cost_returned DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        restock TINYINT(1) NOT NULL DEFAULT 1,
        journal_id INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_sales_return_no (business_id, return_no),
        KEY idx_sales_returns_sale (business_id, sale_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS sales_return_items (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        return_id INT NOT NULL,
        sale_item_id INT NOT NULL,
        product_id INT NOT NULL,
        quantity INT NOT NULL,
        unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        KEY idx_sales_return_items_return (return_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_returns (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        purchase_id INT NOT NULL,
        return_no VARCHAR(24) NULL,
        return_date DATE NOT NULL,
        reason VARCHAR(255) NULL,
        subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        journal_id INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_purchase_return_no (business_id, return_no),
        KEY idx_purchase_returns_purchase (business_id, purchase_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_return_items (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        return_id INT NOT NULL,
        purchase_item_id INT NOT NULL,
        product_id INT NOT NULL,
        quantity INT NOT NULL,
        unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        KEY idx_purchase_return_items_return (return_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // The old schema made a unit name unique across all businesses. Two
    // businesses must be able to use "Box". Scope the key to the business.
    if (sp_table_exists($pdo, 'units') && sp_column_exists($pdo, 'units', 'business_id')) {
        try {
            $oldKey = $pdo->query("SHOW INDEX FROM units WHERE Key_name = 'name' AND Non_unique = 0")->fetch();
            if ($oldKey) {
                $pdo->exec('ALTER TABLE units DROP INDEX `name`');
            }
        } catch (PDOException $e) {
            // The key is already gone.
        }

        try {
            $newKey = $pdo->query("SHOW INDEX FROM units WHERE Key_name = 'uq_units_business_name'")->fetch();
            if (!$newKey) {
                $pdo->exec('ALTER TABLE units ADD UNIQUE KEY uq_units_business_name (business_id, name)');
            }
        } catch (PDOException $e) {
            // Duplicate names exist; the page check still blocks new duplicates.
        }
    }

    // The old schema also made a product SKU unique across all businesses.
    // Scope the key to the business so two shops can use the same code.
    if (sp_table_exists($pdo, 'products') && sp_column_exists($pdo, 'products', 'business_id')) {
        try {
            $oldKey = $pdo->query("SHOW INDEX FROM products WHERE Key_name = 'sku' AND Non_unique = 0")->fetch();
            if ($oldKey) {
                $pdo->exec('ALTER TABLE products DROP INDEX `sku`');
            }
        } catch (PDOException $e) {
            // The key is already gone.
        }

        try {
            $newKey = $pdo->query("SHOW INDEX FROM products WHERE Key_name = 'uq_products_business_sku'")->fetch();
            if (!$newKey) {
                $pdo->exec('ALTER TABLE products ADD UNIQUE KEY uq_products_business_sku (business_id, sku)');
            }
        } catch (PDOException $e) {
            // Duplicate codes exist; the form check still warns the user.
        }
    }
}

/**
 * Give a new business the nine standard units.
 * Runs only when the business has no units yet.
 */
function sp_ensure_default_units(PDO $pdo, int $businessId): void
{
    if (!sp_table_exists($pdo, 'units') || $businessId <= 0) {
        return;
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM units WHERE business_id = ?');
    $stmt->execute([$businessId]);
    if ((int)$stmt->fetchColumn() > 0) {
        return;
    }

    $defaults = [
        ['Piece', 'pcs', 0],
        ['Box', 'box', 0],
        ['Carton', 'ctn', 0],
        ['Dozen', 'dz', 0],
        ['Pack', 'pack', 0],
        ['Kilogram', 'kg', 1],
        ['Gram', 'g', 1],
        ['Liter', 'L', 1],
        ['Milliliter', 'mL', 1],
    ];

    $insert = $pdo->prepare('INSERT INTO units (business_id, name, short_name, allow_decimal) VALUES (?, ?, ?, ?)');
    foreach ($defaults as $unit) {
        try {
            $insert->execute([$businessId, $unit[0], $unit[1], $unit[2]]);
        } catch (PDOException $e) {
            // Skip a name that already exists.
        }
    }
}

/** Money already credited back on one sale invoice. */
function sp_sale_credited(PDO $pdo, int $businessId, int $saleId): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(total_amount), 0) FROM sales_returns WHERE business_id = ? AND sale_id = ?');
    $stmt->execute([$businessId, $saleId]);
    return (float)$stmt->fetchColumn();
}

/** Money already returned to a supplier on one purchase order. */
function sp_purchase_credited(PDO $pdo, int $businessId, int $purchaseId): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(total_amount), 0) FROM purchase_returns WHERE business_id = ? AND purchase_id = ?');
    $stmt->execute([$businessId, $purchaseId]);
    return (float)$stmt->fetchColumn();
}

/** Quantity of one sale line that was already returned. */
function sp_returned_sale_qty(PDO $pdo, int $saleItemId): int
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM sales_return_items WHERE sale_item_id = ?');
    $stmt->execute([$saleItemId]);
    return (int)$stmt->fetchColumn();
}

/** Quantity of one purchase line that was already returned. */
function sp_returned_purchase_qty(PDO $pdo, int $purchaseItemId): int
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM purchase_return_items WHERE purchase_item_id = ?');
    $stmt->execute([$purchaseItemId]);
    return (int)$stmt->fetchColumn();
}

/**
 * Return goods from a sales invoice: stock back in, credit note posted
 * against receivable and sales returns.
 *
 * @param array<int,int> $quantities sale_item_id => quantity
 * @return array{return_no:string,total:float,net:float,tax:float,cost:float}
 */
function sp_sales_return(PDO $pdo, int $businessId, int $userId, int $saleId, string $date, string $reason, array $quantities, bool $restock): array
{
    sp_ensure_schema($pdo);
    finance_settings($pdo, $businessId);

    $stmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? AND business_id = ? AND voided_at IS NULL LIMIT 1');
    $stmt->execute([$saleId, $businessId]);
    $sale = $stmt->fetch();
    if (!$sale) {
        throw new RuntimeException('Invoice not found, or it was voided.');
    }

    $stmt = $pdo->prepare('SELECT si.*, p.name AS product_name, p.cost_price
        FROM sale_items si JOIN products p ON p.id = si.product_id
        WHERE si.sale_id = ? ORDER BY si.id');
    $stmt->execute([$saleId]);
    $items = $stmt->fetchAll();
    if (!$items) {
        throw new RuntimeException('This invoice has no items to return.');
    }

    $lines = [];
    $net = 0.0;
    $cost = 0.0;
    foreach ($items as $item) {
        $qty = (int)($quantities[(int)$item['id']] ?? 0);
        if ($qty <= 0) {
            continue;
        }
        $returnable = (int)$item['quantity'] - sp_returned_sale_qty($pdo, (int)$item['id']);
        if ($qty > $returnable) {
            throw new RuntimeException('You can return at most ' . $returnable . ' of ' . $item['product_name'] . '.');
        }
        $subtotal = round($qty * (float)$item['unit_price'], 2);
        $net += $subtotal;
        $cost += $qty * (float)$item['cost_price'];
        $lines[] = ['item' => $item, 'qty' => $qty, 'subtotal' => $subtotal];
    }
    if (!$lines) {
        throw new RuntimeException('Enter a return quantity on at least one line.');
    }

    $rate = (float)$sale['tax_rate'];
    $tax = round($net * $rate / 100, 2);
    $total = round($net + $tax, 2);
    $cost = round($cost, 2);

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $pdo->prepare('INSERT INTO sales_returns (business_id, sale_id, return_no, return_date, reason, subtotal, tax_amount, total_amount, cost_returned, restock, journal_id)
            VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, NULL)')
            ->execute([$businessId, $saleId, $date, $reason !== '' ? $reason : null, $net, $tax, $total, $restock ? $cost : 0, $restock ? 1 : 0]);
        $returnId = (int)$pdo->lastInsertId();
        $number = 'SR-' . str_pad((string)$returnId, 6, '0', STR_PAD_LEFT);

        foreach ($lines as $line) {
            $pdo->prepare('INSERT INTO sales_return_items (return_id, sale_item_id, product_id, quantity, unit_price, subtotal)
                VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$returnId, (int)$line['item']['id'], (int)$line['item']['product_id'], $line['qty'], (float)$line['item']['unit_price'], $line['subtotal']]);

            if ($restock) {
                $factor = (float)$line['item']['conversion_factor'] > 0 ? (float)$line['item']['conversion_factor'] : 1.0;
                $baseQty = (int)round($line['qty'] * $factor);
                $pdo->prepare('UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ? AND business_id = ?')
                    ->execute([$baseQty, (int)$line['item']['product_id'], $businessId]);
                $pdo->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, 'In', ?, ?)")
                    ->execute([$businessId, (int)$line['item']['product_id'], $baseQty, 'Sales return ' . $number]);
            }
        }

        $journalLines = [
            ['code' => '4200', 'description' => 'Sales return ' . $sale['invoice_no'], 'debit' => $net],
            ['code' => '1100', 'description' => 'Credit to customer ' . $sale['invoice_no'], 'credit' => $total],
        ];
        if ($tax > 0) {
            $journalLines[] = ['code' => '2100', 'description' => 'Tax reversed ' . $sale['invoice_no'], 'debit' => $tax];
        }
        if ($restock && $cost > 0) {
            $journalLines[] = ['code' => '1300', 'description' => 'Stock returned ' . $sale['invoice_no'], 'debit' => $cost];
            $journalLines[] = ['code' => '5000', 'description' => 'Cost reversed ' . $sale['invoice_no'], 'credit' => $cost];
        }
        $journalId = finance_post_journal($pdo, $businessId, $date, 'Sales return ' . $number . ' on ' . $sale['invoice_no'], 'sales_return', $returnId, $journalLines, $userId);

        $pdo->prepare('UPDATE sales_returns SET return_no = ?, journal_id = ? WHERE id = ? AND business_id = ?')
            ->execute([$number, $journalId, $returnId, $businessId]);

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return ['return_no' => $number, 'total' => $total, 'net' => $net, 'tax' => $tax, 'cost' => $restock ? $cost : 0.0];
}

/**
 * Return goods to a supplier: stock out, supplier debit posted against payables.
 *
 * @param array<int,int> $quantities purchase_item_id => quantity
 * @return array{return_no:string,total:float,net:float,tax:float}
 */
function sp_purchase_return(PDO $pdo, int $businessId, int $userId, int $purchaseId, string $date, string $reason, array $quantities): array
{
    sp_ensure_schema($pdo);
    finance_settings($pdo, $businessId);

    $stmt = $pdo->prepare("SELECT * FROM purchases WHERE id = ? AND business_id = ? AND status = 'Received' LIMIT 1");
    $stmt->execute([$purchaseId, $businessId]);
    $purchase = $stmt->fetch();
    if (!$purchase) {
        throw new RuntimeException('Select a received purchase order from this business.');
    }

    $stmt = $pdo->prepare('SELECT pi.*, p.name AS product_name, p.stock_quantity
        FROM purchase_items pi JOIN products p ON p.id = pi.product_id
        WHERE pi.purchase_id = ? ORDER BY pi.id');
    $stmt->execute([$purchaseId]);
    $items = $stmt->fetchAll();
    if (!$items) {
        throw new RuntimeException('This purchase order has no items to return.');
    }

    $lines = [];
    $net = 0.0;
    foreach ($items as $item) {
        $qty = (int)($quantities[(int)$item['id']] ?? 0);
        if ($qty <= 0) {
            continue;
        }
        $returnable = (int)$item['quantity'] - sp_returned_purchase_qty($pdo, (int)$item['id']);
        if ($qty > $returnable) {
            throw new RuntimeException('You can return at most ' . $returnable . ' of ' . $item['product_name'] . '.');
        }
        $factor = (float)$item['conversion_factor'] > 0 ? (float)$item['conversion_factor'] : 1.0;
        $baseQty = (int)round($qty * $factor);
        if ((int)$item['stock_quantity'] < $baseQty) {
            throw new RuntimeException('Not enough stock of ' . $item['product_name'] . ' to return ' . $baseQty . ' units.');
        }
        $subtotal = round($qty * (float)$item['unit_cost'], 2);
        $net += $subtotal;
        $lines[] = ['item' => $item, 'qty' => $qty, 'baseQty' => $baseQty, 'subtotal' => $subtotal];
    }
    if (!$lines) {
        throw new RuntimeException('Enter a return quantity on at least one line.');
    }

    $rate = (float)$purchase['tax_rate'];
    $tax = round($net * $rate / 100, 2);
    $total = round($net + $tax, 2);

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $pdo->prepare('INSERT INTO purchase_returns (business_id, purchase_id, return_no, return_date, reason, subtotal, tax_amount, total_amount, journal_id)
            VALUES (?, ?, NULL, ?, ?, ?, ?, ?, NULL)')
            ->execute([$businessId, $purchaseId, $date, $reason !== '' ? $reason : null, $net, $tax, $total]);
        $returnId = (int)$pdo->lastInsertId();
        $number = 'PR-' . str_pad((string)$returnId, 6, '0', STR_PAD_LEFT);

        foreach ($lines as $line) {
            $pdo->prepare('INSERT INTO purchase_return_items (return_id, purchase_item_id, product_id, quantity, unit_cost, subtotal)
                VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$returnId, (int)$line['item']['id'], (int)$line['item']['product_id'], $line['qty'], (float)$line['item']['unit_cost'], $line['subtotal']]);

            $pdo->prepare('UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND business_id = ?')
                ->execute([$line['baseQty'], (int)$line['item']['product_id'], $businessId]);
            $pdo->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, 'Out', ?, ?)")
                ->execute([$businessId, (int)$line['item']['product_id'], $line['baseQty'], 'Purchase return ' . $number]);
        }

        $journalLines = [
            ['code' => '2000', 'description' => 'Return to supplier ' . $purchase['reference_no'], 'debit' => $total],
            ['code' => '1300', 'description' => 'Stock returned ' . $purchase['reference_no'], 'credit' => $net],
        ];
        if ($tax > 0) {
            $journalLines[] = ['code' => '2100', 'description' => 'Tax reversed ' . $purchase['reference_no'], 'credit' => $tax];
        }
        $journalId = finance_post_journal($pdo, $businessId, $date, 'Purchase return ' . $number . ' on ' . $purchase['reference_no'], 'purchase_return', $returnId, $journalLines, $userId);

        $pdo->prepare('UPDATE purchase_returns SET return_no = ?, journal_id = ? WHERE id = ? AND business_id = ?')
            ->execute([$number, $journalId, $returnId, $businessId]);

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return ['return_no' => $number, 'total' => $total, 'net' => $net, 'tax' => $tax];
}

/** Void a sales invoice: put stock back, remove the books entry, keep an audit note. */
function sp_void_sale(PDO $pdo, int $businessId, int $saleId, string $reason): string
{
    sp_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? AND business_id = ? LIMIT 1');
    $stmt->execute([$saleId, $businessId]);
    $sale = $stmt->fetch();
    if (!$sale) {
        throw new RuntimeException('Invoice not found in this business.');
    }
    if (!empty($sale['voided_at'])) {
        throw new RuntimeException('This invoice is already void.');
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM finance_payments WHERE business_id = ? AND doc_ref = ?');
    $stmt->execute([$businessId, $sale['invoice_no']]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new RuntimeException('The invoice has a receipt. Reverse the receipt first.');
    }
    if (sp_sale_credited($pdo, $businessId, $saleId) > 0.004) {
        throw new RuntimeException('The invoice has a sales return. It cannot be voided.');
    }

    $stmt = $pdo->prepare('SELECT * FROM sale_items WHERE sale_id = ?');
    $stmt->execute([$saleId]);
    $items = $stmt->fetchAll();

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        foreach ($items as $item) {
            $factor = (float)$item['conversion_factor'] > 0 ? (float)$item['conversion_factor'] : 1.0;
            $baseQty = (int)round((float)$item['quantity'] * $factor);
            $pdo->prepare('UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ? AND business_id = ?')
                ->execute([$baseQty, (int)$item['product_id'], $businessId]);
            $pdo->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, 'In', ?, ?)")
                ->execute([$businessId, (int)$item['product_id'], $baseQty, 'Void invoice ' . $sale['invoice_no']]);
        }

        finance_delete_source($pdo, $businessId, 'sale', $saleId);

        $pdo->prepare('UPDATE sales SET voided_at = NOW(), void_reason = ? WHERE id = ? AND business_id = ?')
            ->execute([$reason !== '' ? $reason : null, $saleId, $businessId]);

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return (string)$sale['invoice_no'];
}

/** Void a received purchase order: stock out, books entry removed, order cancelled. */
function sp_void_purchase(PDO $pdo, int $businessId, int $purchaseId, string $reason): string
{
    sp_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? AND business_id = ? LIMIT 1');
    $stmt->execute([$purchaseId, $businessId]);
    $purchase = $stmt->fetch();
    if (!$purchase) {
        throw new RuntimeException('Purchase order not found in this business.');
    }
    if ($purchase['status'] !== 'Received') {
        throw new RuntimeException('Only a received order can be voided here.');
    }
    if ((float)$purchase['paid_amount'] > 0.004) {
        throw new RuntimeException('The order has a payment. Reverse the payment first.');
    }
    if (sp_purchase_credited($pdo, $businessId, $purchaseId) > 0.004) {
        throw new RuntimeException('The order has a purchase return. It cannot be voided.');
    }

    $stmt = $pdo->prepare('SELECT pi.*, p.stock_quantity, p.name AS product_name FROM purchase_items pi JOIN products p ON p.id = pi.product_id WHERE pi.purchase_id = ?');
    $stmt->execute([$purchaseId]);
    $items = $stmt->fetchAll();

    foreach ($items as $item) {
        $factor = (float)$item['conversion_factor'] > 0 ? (float)$item['conversion_factor'] : 1.0;
        $baseQty = (int)round((float)$item['quantity'] * $factor);
        if ((int)$item['stock_quantity'] < $baseQty) {
            throw new RuntimeException('Not enough stock of ' . $item['product_name'] . ' to void this order.');
        }
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        foreach ($items as $item) {
            $factor = (float)$item['conversion_factor'] > 0 ? (float)$item['conversion_factor'] : 1.0;
            $baseQty = (int)round((float)$item['quantity'] * $factor);
            $pdo->prepare('UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND business_id = ?')
                ->execute([$baseQty, (int)$item['product_id'], $businessId]);
            $pdo->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, 'Out', ?, ?)")
                ->execute([$businessId, (int)$item['product_id'], $baseQty, 'Void purchase ' . $purchase['reference_no']]);
        }

        finance_delete_source($pdo, $businessId, 'purchase', $purchaseId);

        $pdo->prepare("UPDATE purchases SET status = 'Cancelled', voided_at = NOW(), void_reason = ? WHERE id = ? AND business_id = ?")
            ->execute([$reason !== '' ? $reason : null, $purchaseId, $businessId]);

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return (string)$purchase['reference_no'];
}

/** Next document number for the current year, for example INV-2026-104. */
function sp_next_number(PDO $pdo, string $table, string $column, string $prefix): string
{
    $stmt = $pdo->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(`$column`, '-', -1) AS UNSIGNED))
        FROM `$table` WHERE `$column` LIKE ?");
    $stmt->execute([$prefix . '-%']);
    $next = (int)$stmt->fetchColumn() + 1;
    return $prefix . '-' . str_pad((string)$next, 3, '0', STR_PAD_LEFT);
}

/** Payment state of one document, from its total and the money applied to it. */
function sp_payment_status(float $total, float $paid): string
{
    if ($paid <= 0.004) {
        return 'Pending';
    }
    return $paid >= $total - 0.004 ? 'Paid' : 'Partial';
}

/** Tab bar shared by the sales and purchase pages. */
function sp_nav(string $module, string $active): void
{
    if ($module === 'sales') {
        $tabs = [
            ['sales.php', 'list', 'Sales Orders'],
            ['sales_create.php', 'new', 'New Sale'],
            ['../finance/payments.php', 'receipts', 'Receipts'],
            ['sales_return.php', 'returns', 'Returns'],
        ];
    } elseif ($module === 'inventory') {
        $tabs = [
            ['inventory.php', 'list', 'Stock Overview'],
            ['inventory_adjust.php', 'adjust', 'Adjust Stock'],
            ['inventory_ledger.php', 'ledger', 'Movement Log'],
        ];
    } else {
        $tabs = [
            ['purchases.php', 'list', 'Purchase Orders'],
            ['purchases_create.php', 'new', 'New Purchase'],
            ['../finance/payments.php', 'payments', 'Supplier Payments'],
            ['purchases_return.php', 'returns', 'Returns'],
        ];
    }

    echo '<nav class="mod-nav" aria-label="Sales and purchase sections"><div class="mod-nav-track">';
    foreach ($tabs as $tab) {
        $class = ($tab[1] === $active) ? 'mod-tab active' : 'mod-tab';
        echo '<a class="' . $class . '" href="' . $tab[0] . '">' . $tab[2] . '</a>';
    }
    echo '</div></nav>';
}

/**
 * Receive a pending purchase order: add the stock, update the cost price
 * and post the supplier bill to the ledger.
 *
 * @return string The purchase reference number.
 */
function sp_receive_purchase(PDO $pdo, int $businessId, int $purchaseId, ?int $userId = null): string
{
    $stmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? AND business_id = ? LIMIT 1');
    $stmt->execute([$purchaseId, $businessId]);
    $purchase = $stmt->fetch();
    if (!$purchase) {
        throw new RuntimeException('Purchase order not found in this business.');
    }
    if ($purchase['status'] === 'Received') {
        throw new RuntimeException('This purchase order is already received.');
    }
    if ($purchase['status'] === 'Cancelled') {
        throw new RuntimeException('A cancelled purchase order cannot be received.');
    }

    $items = $pdo->prepare('SELECT * FROM purchase_items WHERE purchase_id = ?');
    $items->execute([$purchaseId]);
    $items = $items->fetchAll();
    if (!$items) {
        throw new RuntimeException('This purchase order has no items.');
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $stmtStock = $pdo->prepare('UPDATE products SET stock_quantity = stock_quantity + :qty, cost_price = :cost WHERE id = :id');
        $stmtLog = $pdo->prepare("INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, 'In', ?, ?)");

        foreach ($items as $item) {
            $factor = (float)$item['conversion_factor'] > 0 ? (float)$item['conversion_factor'] : 1.0;
            $baseQty = (int)round((float)$item['quantity'] * $factor);
            $unitCostInBase = (float)$item['unit_cost'] / $factor;

            $stmtStock->execute([
                ':qty' => $baseQty,
                ':cost' => round($unitCostInBase, 2),
                ':id' => (int)$item['product_id'],
            ]);
            $stmtLog->execute([$businessId, (int)$item['product_id'], $baseQty, 'Purchase Order ' . $purchase['reference_no']]);
        }

        $pdo->prepare("UPDATE purchases SET status = 'Received' WHERE id = ? AND business_id = ?")
            ->execute([$purchaseId, $businessId]);

        if (!finance_source_exists($pdo, $businessId, 'purchase', $purchaseId)) {
            $net = round((float)$purchase['total_amount'] - (float)$purchase['tax_amount'], 2);
            finance_post_purchase($pdo, $businessId, $purchaseId, (string)$purchase['purchase_date'], $net, (float)$purchase['tax_amount'], (string)$purchase['reference_no'], $userId);
        }

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return (string)$purchase['reference_no'];
}

/** Cancel a purchase order that was not received yet. */
function sp_cancel_purchase(PDO $pdo, int $businessId, int $purchaseId): string
{
    $stmt = $pdo->prepare('SELECT id, reference_no, status FROM purchases WHERE id = ? AND business_id = ? LIMIT 1');
    $stmt->execute([$purchaseId, $businessId]);
    $purchase = $stmt->fetch();
    if (!$purchase) {
        throw new RuntimeException('Purchase order not found in this business.');
    }
    if ($purchase['status'] !== 'Pending') {
        throw new RuntimeException('Only a pending purchase order can be cancelled.');
    }

    $pdo->prepare("UPDATE purchases SET status = 'Cancelled' WHERE id = ? AND business_id = ?")
        ->execute([$purchaseId, $businessId]);
    finance_delete_source($pdo, $businessId, 'purchase', $purchaseId);

    return (string)$purchase['reference_no'];
}

/**
 * Record a receipt for a sales invoice or a payment for a purchase order.
 * The money is applied to the document and posted to the ledger.
 *
 * @return string The payment number.
 */
function sp_record_payment(PDO $pdo, int $businessId, int $userId, string $kind, int $docId, float $amount, string $date, string $method, string $reference, ?string $notes = null): string
{
    $amount = round($amount, 2);
    if ($amount <= 0) {
        throw new RuntimeException('Enter an amount greater than zero.');
    }

    $methods = ['Cash', 'Bank Transfer', 'Cheque', 'Card', 'Online'];
    if (!in_array($method, $methods, true)) {
        $method = 'Cash';
    }

    if ($kind === 'sale') {
        $stmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? AND business_id = ? LIMIT 1');
        $stmt->execute([$docId, $businessId]);
        $doc = $stmt->fetch();
        if (!$doc) {
            throw new RuntimeException('Invoice not found in this business.');
        }
        if (!empty($doc['voided_at'])) {
            throw new RuntimeException('This invoice was voided.');
        }
        $partyType = 'customer';
        $partyId = !empty($doc['customer_id']) ? (int)$doc['customer_id'] : null;
        $docRef = (string)$doc['invoice_no'];
        $partyName = 'Walk-in client';
        if ($partyId) {
            $stmtCustomer = $pdo->prepare('SELECT name FROM customers WHERE id = ? LIMIT 1');
            $stmtCustomer->execute([$partyId]);
            $partyName = (string)($stmtCustomer->fetchColumn() ?: 'Customer');
        }
        $remaining = round((float)$doc['total_amount'] - (float)$doc['paid_amount'], 2);
    } else {
        $stmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? AND business_id = ? LIMIT 1');
        $stmt->execute([$docId, $businessId]);
        $doc = $stmt->fetch();
        if (!$doc) {
            throw new RuntimeException('Purchase order not found in this business.');
        }
        if (!empty($doc['voided_at'])) {
            throw new RuntimeException('This purchase order was voided.');
        }
        if ($doc['status'] !== 'Received') {
            throw new RuntimeException('Receive the goods before you pay the supplier.');
        }
        $partyType = 'supplier';
        $partyId = (int)$doc['supplier_id'];
        $docRef = (string)$doc['reference_no'];
        $partyName = (string)$pdo->query('SELECT name FROM suppliers WHERE id = ' . $partyId)->fetchColumn();
        $remaining = round((float)$doc['total_amount'] - (float)$doc['paid_amount'], 2);
    }

    if ($remaining <= 0.004) {
        throw new RuntimeException('This document is already fully paid.');
    }
    if ($amount > $remaining + 0.004) {
        throw new RuntimeException('The amount is more than the open balance of ' . number_format($remaining, 2) . '.');
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $direction = $kind === 'sale' ? 'in' : 'out';
        $stmt = $pdo->prepare('INSERT INTO finance_payments
            (business_id, payment_no, payment_date, direction, party_type, party_id, amount, method, reference, doc_ref, notes, journal_id)
            VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)');
        $stmt->execute([
            $businessId,
            $date,
            $direction,
            $partyType,
            $partyId,
            $amount,
            $method,
            $reference !== '' ? $reference : null,
            $docRef,
            $notes !== '' ? $notes : null,
        ]);
        $paymentId = (int)$pdo->lastInsertId();
        $number = ($kind === 'sale' ? 'RCPT-' : 'PAY-') . str_pad((string)$paymentId, 6, '0', STR_PAD_LEFT);

        $journalId = $kind === 'sale'
            ? finance_post_receipt($pdo, $businessId, $paymentId, $date, $amount, $number . ' · ' . $partyName, $userId)
            : finance_post_supplier_payment($pdo, $businessId, $paymentId, $date, $amount, $number . ' · ' . $partyName, $userId);

        $pdo->prepare('UPDATE finance_payments SET payment_no = ?, journal_id = ? WHERE id = ? AND business_id = ?')
            ->execute([$number, $journalId, $paymentId, $businessId]);

        $paid = round((float)$doc['paid_amount'] + $amount, 2);
        if ($kind === 'sale') {
            $pdo->prepare('UPDATE sales SET paid_amount = ?, payment_status = ? WHERE id = ? AND business_id = ?')
                ->execute([$paid, sp_payment_status((float)$doc['total_amount'], $paid), $docId, $businessId]);
        } else {
            $pdo->prepare('UPDATE purchases SET paid_amount = ? WHERE id = ? AND business_id = ?')
                ->execute([$paid, $docId, $businessId]);
        }

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return $number;
}

/** Payments already recorded against one document number. */
function sp_document_payments(PDO $pdo, int $businessId, string $docRef): array
{
    if (!sp_column_exists($pdo, 'finance_payments', 'doc_ref')) {
        return [];
    }
    $stmt = $pdo->prepare('SELECT * FROM finance_payments WHERE business_id = ? AND doc_ref = ? ORDER BY payment_date ASC, id ASC');
    $stmt->execute([$businessId, $docRef]);
    return $stmt->fetchAll();
}

/**
 * Move the stock of one product and write it to the movement log.
 * Mode: In (add), Out (remove), Set (exact count).
 * The change of stock value posts to the ledger: a gain to inventory,
 * a loss to operating expenses.
 *
 * @return array{log_id:int,new_qty:int,delta:int,value:float}
 */
function sp_adjust_stock(PDO $pdo, int $businessId, int $userId, int $productId, string $mode, int $quantity, string $reason): array
{
    if (!in_array($mode, ['In', 'Out', 'Set'], true)) {
        throw new RuntimeException('Choose a valid movement type.');
    }
    if ($quantity < 0) {
        throw new RuntimeException('The quantity cannot be negative.');
    }
    if ($mode !== 'Set' && $quantity === 0) {
        throw new RuntimeException('Enter a quantity greater than zero.');
    }
    $reason = trim($reason);
    if ($reason === '') {
        throw new RuntimeException('Write a reason for the stock movement.');
    }

    // Make sure the ledger accounts exist before the stock change.
    finance_settings($pdo, $businessId);
    sp_ensure_schema($pdo);

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND business_id = ? LIMIT 1 FOR UPDATE');
        $stmt->execute([$productId, $businessId]);
        $product = $stmt->fetch();
        if (!$product) {
            throw new RuntimeException('Product not found in this business.');
        }

        $current = (int)$product['stock_quantity'];
        if ($mode === 'In') {
            $delta = $quantity;
        } elseif ($mode === 'Out') {
            if ($quantity > $current) {
                throw new RuntimeException('You cannot remove more than the ' . $current . ' units on hand.');
            }
            $delta = -$quantity;
        } else {
            $delta = $quantity - $current;
        }

        if ($delta === 0) {
            throw new RuntimeException('The stock already matches this quantity.');
        }

        $newQty = $current + $delta;
        $logType = $mode === 'Set' ? 'Adjustment' : $mode;

        $pdo->prepare('INSERT INTO stock_logs (business_id, product_id, type, quantity, reason) VALUES (?, ?, ?, ?, ?)')
            ->execute([$businessId, $productId, $logType, abs($delta), $reason]);
        $logId = (int)$pdo->lastInsertId();

        $pdo->prepare('UPDATE products SET stock_quantity = ? WHERE id = ? AND business_id = ?')
            ->execute([$newQty, $productId, $businessId]);

        $value = round(abs($delta) * (float)$product['cost_price'], 2);
        if ($value > 0) {
            $label = $product['name'] . ' (' . ($delta > 0 ? '+' : '-') . abs($delta) . ')';
            $lines = $delta > 0
                ? [
                    ['code' => '1300', 'description' => 'Stock gain ' . $label, 'debit' => $value],
                    ['code' => '6000', 'description' => 'Stock gain ' . $label, 'credit' => $value],
                ]
                : [
                    ['code' => '6000', 'description' => 'Stock loss ' . $label, 'debit' => $value],
                    ['code' => '1300', 'description' => 'Stock loss ' . $label, 'credit' => $value],
                ];
            finance_post_journal($pdo, $businessId, date('Y-m-d'), 'Stock adjustment: ' . $label . ' · ' . $reason, 'stock_adjustment', $logId, $lines, $userId);
        }

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return ['log_id' => $logId, 'new_qty' => $newQty, 'delta' => $delta, 'value' => $value];
}

/** Business letterhead for printed documents. */
function sp_business(PDO $pdo, int $businessId): array
{
    $stmt = $pdo->prepare('SELECT business_name, address, phone, logo FROM businesses WHERE id = ? LIMIT 1');
    $stmt->execute([$businessId]);
    return $stmt->fetch() ?: ['business_name' => 'My Business', 'address' => '', 'phone' => '', 'logo' => null];
}
