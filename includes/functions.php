<?php
/**
 * Dizoora ERP - Common Helper Functions
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Generate CSRF Token
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF Token
 */
function verifyCSRFToken($token) {
    if (!isset($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Sanitize Output
 */
function sanitize($data) {
    return htmlspecialchars(trim($data ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * The currency of the workspace. One place for the symbol and the code,
 * so pages, reports and charts always show the same label.
 */
if (!defined('APP_CURRENCY')) {
    define('APP_CURRENCY', 'PKR');
}

/**
 * Format Currency
 */
function formatCurrency($amount) {
    return APP_CURRENCY . ' ' . number_format((float)$amount, 2);
}

/**
 * Set Flash Alert Message
 */
function setFlash($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type, // success, danger, warning, info
        'message' => $message
    ];
}

/**
 * Display Flash Alert Message
 */
function displayFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        
        $type = sanitize($flash['type']);
        $msg = sanitize($flash['message']);
        
        $icon = '';
        if ($type === 'success') {
            $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>';
        } elseif ($type === 'danger') {
            $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>';
        } elseif ($type === 'warning') {
            $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
        } else {
            $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>';
        }

        return '<div class="alert alert-' . $type . '">
            <div class="alert-icon">' . $icon . '</div>
            <div class="alert-content">' . $msg . '</div>
            <button type="button" class="alert-close" onclick="this.parentElement.remove();">&times;</button>
        </div>';
    }
    return '';
}

/**
 * Render Status Badge HTML
 */
function renderStatusBadge($status) {
    $statusLower = strtolower($status);
    $class = 'badge-secondary';
    
    if (in_array($statusLower, ['paid', 'received', 'completed', 'active', 'confirmed'])) {
        $class = 'badge-success';
    } elseif (in_array($statusLower, ['pending', 'in progress', 'partial', 'partially paid', 'scheduled'])) {
        $class = 'badge-warning';
    } elseif (in_array($statusLower, ['cancelled', 'unpaid', 'out of stock'])) {
        $class = 'badge-danger';
    }
    
    return '<span class="badge ' . $class . '">' . sanitize($status) . '</span>';
}

/**
 * Monthly totals for the last N months (oldest -> newest), zero-filled.
 * Table/column names are passed by trusted dashboard code only (never user input).
 *
 * @return array{labels: string[], values: float[]}
 */
function getMonthlySeries(PDO $pdo, string $table, string $dateCol, string $amountCol, int $months = 6, string $extraWhere = '1=1'): array {
    $labels = [];
    $keys = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $ts = strtotime(date('Y-m-01') . " -$i month");
        $keys[] = date('Y-m', $ts);
        $labels[] = date('M', $ts);
    }

    $bid = (int)($_SESSION['business_id'] ?? 0);
    $sql = "SELECT DATE_FORMAT($dateCol, '%Y-%m') AS ym, COALESCE(SUM($amountCol), 0) AS total
            FROM $table
            WHERE business_id = ? AND $dateCol >= ? AND ($extraWhere)
            GROUP BY ym";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$bid, $keys[0] . '-01']);
    $map = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $values = [];
    foreach ($keys as $k) {
        $values[] = (float)($map[$k] ?? 0);
    }
    return ['labels' => $labels, 'values' => $values];
}
