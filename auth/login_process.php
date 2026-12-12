<?php
/**
 * Dizoora ERP - Authentication Processor
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/roles.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../login.php');
    exit();
}

// Verify CSRF Token
if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Security validation failed (CSRF token invalid). Please try again.');
    header('Location: ../login.php');
    exit();
}

$businessType = $_POST['business_type'] ?? 'product';
$email = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';

if (empty($email) || empty($password)) {
    setFlash('danger', 'Please provide email and password.');
    header('Location: ../login.php');
    exit();
}

try {
    // Helper to log in user session
    $authenticateUser = function ($activePdo, $userData, $activeType) {
        $business = null;

        // Staff accounts carry their business id. Old owner accounts do not.
        if (!empty($userData['business_id'])) {
            $stmtBus = $activePdo->prepare('SELECT * FROM businesses WHERE id = :id LIMIT 1');
            $stmtBus->execute([':id' => (int)$userData['business_id']]);
            $business = $stmtBus->fetch();
        }
        if (!$business) {
            $stmtBus = $activePdo->prepare('SELECT * FROM businesses WHERE user_id = :user_id LIMIT 1');
            $stmtBus->execute([':user_id' => $userData['id']]);
            $business = $stmtBus->fetch();
        }

        $role = $userData['role'] ?? 'owner';
        if (!in_array($role, roles_list($activeType), true)) {
            $role = 'owner';
        }

        session_regenerate_id(true);
        $_SESSION['logged_in'] = true;
        $_SESSION['user_id'] = $userData['id'];
        $_SESSION['user_name'] = $userData['name'];
        $_SESSION['user_email'] = $userData['email'];
        $_SESSION['role'] = $role;
        $_SESSION['is_demo'] = (int)($userData['is_demo'] ?? 0);
        $_SESSION['must_change_password'] = (int)($userData['must_change_password'] ?? 0);
        $_SESSION['business_id'] = $business ? $business['id'] : null;
        $_SESSION['business_name'] = $business ? $business['business_name'] : 'Dizoora Workspace';
        $_SESSION['business_logo'] = $business ? $business['logo'] : null;
        $_SESSION['business_type'] = $activeType;

        if (!empty($userData['is_demo'])) {
            setFlash('warning', 'Demo ' . role_label($activeType, $role) . ' account. Change the password in Settings after you sign in.');
        } else {
            setFlash('success', 'Signed in as ' . role_label($activeType, $role) . '. Welcome back!');
        }

        header('Location: ../' . $activeType . '/dashboard.php');
        exit();
    };

    // 1. Check primary database connection based on chosen business type
    $pdo = getDBConnection($businessType);
    roles_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email');
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if ($user && ($password === $user['password'] || password_verify($password, $user['password']))) {
        $authenticateUser($pdo, $user, $businessType);
    }

    // 2. Check alternate database workspace if user not found or failed in primary
    $altType = ($businessType === 'product') ? 'service' : 'product';
    $altPdo = getDBConnection($altType);
    roles_ensure_schema($altPdo);
    $stmtAlt = $altPdo->prepare('SELECT * FROM users WHERE email = :email');
    $stmtAlt->execute([':email' => $email]);
    $altUser = $stmtAlt->fetch();

    if ($altUser && ($password === $altUser['password'] || password_verify($password, $altUser['password']))) {
        // Auto-route user to their registered workspace
        $authenticateUser($altPdo, $altUser, $altType);
    }

    // 3. Clear diagnostic feedback if account belongs to alternate workspace
    if ($altUser) {
        setFlash('danger', 'This account is registered under the ' . ucfirst($altType) . ' Enterprise Workspace. Please select ' . ucfirst($altType) . ' Enterprise Workspace or verify your password.');
        header('Location: ../login.php');
        exit();
    }

    setFlash('danger', 'Invalid email or password for ' . ucfirst($businessType) . ' workspace.');
    header('Location: ../login.php');
    exit();

} catch (PDOException $e) {
    setFlash('danger', 'Database Login Error: ' . $e->getMessage());
    header('Location: ../login.php');
    exit();
}
