<?php
/**
 * Dizoora ERP - Workspace Top Header Component
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$businessType = $_SESSION['business_type'] ?? 'product';
$businessName = $_SESSION['business_name'] ?? 'Enterprise Workspace';
$businessLogo = $_SESSION['business_logo'] ?? null;

require_once __DIR__ . '/roles.php';
$navConfig = role_nav_config();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dizoora ERP - Enterprise Dashboard</title>
    <script>
        window.DZ_NAV = <?php echo json_encode($navConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script>
        try {
            if (window.innerWidth > 768 && localStorage.getItem('dzSidebarCollapsed') === '1') {
                document.documentElement.classList.add('sidebar-collapsed');
            }
        } catch (e) {}
    </script>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/dashboard.css'); ?>">
</head>
<body>
<div class="app-layout">
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="app-main">
        <header class="app-header">
            <div class="header-left">
                <button type="button" class="mobile-toggle" id="mobileSidebarToggle"
                    aria-label="Show or hide the sidebar menu" aria-expanded="true" title="Show or hide the menu">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>

                <div class="header-business-badge">
                    <?php if ($businessLogo && file_exists(__DIR__ . '/../' . $businessLogo)): ?>
                        <img src="../<?php echo sanitize($businessLogo); ?>" alt="Logo" class="business-logo-thumb">
                    <?php else: ?>
                        <div class="sidebar-brand-icon" style="width: 28px; height: 28px; font-size: 0.85rem;">
                            <?php echo strtoupper(substr($businessName, 0, 1)); ?>
                        </div>
                    <?php endif; ?>
                    <div class="business-name-heading"><?php echo sanitize($businessName); ?></div>
                </div>
            </div>

            <div class="header-right">
                <div class="workspace-type-pill">
                    <?php echo ($businessType === 'product') ? '📦 Product Enterprise' : '⚡ Service Enterprise'; ?>
                </div>

                <?php if (basename($_SERVER['PHP_SELF']) !== 'setup.php' && role_page_allowed($businessType, current_role(), 'setup.php')): ?>
                    <a href="<?php echo ($businessType === 'product') ? '../product/setup.php' : '../service/setup.php'; ?>" class="btn btn-outline-gold btn-sm header-guide-btn" title="Open the setup guide again">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                        Setup Guide
                    </a>
                <?php endif; ?>

                <a href="../logout.php" class="btn btn-outline-gold btn-sm">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    Logout
                </a>
            </div>
        </header>

        <main class="app-content">
            <?php echo displayFlash(); ?>
