<?php
/**
 * Dizoora ERP - Workspace Sign In Screen
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/roles.php';

$csrfToken = generateCSRFToken();
$defaultType = $_SESSION['business_type'] ?? 'product';

// Make sure one demo account per role exists in each workspace.
$demoGroups = [];
foreach (['product', 'service'] as $demoType) {
    try {
        $demoPdo = getDBConnection($demoType);
        $demoGroups[$demoType] = roles_demo_accounts($demoPdo, $demoType);
    } catch (Throwable $e) {
        $demoGroups[$demoType] = [];
    }
}
$demoPassword = roles_demo_password();
$hasDemo = !empty($demoGroups['product']) || !empty($demoGroups['service']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - Dizoora ERP</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">
    <style>
        .demo-box { margin-top: 18px; padding: 14px; border: 1px solid #E2E8F0; border-radius: 10px; background: #F8FAFC; }
        .demo-box-title { font-size: .78rem; font-weight: 800; color: #0F172A; letter-spacing: .04em; text-transform: uppercase; }
        .demo-box-title span { display: block; margin-top: 3px; font-size: .72rem; font-weight: 500; letter-spacing: 0; text-transform: none; color: #64748B; }
        .demo-groups { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 10px; }
        .demo-group-label { font-size: .7rem; font-weight: 700; color: #475569; margin-bottom: 6px; text-transform: uppercase; letter-spacing: .05em; }
        .demo-grid { display: flex; flex-wrap: wrap; gap: 6px; }
        .demo-fill { font: inherit; font-size: .72rem; font-weight: 600; color: #0F766E; background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 6px; padding: 5px 8px; cursor: pointer; }
        .demo-fill:hover { border-color: #0D9488; background: #F0FDFA; }
        .demo-note { margin-top: 10px; font-size: .72rem; color: #475569; line-height: 1.5; }
        .demo-note code { background: #E2E8F0; padding: 1px 5px; border-radius: 4px; font-size: .72rem; }
        @media (max-width: 520px) { .demo-groups { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

    <div class="auth-wrapper">
        <div class="auth-card">
            
            <div class="auth-header">
                <a href="index.php" class="auth-logo">
                    <div class="auth-logo-icon">D</div>
                    <div>Dizoora <span>ERP</span></div>
                </a>

                <h1 class="auth-title">Welcome Back</h1>
                <p class="auth-subtitle">Sign in to your Dizoora ERP enterprise workspace</p>
            </div>

            <?php echo displayFlash(); ?>

            <form action="auth/login_process.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                <div class="form-group">
                    <label class="form-label">Workspace Model</label>
                    <select name="business_type" class="form-control" required>
                        <option value="product" <?php echo ($defaultType === 'product') ? 'selected' : ''; ?>>📦 Product Enterprise Workspace</option>
                        <option value="service" <?php echo ($defaultType === 'service') ? 'selected' : ''; ?>>⚡ Service Enterprise Workspace</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">Work Email</label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="name@company.com" autocomplete="username" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" autocomplete="current-password" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top: 12px;">
                    Sign In to Workspace &rarr;
                </button>
            </form>

            <?php if ($hasDemo): ?>
            <div class="demo-box">
                <div class="demo-box-title">Demo logins
                    <span>Click a role to fill the form. Each role opens its own dashboard.</span>
                </div>
                <div class="demo-groups">
                    <?php foreach (['product' => 'Product Workspace', 'service' => 'Service Workspace'] as $demoType => $groupLabel): ?>
                        <?php if (!empty($demoGroups[$demoType])): ?>
                            <div>
                                <div class="demo-group-label"><?php echo $groupLabel; ?></div>
                                <div class="demo-grid">
                                    <?php foreach ($demoGroups[$demoType] as $account): ?>
                                        <button type="button" class="demo-fill"
                                            data-type="<?php echo $demoType; ?>"
                                            data-email="<?php echo sanitize($account['email']); ?>">
                                            <?php echo sanitize(role_label($demoType, $account['role'])); ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <div class="demo-note">
                    Password for all demo accounts: <code><?php echo sanitize($demoPassword); ?></code>.
                    Change it in Settings after the first sign in.
                </div>
            </div>
            <?php endif; ?>

            <div class="auth-footer">
                Don't have a workspace? <a href="business-type.php">Register Your Business</a>
            </div>

        </div>
    </div>

    <script>
        document.querySelectorAll('.demo-fill').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('email').value = button.dataset.email;
                document.getElementById('password').value = <?php echo json_encode($demoPassword); ?>;
                document.querySelector('select[name="business_type"]').value = button.dataset.type;
                document.getElementById('password').focus();
            });
        });
    </script>

</body>
</html>
