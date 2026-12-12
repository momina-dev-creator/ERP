<?php
/**
 * Dizoora ERP - Business Details & Logo Setup Screen
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/functions.php';

// Check if pending registration session exists
if (!isset($_SESSION['pending_user_id']) && (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true)) {
    setFlash('warning', 'Please complete account registration first.');
    header('Location: register.php');
    exit();
}

$businessType = $_SESSION['business_type'] ?? 'product';
$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Business Details - Dizoora ERP</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

    <div class="auth-wrapper">
        <div class="auth-card" style="max-width: 550px;">
            
            <div class="auth-header">
                <a href="index.php" class="auth-logo">
                    <div class="auth-logo-icon">D</div>
                    <div>Dizoora <span>ERP</span></div>
                </a>

                <h1 class="auth-title">Register Your Business</h1>
                <p class="auth-subtitle">Provide your business operating details to launch your enterprise workspace.</p>
            </div>

            <?php echo displayFlash(); ?>

            <form action="auth/business_details_process.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                <div class="form-group">
                    <label class="form-label" for="business_name">Business / Company Name <span style="color: var(--danger);">*</span></label>
                    <input type="text" id="business_name" name="business_name" class="form-control" placeholder="e.g. Apex Global Trading Ltd." required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="phone">Business Phone Number <span style="color: var(--danger);">*</span></label>
                    <input type="text" id="phone" name="phone" class="form-control" placeholder="+1 (555) 019-2831" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="address">Business Headquarter Address <span style="color: var(--danger);">*</span></label>
                    <textarea id="address" name="address" class="form-control" placeholder="100 Enterprise Way, Industrial District, CA 90210" required></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">Business Logo <span style="color: var(--text-muted); font-weight: normal;">(Optional - PNG, JPG, WEBP, SVG max 5MB)</span></label>
                    <div class="file-upload-box" onclick="document.getElementById('logo').click();">
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--primary-gold); margin-bottom: 8px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        <div id="file-upload-label" style="font-size: 0.9rem; color: var(--text-secondary);">Click to choose file or drop logo here</div>
                    </div>
                    <input type="file" id="logo" name="logo" accept="image/png, image/jpeg, image/webp, image/svg+xml" style="display: none;" onchange="document.getElementById('file-upload-label').innerText = this.files[0] ? this.files[0].name : 'Click to choose file';">
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top: 16px;">
                    Complete Registration & Launch Workspace &rarr;
                </button>
            </form>

        </div>
    </div>

</body>
</html>
