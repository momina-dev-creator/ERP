<?php
/**
 * Dizoora ERP - Account Registration Screen
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/functions.php';

// Ensure business type is selected in session
if (!isset($_SESSION['business_type']) || !in_array($_SESSION['business_type'], ['product', 'service'])) {
    setFlash('warning', 'Please choose your business type before creating an account.');
    header('Location: business-type.php');
    exit();
}

$businessType = $_SESSION['business_type'];
$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - Dizoora ERP</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

    <div class="auth-wrapper">
        <div class="auth-card">
            
            <div class="auth-header">
                <a href="index.php" class="auth-logo">
                    <div class="auth-logo-icon">D</div>
                    <div>Dizoora <span>ERP</span></div>
                </a>

                <h1 class="auth-title">Create Account</h1>
                
                <div class="badge badge-info" style="margin-top: 6px; font-size: 0.85rem;">
                    <?php echo ($businessType === 'product') ? '📦 Product Enterprise Setup' : '⚡ Service Enterprise Setup'; ?>
                </div>
            </div>

            <?php echo displayFlash(); ?>

            <form action="auth/register_process.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                <div class="form-group">
                    <label class="form-label" for="name">Full Name</label>
                    <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Alexander Wright" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">Work Email</label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="alexander@company.com" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control" placeholder="Minimum 6 characters" required minlength="6">
                </div>

                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Re-enter password" required minlength="6">
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top: 10px;">
                    Proceed to Business Details &rarr;
                </button>
            </form>

            <div class="auth-footer">
                Wrong business model? <a href="business-type.php">Change Business Type</a><br>
                Already have an account? <a href="login.php">Sign In</a>
            </div>

        </div>
    </div>

</body>
</html>
