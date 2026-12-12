<?php
/**
 * Dizoora ERP - Account Registration Processor
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/roles.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../register.php');
    exit();
}

// 1. Verify CSRF Token
if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Security validation failed (CSRF token invalid). Please try again.');
    header('Location: ../register.php');
    exit();
}

// 2. Validate Business Type Session
$businessType = $_SESSION['business_type'] ?? '';
if (!in_array($businessType, ['product', 'service'])) {
    setFlash('danger', 'Business type session expired. Please select business type.');
    header('Location: ../business-type.php');
    exit();
}

// 3. Extract & Sanitize Inputs
$name = trim($_POST['name'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';

// 4. Input Validations
if (empty($name) || empty($email) || empty($password) || empty($confirmPassword)) {
    setFlash('danger', 'All fields are required.');
    header('Location: ../register.php');
    exit();
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    setFlash('danger', 'Please enter a valid email address.');
    header('Location: ../register.php');
    exit();
}

if (strlen($password) < 6) {
    setFlash('danger', 'Password must be at least 6 characters long.');
    header('Location: ../register.php');
    exit();
}

if ($password !== $confirmPassword) {
    setFlash('danger', 'Passwords do not match. Please verify.');
    header('Location: ../register.php');
    exit();
}

try {
    // Connect to appropriate database using dynamic router
    $pdo = getDBConnection($businessType);
    roles_ensure_schema($pdo);

    // Check for duplicate email in selected DB
    $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = :email");
    $stmtCheck->execute([':email' => $email]);
    if ($stmtCheck->fetch()) {
        setFlash('danger', 'An account with this email already exists in the ' . ucfirst($businessType) . ' workspace.');
        header('Location: ../register.php');
        exit();
    }

    // Insert new user. The first account of a business is always the owner.
    $stmtInsert = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (:name, :email, :password, 'owner')");
    $stmtInsert->execute([
        ':name' => $name,
        ':email' => $email,
        ':password' => password_hash($password, PASSWORD_DEFAULT)
    ]);

    $userId = $pdo->lastInsertId();

    // Store pending user ID in session for business details setup
    $_SESSION['pending_user_id'] = $userId;
    $_SESSION['pending_user_name'] = $name;
    $_SESSION['pending_user_email'] = $email;

    setFlash('success', 'User account created! Now complete your business details.');
    header('Location: ../business-details.php');
    exit();

} catch (PDOException $e) {
    setFlash('danger', 'Database Registration Error: ' . $e->getMessage());
    header('Location: ../register.php');
    exit();
}
