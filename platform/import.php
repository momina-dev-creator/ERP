<?php
/**
 * Dizoora ERP - CSV import
 *
 * Imports products or customers from a CSV file. A template with the right
 * column names can be downloaded from this page.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';
$product = $businessType === 'product';
$csrfToken = generateCSRFToken();

$templates = [
    'products' => [
        'available' => $product,
        'headers' => ['sku', 'name', 'cost_price', 'selling_price', 'stock_quantity', 'min_stock_level', 'unit'],
        'sample' => ['SKU-1001', 'Sample product', '100.00', '150.00', '25', '5', 'pcs'],
    ],
    'customers' => [
        'available' => true,
        'headers' => ['name', 'email', 'phone', 'address'],
        'sample' => ['Sample customer', 'customer@example.com', '03001234567', 'Street 1, City'],
    ],
];

$template = (string)($_GET['template'] ?? '');
if ($template !== '' && isset($templates[$template]) && $templates[$template]['available']) {
    platform_csv_download($template . '-template.csv', $templates[$template]['headers'], [$templates[$template]['sample']]);
}

$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: import.php');
        exit();
    }

    $type = (string)($_POST['type'] ?? '');
    try {
        if (!isset($templates[$type]) || !$templates[$type]['available']) {
            throw new RuntimeException('Choose a data type that this workspace supports.');
        }
        if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Choose a CSV file to upload.');
        }
        $file = $_FILES['csv_file']['tmp_name'];
        if (!is_uploaded_file($file)) {
            throw new RuntimeException('The upload did not arrive. Try again.');
        }

        $handle = fopen($file, 'r');
        if (!$handle) {
            throw new RuntimeException('The CSV file cannot be read.');
        }

        $header = fgetcsv($handle);
        if (!$header) {
            throw new RuntimeException('The CSV file is empty.');
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
        $map = [];
        foreach ($header as $index => $column) {
            $map[strtolower(trim((string)$column))] = $index;
        }

        $required = $type === 'products' ? ['sku', 'name'] : ['name'];
        foreach ($required as $column) {
            if (!array_key_exists($column, $map)) {
                throw new RuntimeException('The CSV file needs a "' . $column . '" column. Download the template.');
            }
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $rowNumber = 1;

        $pdo->beginTransaction();

        while (($row = fgetcsv($handle)) !== false) {
            $rowNumber++;
            if ($row === [null] || trim(implode('', array_map('strval', $row))) === '') {
                continue;
            }
            $get = static function (string $column) use ($row, $map): string {
                return array_key_exists($column, $map) ? trim((string)($row[$map[$column]] ?? '')) : '';
            };

            if ($type === 'products') {
                $sku = $get('sku');
                $name = $get('name');
                if ($sku === '' || $name === '') {
                    $errors[] = 'Row ' . $rowNumber . ': SKU and name are required.';
                    continue;
                }

                $cost = (float)($get('cost_price') ?: 0);
                $price = (float)($get('selling_price') ?: 0);
                $stock = (int)($get('stock_quantity') ?: 0);
                $min = (int)($get('min_stock_level') ?: 0);
                $unit = $get('unit') ?: 'pcs';

                $stmt = $pdo->prepare('SELECT id FROM products WHERE sku = ? LIMIT 1');
                $stmt->execute([$sku]);
                $existingId = (int)$stmt->fetchColumn();

                if ($existingId > 0) {
                    $own = $pdo->prepare('SELECT business_id FROM products WHERE id = ?');
                    $own->execute([$existingId]);
                    if ((int)$own->fetchColumn() !== $businessId) {
                        $errors[] = 'Row ' . $rowNumber . ': SKU ' . $sku . ' belongs to another business.';
                        continue;
                    }
                    $pdo->prepare('UPDATE products SET name = ?, cost_price = ?, selling_price = ?, stock_quantity = ?, min_stock_level = ?, unit = ? WHERE id = ? AND business_id = ?')
                        ->execute([$name, $cost, $price, $stock, $min, $unit, $existingId, $businessId]);
                    $updated++;
                } else {
                    $pdo->prepare('INSERT INTO products (business_id, sku, name, cost_price, selling_price, stock_quantity, min_stock_level, unit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$businessId, $sku, $name, $cost, $price, $stock, $min, $unit]);
                    $created++;
                }
            } else {
                $name = $get('name');
                if ($name === '') {
                    $errors[] = 'Row ' . $rowNumber . ': name is required.';
                    continue;
                }

                $email = $get('email');
                $phone = $get('phone');
                $address = $get('address');

                $hasBusiness = platform_column_exists($pdo, 'customers', 'business_id');
                $stmt = $hasBusiness
                    ? $pdo->prepare('SELECT id FROM customers WHERE name = ? AND business_id = ? LIMIT 1')
                    : $pdo->prepare('SELECT id FROM customers WHERE name = ? LIMIT 1');
                $stmt->execute($hasBusiness ? [$name, $businessId] : [$name]);

                if ($stmt->fetchColumn()) {
                    $skipped++;
                    continue;
                }

                if ($hasBusiness) {
                    $pdo->prepare('INSERT INTO customers (business_id, name, email, phone, address) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$businessId, $name, $email ?: null, $phone ?: null, $address ?: null]);
                } else {
                    $pdo->prepare('INSERT INTO customers (name, email, phone, address) VALUES (?, ?, ?, ?)')
                        ->execute([$name, $email ?: null, $phone ?: null, $address ?: null]);
                }
                $created++;
            }
        }

        fclose($handle);
        $pdo->commit();

        $result = ['type' => $type, 'created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'errors' => $errors];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-cyan">

<?php platform_nav('import'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Import Data</h1>
        <p class="page-subtitle">Load products or customers from a CSV file</p>
    </div>
    <div class="btn-row">
        <?php foreach ($templates as $key => $info): ?>
            <?php if (!$info['available']) { continue; } ?>
            <a href="import.php?template=<?php echo $key; ?>" class="btn btn-secondary"><?php echo ucfirst($key); ?> template</a>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($result): ?>
    <div class="card" style="margin-bottom:10px;">
        <h3 class="card-heading">Import Result</h3>
        <div class="sum-list">
            <div class="sum-row"><span>Created</span><span class="pos"><?php echo number_format($result['created']); ?></span></div>
            <div class="sum-row"><span>Updated</span><span><?php echo number_format($result['updated']); ?></span></div>
            <div class="sum-row"><span>Skipped</span><span><?php echo number_format($result['skipped']); ?></span></div>
        </div>
        <?php if ($result['errors']): ?>
            <div class="muted" style="margin-top:10px;font-size:.8rem;">
                <?php foreach ($result['errors'] as $error): ?>
                    <div>· <?php echo sanitize($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="doc-layout">
    <div class="card">
        <h3 class="card-heading" style="margin-bottom:10px;">Upload CSV</h3>
        <form action="import.php" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

            <div class="form-group">
                <label class="form-label">Data type *</label>
                <select name="type" class="form-control" required>
                    <?php foreach ($templates as $key => $info): ?>
                        <?php if (!$info['available']) { continue; } ?>
                        <option value="<?php echo $key; ?>"><?php echo $key === 'products' ? 'Products (update by SKU)' : 'Customers (skip existing names)'; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">CSV file *</label>
                <input type="file" name="csv_file" class="form-control" accept=".csv,text/csv" required>
            </div>

            <button type="submit" class="btn btn-primary">Import File</button>
        </form>
    </div>

    <div class="doc-side">
        <div class="card">
            <h3 class="card-heading">How It Works</h3>
            <p class="muted" style="font-size:.8rem;margin:8px 0 0;">
                Download a template first. Keep the column names. Products update when the SKU already exists. Customers with an existing name are skipped.
            </p>
        </div>
        <div class="card">
            <h3 class="card-heading">Columns</h3>
            <div class="sum-list">
                <?php foreach ($templates as $key => $info): ?>
                    <?php if (!$info['available']) { continue; } ?>
                    <div class="sum-row"><span><?php echo ucfirst($key); ?></span><span style="font-size:.75rem;"><?php echo sanitize(implode(', ', $info['headers'])); ?></span></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
