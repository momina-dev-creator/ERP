<?php
/**
 * Dizoora ERP - Auth & Session Enforcement Guard
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/roles.php';

// Ensure user is logged in
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    setFlash('warning', 'Please sign in to access your business workspace.');
    header('Location: ../login.php');
    exit();
}

// Ensure business_type is set in session
if (!isset($_SESSION['business_type']) || !in_array($_SESSION['business_type'], ['product', 'service'])) {
    setFlash('warning', 'Please select your business type to proceed.');
    header('Location: ../business-type.php');
    exit();
}

// Ensure business_id is set in session for strict tenant isolation
if (empty($_SESSION['business_id']) && !empty($_SESSION['user_id'])) {
    require_once __DIR__ . '/../config/database.php';
    $pdoAuth = getDBConnection($_SESSION['business_type']);
    $stmtAuthBus = $pdoAuth->prepare("SELECT id, business_name, logo FROM businesses WHERE user_id = :uid LIMIT 1");
    $stmtAuthBus->execute([':uid' => $_SESSION['user_id']]);
    $authBus = $stmtAuthBus->fetch();
    if ($authBus) {
        $_SESSION['business_id'] = (int)$authBus['id'];
        $_SESSION['business_name'] = $authBus['business_name'];
        $_SESSION['business_logo'] = $authBus['logo'];
    } else {
        setFlash('warning', 'Please complete your business details to access your workspace.');
        header('Location: ../business-details.php');
        exit();
    }
}

$businessId = (int)($_SESSION['business_id'] ?? 0);

// Role guard: the current page must be open to the signed-in role.
$_SESSION['role'] = current_role();
$guardDir = basename(dirname($_SERVER['PHP_SELF']));
$guardPage = basename($_SERVER['PHP_SELF']);
$roleDenied = false;

if ($guardDir === 'finance') {
    $roleDenied = !in_array($_SESSION['role'], ['owner', 'manager'], true);
} elseif ($guardDir === 'platform') {
    $roleDenied = $_SESSION['role'] !== 'owner';
} elseif (in_array($guardDir, ['product', 'service'], true)) {
    $roleDenied = !role_page_allowed($_SESSION['business_type'], $_SESSION['role'], $guardPage);
}

if ($roleDenied) {
    setFlash('danger', 'Your role cannot open that page. Ask the owner for access.');
    header('Location: ../' . $_SESSION['business_type'] . '/dashboard.php');
    exit();
}

/**
 * Enforce specific business module access
 */
function requireBusinessType($requiredType) {
    if (($_SESSION['business_type'] ?? '') !== $requiredType) {
        $targetDashboard = ($_SESSION['business_type'] === 'product') ? '../product/dashboard.php' : '../service/dashboard.php';
        setFlash('danger', 'Access Restricted: Your business is registered as ' . ucfirst($_SESSION['business_type'] ?? '') . '-Based.');
        header('Location: ' . $targetDashboard);
        exit();
    }
}
