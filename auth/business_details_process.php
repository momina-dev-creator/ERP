<?php
/**
 * Dizoora ERP - Business Details & Logo Upload Processor
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../business-details.php');
    exit();
}

// Verify CSRF Token
if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'CSRF Validation failed. Please try again.');
    header('Location: ../business-details.php');
    exit();
}

// User context
$userId = $_SESSION['pending_user_id'] ?? ($_SESSION['user_id'] ?? null);
$businessType = $_SESSION['business_type'] ?? 'product';

if (!$userId) {
    setFlash('danger', 'Session expired. Please sign up or login again.');
    header('Location: ../register.php');
    exit();
}

$businessName = trim($_POST['business_name'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$address = trim($_POST['address'] ?? '');

if (empty($businessName) || empty($phone) || empty($address)) {
    setFlash('danger', 'Business Name, Phone Number, and Address are required.');
    header('Location: ../business-details.php');
    exit();
}

// Secure Logo File Upload Processing
$logoPath = null;
if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
    $fileTmpPath = $_FILES['logo']['tmp_name'];
    $fileName = $_FILES['logo']['name'];
    $fileSize = $_FILES['logo']['size'];

    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'svg'];

    if (!in_array($fileExtension, $allowedExtensions)) {
        setFlash('danger', 'Invalid logo file format. Allowed: PNG, JPG, WEBP, SVG.');
        header('Location: ../business-details.php');
        exit();
    }

    if ($fileSize > 5 * 1024 * 1024) { // 5MB limit
        setFlash('danger', 'Logo file size exceeds the 5MB limit.');
        header('Location: ../business-details.php');
        exit();
    }

    $uploadDir = __DIR__ . '/../uploads/logos/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    // Generate safe unique filename
    $newFileName = 'logo_' . uniqid() . '_' . md5(time() . $fileName) . '.' . $fileExtension;
    $destPath = $uploadDir . $newFileName;

    if (move_uploaded_file($fileTmpPath, $destPath)) {
        $logoPath = 'uploads/logos/' . $newFileName;
    }
}

try {
    $pdo = getDBConnection($businessType);

    // Save Business Details
    $stmtInsert = $pdo->prepare("INSERT INTO businesses (user_id, business_name, address, phone, logo) VALUES (:user_id, :business_name, :address, :phone, :logo)");
    $stmtInsert->execute([
        ':user_id' => $userId,
        ':business_name' => $businessName,
        ':address' => $address,
        ':phone' => $phone,
        ':logo' => $logoPath
    ]);

    $businessId = $pdo->lastInsertId();

    // Link the owner account to this business.
    try {
        $pdo->prepare("UPDATE users SET business_id = ?, role = 'owner' WHERE id = ?")->execute([$businessId, $userId]);
    } catch (PDOException $e) {
        // The role columns are added on the next login.
    }

    // Fetch user details to authorize logged in session
    $stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = :id");
    $stmtUser->execute([':id' => $userId]);
    $user = $stmtUser->fetch();

    // Elevate session to logged_in
    session_regenerate_id(true);
    $_SESSION['logged_in'] = true;
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['business_id'] = $businessId;
    $_SESSION['business_name'] = $businessName;
    $_SESSION['business_logo'] = $logoPath;
    $_SESSION['business_type'] = $businessType;
    $_SESSION['role'] = 'owner';
    $_SESSION['is_demo'] = 0;
    $_SESSION['must_change_password'] = 0;

    // Clean pending registration session keys
    unset($_SESSION['pending_user_id'], $_SESSION['pending_user_name'], $_SESSION['pending_user_email']);

    // A product business starts with the nine standard units.
    if ($businessType === 'product') {
        require_once __DIR__ . '/../product/module_helper.php';
        sp_ensure_default_units($pdo, (int)$businessId);
    }

    if ($businessType === 'product') {
        setFlash('success', 'Welcome to Dizoora ERP! Start with the setup guide: units, categories, products and stock.');
        header('Location: ../product/setup.php');
    } else {
        setFlash('success', 'Welcome to Dizoora ERP! Start with the setup guide: services, clients, appointments and billing.');
        header('Location: ../service/setup.php');
    }
    exit();

} catch (PDOException $e) {
    setFlash('danger', 'Failed to save business details: ' . $e->getMessage());
    header('Location: ../business-details.php');
    exit();
}
