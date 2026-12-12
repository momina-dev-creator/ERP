<?php
/**
 * Dizoora ERP - Business Type Selection Screen
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/functions.php';

// Handle Business Type Selection POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $businessType = $_POST['business_type'] ?? '';
    if (in_array($businessType, ['product', 'service'])) {
        $_SESSION['business_type'] = $businessType;
        header('Location: register.php');
        exit();
    } else {
        setFlash('danger', 'Invalid business type selected.');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Select Business Type - Dizoora ERP</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

    <div class="auth-wrapper">
        <div class="selection-container">

            <div class="selection-header">
                <a href="index.php" class="auth-logo">
                    <div class="auth-logo-icon">D</div>
                    <div>Dizoora <span>ERP</span></div>
                </a>
                <h1 class="selection-title">What type of business do you operate?</h1>
                <p class="selection-subtitle">Select your enterprise model to customize your dedicated database architecture and operational tools.</p>
            </div>

            <?php echo displayFlash(); ?>

            <div class="business-cards-grid">

                <!-- Product-Based Business Card -->
                <form action="business-type.php" method="POST">
                    <input type="hidden" name="business_type" value="product">
                    <div class="business-type-card">
                        <span class="type-badge">Inventory Driven</span>
                        
                        <div class="business-icon-wrapper">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                        </div>

                        <h2 class="business-card-title">Product-Based Business</h2>
                        
                        <p class="business-card-desc">
                            Manage physical products, inventory stock levels, warehouse operations, purchase orders, suppliers, customer sales, and product accounting.
                        </p>

                        <button type="submit" class="btn btn-primary btn-block">Continue with Product Business</button>
                    </div>
                </form>

                <!-- Service-Based Business Card -->
                <form action="business-type.php" method="POST">
                    <input type="hidden" name="business_type" value="service">
                    <div class="business-type-card">
                        <span class="type-badge">Workflow Driven</span>
                        
                        <div class="business-icon-wrapper">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                        </div>

                        <h2 class="business-card-title">Service-Based Business</h2>
                        
                        <p class="business-card-desc">
                            Manage services, client relationships, service job orders, appointments, customer billing, service invoices, and hourly/project finances.
                        </p>

                        <button type="submit" class="btn btn-primary btn-block">Continue with Service Business</button>
                    </div>
                </form>

            </div>

            <div class="auth-footer">
                Already registered? <a href="login.php">Sign In to your workspace</a>
            </div>

        </div>
    </div>

</body>
</html>
