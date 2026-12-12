<?php
/**
 * Dizoora ERP - Platform layer
 *
 * Shared helpers for the platform section: schema migrations, settings,
 * API tokens, file attachments, CSV output and the platform tab bar.
 */

function platform_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
    return (bool)$stmt->fetchColumn();
}

function platform_column_exists(PDO $pdo, string $table, string $column): bool
{
    if (!platform_table_exists($pdo, $table)) {
        return false;
    }
    $stmt = $pdo->query('SHOW COLUMNS FROM `' . $table . '` LIKE ' . $pdo->quote($column));
    return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
}

/** Tables that every version of the platform layer needs. */
function platform_ensure_tables(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        version INT NOT NULL PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS platform_settings (
        business_id INT NOT NULL PRIMARY KEY,
        settings_json TEXT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS platform_api_tokens (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        name VARCHAR(80) NOT NULL,
        token_hash CHAR(64) NOT NULL,
        token_prefix VARCHAR(12) NOT NULL,
        last_used_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_platform_tokens_business (business_id),
        UNIQUE KEY uniq_platform_token_hash (token_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS platform_attachments (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        business_id INT NOT NULL,
        doc_type VARCHAR(16) NOT NULL,
        doc_id INT NOT NULL,
        original_name VARCHAR(180) NOT NULL,
        stored_name VARCHAR(180) NOT NULL,
        mime VARCHAR(80) NOT NULL,
        size INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_platform_attachments_doc (business_id, doc_type, doc_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/**
 * Versioned schema changes. Each entry is safe to run twice.
 *
 * @return array<int, array{name:string, run:callable}>
 */
function platform_migrations(): array
{
    return [
        1 => [
            'name' => 'Sales invoice paid amount',
            'run' => static function (PDO $pdo): void {
                if (platform_table_exists($pdo, 'sales') && !platform_column_exists($pdo, 'sales', 'paid_amount')) {
                    $pdo->exec('ALTER TABLE sales ADD COLUMN paid_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER total_amount');
                    $pdo->exec("UPDATE sales SET paid_amount = total_amount WHERE payment_status = 'Paid'");
                }
            },
        ],
        2 => [
            'name' => 'Purchase order paid amount',
            'run' => static function (PDO $pdo): void {
                if (platform_table_exists($pdo, 'purchases') && !platform_column_exists($pdo, 'purchases', 'paid_amount')) {
                    $pdo->exec('ALTER TABLE purchases ADD COLUMN paid_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER total_amount');
                }
            },
        ],
        3 => [
            'name' => 'Payment document reference',
            'run' => static function (PDO $pdo): void {
                if (platform_table_exists($pdo, 'finance_payments') && !platform_column_exists($pdo, 'finance_payments', 'doc_ref')) {
                    $pdo->exec('ALTER TABLE finance_payments ADD COLUMN doc_ref VARCHAR(50) NULL AFTER reference');
                }
            },
        ],
        4 => [
            'name' => 'Platform tables',
            'run' => static function (PDO $pdo): void {
                platform_ensure_tables($pdo);
            },
        ],
        5 => [
            'name' => 'Returns and void support',
            'run' => static function (PDO $pdo): void {
                if (platform_table_exists($pdo, 'sales') && !platform_column_exists($pdo, 'sales', 'voided_at')) {
                    $pdo->exec('ALTER TABLE sales ADD COLUMN voided_at DATETIME NULL, ADD COLUMN void_reason VARCHAR(255) NULL');
                }
                if (platform_table_exists($pdo, 'purchases') && !platform_column_exists($pdo, 'purchases', 'voided_at')) {
                    $pdo->exec('ALTER TABLE purchases ADD COLUMN voided_at DATETIME NULL, ADD COLUMN void_reason VARCHAR(255) NULL');
                }
                if (platform_table_exists($pdo, 'sales')) {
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
                }
                if (platform_table_exists($pdo, 'purchases')) {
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
                }
            },
        ],
    ];
}

/** @return array<int, array{version:int,name:string,applied_at:?string}> */
function platform_migration_status(PDO $pdo): array
{
    platform_ensure_tables($pdo);
    $applied = [];
    foreach ($pdo->query('SELECT * FROM schema_migrations') as $row) {
        $applied[(int)$row['version']] = $row;
    }

    $list = [];
    foreach (platform_migrations() as $version => $migration) {
        $list[] = [
            'version' => $version,
            'name' => $migration['name'],
            'applied_at' => $applied[$version]['applied_at'] ?? null,
        ];
    }
    return $list;
}

/** Apply every pending migration. @return string[] The names that ran. */
function platform_run_migrations(PDO $pdo): array
{
    platform_ensure_tables($pdo);
    $done = [];
    $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $applied = array_map('intval', $applied);

    foreach (platform_migrations() as $version => $migration) {
        if (in_array($version, $applied, true)) {
            continue;
        }
        ($migration['run'])($pdo);
        $pdo->prepare('INSERT INTO schema_migrations (version, name) VALUES (?, ?)')
            ->execute([$version, $migration['name']]);
        $done[] = $migration['name'];
    }
    return $done;
}

/** Tab bar for the platform section. */
function platform_nav(string $active): void
{
    $tabs = [
        ['index.php', 'overview', 'Overview'],
        ['notifications.php', 'notifications', 'Notifications'],
        ['pdf.php', 'pdf', 'PDF Invoice'],
        ['export.php', 'export', 'Export'],
        ['import.php', 'import', 'Import'],
        ['attachments.php', 'attachments', 'Attachments'],
        ['api.php', 'api', 'API'],
        ['integrations.php', 'integrations', 'Email & Payment'],
        ['migrations.php', 'migrations', 'Migrations'],
        ['docs.php', 'docs', 'Documentation'],
    ];

    echo '<nav class="mod-nav" aria-label="Platform sections"><div class="mod-nav-track">';
    foreach ($tabs as $tab) {
        $class = ($tab[1] === $active) ? 'mod-tab active' : 'mod-tab';
        echo '<a class="' . $class . '" href="' . $tab[0] . '">' . $tab[2] . '</a>';
    }
    echo '</div></nav>';
}

function platform_settings_defaults(): array
{
    return [
        'email_subject' => 'Invoice {invoice} from {business}',
        'email_body' => "Hello {customer},\n\nPlease find invoice {invoice} for {amount}, dated {date}.\n\nThank you,\n{business}",
        'payment_provider' => '',
        'payment_link' => '',
        'payment_note' => 'Paste a payment link template. Use {invoice} and {amount} as placeholders.',
        'allowed_extensions' => 'pdf,png,jpg,jpeg,csv,xlsx,docx',
        'max_upload_mb' => '5',
    ];
}

function platform_settings_get(PDO $pdo, int $businessId): array
{
    platform_ensure_tables($pdo);
    $stmt = $pdo->prepare('SELECT settings_json FROM platform_settings WHERE business_id = ?');
    $stmt->execute([$businessId]);
    $json = $stmt->fetchColumn();
    $saved = $json ? json_decode((string)$json, true) : [];
    return array_merge(platform_settings_defaults(), is_array($saved) ? $saved : []);
}

function platform_settings_save(PDO $pdo, int $businessId, array $settings): void
{
    platform_ensure_tables($pdo);
    $pdo->prepare('INSERT INTO platform_settings (business_id, settings_json, updated_at) VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE settings_json = VALUES(settings_json), updated_at = NOW()')
        ->execute([$businessId, json_encode($settings, JSON_UNESCAPED_SLASHES)]);
}

/** Create an API token. The plain token is returned once and never stored. */
function platform_token_create(PDO $pdo, int $businessId, string $name): string
{
    platform_ensure_tables($pdo);
    $name = trim($name) !== '' ? trim($name) : 'API client';
    $token = 'dz_' . bin2hex(random_bytes(24));
    $pdo->prepare('INSERT INTO platform_api_tokens (business_id, name, token_hash, token_prefix) VALUES (?, ?, ?, ?)')
        ->execute([$businessId, $name, hash('sha256', $token), substr($token, 0, 10)]);
    return $token;
}

/** Find the token row for a bearer token, or null. */
function platform_token_find(PDO $pdo, string $token): ?array
{
    if ($token === '' || !platform_table_exists($pdo, 'platform_api_tokens')) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM platform_api_tokens WHERE token_hash = ? LIMIT 1');
    $stmt->execute([hash('sha256', $token)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function platform_upload_dir(): string
{
    $dir = __DIR__ . '/../uploads/platform';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    return $dir;
}

/** Send a CSV download. $rows is an array of arrays. */
function platform_csv_download(string $filename, array $headers, array $rows): void
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // Excel reads UTF-8 with a BOM.
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit();
}

/**
 * Send a formatted report to Excel as a real workbook (SpreadsheetML).
 * Columns carry a type: text, money, int or date.
 */
function platform_excel_download(string $filename, string $title, array $meta, array $columns, array $rows, array $totals = []): void
{
    $esc = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_XML1, 'UTF-8');

    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
    echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";
    echo '<Styles>';
    echo '<Style ss:ID="title"><Font ss:Bold="1" ss:Size="14" ss:Color="#0F172A"/></Style>';
    echo '<Style ss:ID="meta"><Font ss:Size="10" ss:Color="#475569"/></Style>';
    echo '<Style ss:ID="head"><Font ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#0F766E" ss:Pattern="Solid"/><Alignment ss:Vertical="Bottom"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1"/></Borders></Style>';
    echo '<Style ss:ID="text"><Alignment ss:Vertical="Top"/></Style>';
    echo '<Style ss:ID="money"><NumberFormat ss:Format="#,##0.00"/></Style>';
    echo '<Style ss:ID="int"><NumberFormat ss:Format="#,##0"/></Style>';
    echo '<Style ss:ID="total"><Font ss:Bold="1"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/></Borders></Style>';
    echo '<Style ss:ID="totalMoney"><Font ss:Bold="1"/><NumberFormat ss:Format="#,##0.00"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/></Borders></Style>';
    echo '<Style ss:ID="totalInt"><Font ss:Bold="1"/><NumberFormat ss:Format="#,##0"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/></Borders></Style>';
    echo '</Styles>' . "\n";
    echo '<Worksheet ss:Name="Report"><Table>' . "\n";
    echo '<Column ss:Width="180"/>';
    foreach (array_slice($columns, 1) as $column) {
        echo '<Column ss:Width="' . (($column['type'] ?? 'text') === 'text' ? '150' : '110') . '"/>';
    }
    echo '<Row ss:Height="24"><Cell ss:StyleID="title"><Data ss:Type="String">' . $esc($title) . '</Data></Cell></Row>';
    foreach ($meta as $line) {
        echo '<Row><Cell ss:StyleID="meta"><Data ss:Type="String">' . $esc($line) . '</Data></Cell></Row>';
    }
    echo '<Row></Row>';

    echo '<Row ss:Height="20">';
    foreach ($columns as $column) {
        echo '<Cell ss:StyleID="head"><Data ss:Type="String">' . $esc($column['label']) . '</Data></Cell>';
    }
    echo '</Row>';

    foreach ($rows as $row) {
        echo '<Row>';
        foreach ($columns as $index => $column) {
            $value = $row[$index] ?? '';
            $type = $column['type'] ?? 'text';
            if (($type === 'money' || $type === 'int') && is_numeric($value)) {
                echo '<Cell ss:StyleID="' . $type . '"><Data ss:Type="Number">' . $esc($value) . '</Data></Cell>';
            } else {
                echo '<Cell ss:StyleID="text"><Data ss:Type="String">' . $esc($value) . '</Data></Cell>';
            }
        }
        echo '</Row>';
    }

    if ($totals) {
        echo '<Row>';
        foreach ($columns as $index => $column) {
            $value = $totals[$index] ?? '';
            $type = $column['type'] ?? 'text';
            $style = $type === 'money' ? 'totalMoney' : ($type === 'int' ? 'totalInt' : 'total');
            if (($type === 'money' || $type === 'int') && is_numeric($value)) {
                echo '<Cell ss:StyleID="' . $style . '"><Data ss:Type="Number">' . $esc($value) . '</Data></Cell>';
            } else {
                echo '<Cell ss:StyleID="' . $style . '"><Data ss:Type="String">' . $esc($value) . '</Data></Cell>';
            }
        }
        echo '</Row>';
    }

    echo '</Table></Worksheet></Workbook>';
    exit();
}

/** Low stock, out of stock and overdue customer balances of one business. */
function platform_alerts(PDO $pdo, int $businessId, string $businessType): array
{
    $alerts = ['low' => [], 'out' => [], 'overdue' => [], 'pending_po' => 0, 'unposted' => 0];

    if ($businessType === 'product' && platform_table_exists($pdo, 'products')) {
        $stmt = $pdo->prepare('SELECT id, name, sku, unit, stock_quantity, min_stock_level
            FROM products WHERE business_id = ? AND stock_quantity <= min_stock_level ORDER BY stock_quantity ASC');
        $stmt->execute([$businessId]);
        foreach ($stmt->fetchAll() as $row) {
            if ((int)$row['stock_quantity'] <= 0) {
                $alerts['out'][] = $row;
            } else {
                $alerts['low'][] = $row;
            }
        }
    }

    if ($businessType === 'product' && platform_table_exists($pdo, 'sales')) {
        $stmt = $pdo->prepare("SELECT s.id, s.invoice_no, s.sale_date, s.total_amount, s.paid_amount, c.name AS customer_name
            FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
            WHERE s.business_id = ? AND s.total_amount > s.paid_amount AND s.sale_date < (CURDATE() - INTERVAL 30 DAY)
            ORDER BY s.sale_date ASC LIMIT 50");
        $stmt->execute([$businessId]);
        $alerts['overdue'] = $stmt->fetchAll();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM purchases p
            WHERE p.business_id = ? AND p.status = 'Pending' AND p.purchase_date < (CURDATE() - INTERVAL 7 DAY)");
        $stmt->execute([$businessId]);
        $alerts['pending_po'] = (int)$stmt->fetchColumn();
    }

    return $alerts;
}

/** Human size of a number of bytes. */
function platform_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}
