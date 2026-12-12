<?php
/**
 * Dizoora ERP - Commercial SaaS Landing Page
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dizoora ERP - Powerful Business Management. Simplified.</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/landing.css">
</head>
<body>

    <!-- Header Navigation -->
    <header class="landing-header">
        <div class="landing-container nav-wrapper">
            <a href="index.php" class="logo-brand">
                <div class="logo-icon">D</div>
                <div>Dizoora <span>ERP</span></div>
            </a>

            <ul class="nav-links">
                <li><a href="#home">Home</a></li>
                <li><a href="#features">Features</a></li>
                <li><a href="#about">About</a></li>
                <li><a href="#contact">Contact</a></li>
            </ul>

            <div class="nav-actions">
                <a href="login.php" class="btn btn-secondary">Sign In</a>
                <a href="business-type.php" class="btn btn-primary">Sign Up / Register</a>
            </div>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="hero-section" id="home">
        <div class="landing-container">
            <!-- <div class="hero-tag">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                Next-Gen Enterprise Resource Planning
            </div> -->

            <h1 class="hero-title">
                Powerful Business Management.<br><span>Simplified.</span>
            </h1>

            <p class="hero-subtitle">
                Dizoora ERP empowers businesses to orchestrate their entire operation—from sales, inventory, and purchases to service workflows, billing, and accounting—all within a single, unified enterprise workspace.
            </p>

            <div class="hero-cta">
                <a href="business-type.php" class="btn btn-primary btn-lg">Get Started / Register Your Business</a>
                <a href="login.php" class="btn btn-secondary btn-lg">Access Workspace</a>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="features-section" id="features">
        <div class="landing-container">
            <div class="section-header">
                <h2 class="section-title">Built for Modern Commercial Operations</h2>
                <p class="section-desc">Modular, scalable, and isolated databases for both product distribution and service-based enterprises.</p>
            </div>

            <div class="features-grid">
                <!-- Feature 1 -->
                <div class="feature-card">
                    <div class="feature-icon">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    </div>
                    <h3 class="feature-title">Sales Management</h3>
                    <p class="feature-desc">Streamline quotation creation, invoicing, automated sales tracking, and real-time payment status monitoring.</p>
                </div>

                <!-- Feature 2 -->
                <div class="feature-card">
                    <div class="feature-icon">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                    </div>
                    <h3 class="feature-title">Purchase & Procurement</h3>
                    <p class="feature-desc">Manage supplier orders, incoming purchase records, inventory stocking, and vendor ledgers effortless.</p>
                </div>

                <!-- Feature 3 -->
                <div class="feature-card">
                    <div class="feature-icon">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                    </div>
                    <h3 class="feature-title">Inventory Control</h3>
                    <p class="feature-desc">Real-time SKU tracking, low stock alerts, stock adjustment logs, and automated valuation metrics.</p>
                </div>

                <!-- Feature 4 -->
                <div class="feature-card">
                    <div class="feature-icon">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    </div>
                    <h3 class="feature-title">Customer CRM</h3>
                    <p class="feature-desc">Centralized client repository, transaction history, order preferences, and outstanding balances.</p>
                </div>

                <!-- Feature 5 -->
                <div class="feature-card">
                    <div class="feature-icon">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                    </div>
                    <h3 class="feature-title">Service Workflows</h3>
                    <p class="feature-desc">Dedicated service order dispatching, job status tracking (Pending, In Progress, Completed), and appointment booking.</p>
                </div>

                <!-- Feature 6 -->
                <div class="feature-card">
                    <div class="feature-icon">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                    </div>
                    <h3 class="feature-title">Financial Analytics</h3>
                    <p class="feature-desc">Comprehensive profit & loss summaries, revenue tracking, expense categorization, and business intelligence.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- About & Contact Section -->
    <section class="features-section" id="about" style="background: var(--bg-main);">
        <div class="landing-container">
            <div class="section-header">
                <h2 class="section-title">Isolated Architecture for Maximum Security</h2>
                <p class="section-desc">Dizoora ERP maintains absolute separation between product-based and service-based business databases, guaranteeing high performance and data safety.</p>
            </div>
        </div>
    </section>

    <!-- Landing Footer -->
    <footer class="landing-footer" id="contact">
        <div class="landing-container">
            <p>&copy; <?php echo date('Y'); ?> Dizoora ERP. Commercial Enterprise Edition. All rights reserved.</p>
        </div>
    </footer>

</body>
</html>
