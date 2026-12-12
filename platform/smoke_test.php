<?php
/**
 * Dizoora ERP - smoke test (command line only)
 *
 * Run: php platform/smoke_test.php
 * Checks the database, the platform tables, the books and the page files.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this test from the command line.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "[PASS] " . $label . ($detail !== '' ? " (" . $detail . ")" : '') . PHP_EOL;
    } else {
        $fail++;
        echo "[FAIL] " . $label . ($detail !== '' ? " (" . $detail . ")" : '') . PHP_EOL;
    }
}

$files = [
    'platform_helper.php', 'index.php', 'notifications.php', 'pdf.php', 'pdf_writer.php',
    'export.php', 'import.php', 'attachments.php', 'api.php', 'api_endpoint.php',
    'integrations.php', 'migrations.php', 'docs.php',
];
foreach ($files as $file) {
    check('File platform/' . $file, is_file(__DIR__ . '/' . $file));
}

foreach (['product' => 'Product', 'service' => 'Service'] as $type => $label) {
    echo PHP_EOL . '--- ' . $label . ' database ---' . PHP_EOL;
    try {
        $pdo = getDBConnection($type);
        check($label . ' connection', true);
    } catch (Throwable $e) {
        check($label . ' connection', false, $e->getMessage());
        continue;
    }

    try {
        platform_ensure_tables($pdo);
        foreach (['schema_migrations', 'platform_settings', 'platform_api_tokens', 'platform_attachments'] as $table) {
            check($label . ' table ' . $table, platform_table_exists($pdo, $table));
        }
    } catch (Throwable $e) {
        check($label . ' platform tables', false, $e->getMessage());
    }

    if (platform_table_exists($pdo, 'finance_journal_lines')) {
        $row = $pdo->query('SELECT COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c FROM finance_journal_lines')->fetch();
        check($label . ' books balanced', abs((float)$row['d'] - (float)$row['c']) < 0.005,
            number_format((float)$row['d'], 2) . ' vs ' . number_format((float)$row['c'], 2));

        $rows = (int)$pdo->query('SELECT COUNT(*) FROM finance_journals j
            WHERE NOT EXISTS (SELECT 1 FROM finance_journal_lines l WHERE l.journal_id = j.id)')->fetchColumn();
        check($label . ' journals with lines', $rows === 0, $rows . ' empty journal(s)');
    }

    if ($type === 'product') {
        foreach (['sales' => 'paid_amount', 'purchases' => 'paid_amount', 'finance_payments' => 'doc_ref'] as $table => $column) {
            if (platform_table_exists($pdo, $table)) {
                check('Product column ' . $table . '.' . $column, platform_column_exists($pdo, $table, $column));
            }
        }

        $row = $pdo->query('SELECT COUNT(*) FROM products WHERE stock_quantity < 0')->fetchColumn();
        check('Product stock not negative', (int)$row === 0, $row . ' product(s)');

        $row = $pdo->query('SELECT COUNT(*) FROM sales WHERE paid_amount > total_amount + 0.004')->fetchColumn();
        check('Product invoices not overpaid', (int)$row === 0, $row . ' invoice(s)');
    }
}

echo PHP_EOL . 'Result: ' . $pass . ' passed, ' . $fail . ' failed.' . PHP_EOL;
exit($fail === 0 ? 0 : 1);
