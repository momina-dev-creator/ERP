<?php
/**
 * Dizoora ERP - JSON API (read only)
 *
 * Call with: POST/GET /platform/api_endpoint.php?resource=products
 * Header:    Authorization: Bearer dz_xxx
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit();
}

/** @param array<string,mixed> $payload */
function api_reply(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit();
}

$auth = '';
foreach ((function_exists('getallheaders') ? getallheaders() : []) as $key => $value) {
    if (strtolower((string)$key) === 'authorization') {
        $auth = (string)$value;
    }
}
if ($auth === '') {
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
}
if (stripos($auth, 'Bearer ') === 0) {
    $token = trim(substr($auth, 7));
} else {
    $token = trim((string)($_GET['token'] ?? ''));
}

if ($token === '') {
    api_reply(401, ['ok' => false, 'error' => 'Send an API token in the Authorization header.']);
}

$pdo = getDBConnection();
platform_ensure_tables($pdo);

$row = platform_token_find($pdo, $token);
if (!$row) {
    api_reply(401, ['ok' => false, 'error' => 'The API token is not valid.']);
}

$businessId = (int)$row['business_id'];
$pdo->prepare('UPDATE platform_api_tokens SET last_used_at = NOW() WHERE id = ?')->execute([(int)$row['id']]);

$stmt = $pdo->prepare('SELECT business_name FROM businesses WHERE id = ? LIMIT 1');
$stmt->execute([$businessId]);
$businessName = (string)$stmt->fetchColumn();
$hasProducts = platform_table_exists($pdo, 'products');

$resource = (string)($_GET['resource'] ?? 'summary');

$reply = static function (array $data, string $resource) use ($businessName): void {
    api_reply(200, [
        'ok' => true,
        'business' => $businessName,
        'resource' => $resource,
        'count' => count($data),
        'generated_at' => date('c'),
        'data' => $data,
    ]);
};

switch ($resource) {
    case 'summary':
        $summary = ['business' => $businessName];
        if ($hasProducts) {
            $stmt = $pdo->prepare('SELECT COUNT(*) AS skus, COALESCE(SUM(stock_quantity), 0) AS units,
                    COALESCE(SUM(GREATEST(stock_quantity, 0) * cost_price), 0) AS stock_value
                FROM products WHERE business_id = ?');
            $stmt->execute([$businessId]);
            $summary += $stmt->fetch(PDO::FETCH_ASSOC);
        }
        if (platform_table_exists($pdo, 'sales')) {
            $stmt = $pdo->prepare('SELECT COUNT(*) AS invoices, COALESCE(SUM(total_amount), 0) AS sales_value,
                    COALESCE(SUM(total_amount - paid_amount), 0) AS receivables
                FROM sales WHERE business_id = ?');
            $stmt->execute([$businessId]);
            $summary += $stmt->fetch(PDO::FETCH_ASSOC);
        }
        if (platform_table_exists($pdo, 'purchases')) {
            $stmt = $pdo->prepare("SELECT COUNT(*) AS orders, COALESCE(SUM(total_amount - paid_amount), 0) AS payables
                FROM purchases WHERE business_id = ? AND status = 'Received'");
            $stmt->execute([$businessId]);
            $summary += $stmt->fetch(PDO::FETCH_ASSOC);
        }
        api_reply(200, ['ok' => true, 'business' => $businessName, 'resource' => 'summary', 'generated_at' => date('c'), 'data' => $summary]);

        // no break, api_reply exits
    case 'products':
        if (!$hasProducts) {
            api_reply(404, ['ok' => false, 'error' => 'The product workspace has no products resource.']);
        }
        $stmt = $pdo->prepare('SELECT id, sku, name, unit, cost_price, selling_price, stock_quantity, min_stock_level
            FROM products WHERE business_id = ? ORDER BY name');
        $stmt->execute([$businessId]);
        $reply($stmt->fetchAll(PDO::FETCH_ASSOC), 'products');
        break;

    case 'stock':
        if (!$hasProducts) {
            api_reply(404, ['ok' => false, 'error' => 'The product workspace has no stock resource.']);
        }
        $stmt = $pdo->prepare('SELECT sku, name, unit, stock_quantity, min_stock_level,
                (GREATEST(stock_quantity, 0) * cost_price) AS stock_value
            FROM products WHERE business_id = ? ORDER BY name');
        $stmt->execute([$businessId]);
        $reply($stmt->fetchAll(PDO::FETCH_ASSOC), 'stock');
        break;

    case 'sales':
        if (!platform_table_exists($pdo, 'sales')) {
            api_reply(404, ['ok' => false, 'error' => 'The service workspace has no sales invoices resource.']);
        }
        $stmt = $pdo->prepare('SELECT s.id, s.invoice_no, s.sale_date, c.name AS customer, s.total_amount, s.paid_amount,
                (s.total_amount - s.paid_amount) AS balance, s.payment_status
            FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
            WHERE s.business_id = ? ORDER BY s.sale_date DESC, s.id DESC LIMIT 500');
        $stmt->execute([$businessId]);
        $reply($stmt->fetchAll(PDO::FETCH_ASSOC), 'sales');
        break;

    case 'purchases':
        if (!platform_table_exists($pdo, 'purchases')) {
            api_reply(404, ['ok' => false, 'error' => 'The service workspace has no purchase orders resource.']);
        }
        $stmt = $pdo->prepare('SELECT p.id, p.reference_no, p.purchase_date, s.name AS supplier, p.total_amount, p.paid_amount,
                (p.total_amount - p.paid_amount) AS balance, p.status
            FROM purchases p JOIN suppliers s ON s.id = p.supplier_id
            WHERE p.business_id = ? ORDER BY p.purchase_date DESC, p.id DESC LIMIT 500');
        $stmt->execute([$businessId]);
        $reply($stmt->fetchAll(PDO::FETCH_ASSOC), 'purchases');
        break;

    case 'customers':
        if (platform_column_exists($pdo, 'customers', 'business_id')) {
            $stmt = $pdo->prepare('SELECT id, name, email, phone FROM customers WHERE business_id = ? ORDER BY name');
            $stmt->execute([$businessId]);
        } else {
            $stmt = $pdo->query('SELECT id, name, email, phone FROM customers ORDER BY name');
        }
        $reply($stmt->fetchAll(PDO::FETCH_ASSOC), 'customers');
        break;

    default:
        api_reply(404, [
            'ok' => false,
            'error' => 'Unknown resource. Use summary, products, stock, sales, purchases or customers.',
        ]);
}
