<?php
/**
 * Dizoora ERP - Dynamic Enterprise Sidebar Component
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$businessType = $_SESSION['business_type'] ?? 'product';
$currentPage = basename($_SERVER['PHP_SELF']);
$currentDir = basename(dirname($_SERVER['PHP_SELF']));
$userName = $_SESSION['user_name'] ?? 'Enterprise User';
$businessName = $_SESSION['business_name'] ?? 'Dizoora Workspace';
require_once __DIR__ . '/roles.php';
$roleName = role_label($businessType, current_role());
?>

<aside class="app-sidebar">
    <div class="sidebar-header">
        <a href="<?php echo ($businessType === 'product') ? '../product/dashboard.php' : '../service/dashboard.php'; ?>" class="sidebar-brand">
            <div class="sidebar-brand-icon">D</div>
            <div>Dizoora <span>ERP</span></div>
        </a>
    </div>

    <ul class="sidebar-menu">
        <li class="menu-category">MAIN NAVIGATION</li>
        
        <?php if ($businessType === 'product'): ?>
            <li class="menu-item">
                <a href="../product/dashboard.php" class="menu-link <?php echo ($currentDir === 'product' && $currentPage === 'dashboard.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
                    <span>Dashboard</span>
                </a>
            </li>

            <li class="menu-item">
                <a href="../product/setup.php" class="menu-link <?php echo ($currentPage === 'setup.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                    <span>Setup Guide</span>
                </a>
            </li>

            <li class="menu-category">CATALOG & INVENTORY</li>
            <li class="menu-item">
                <a href="../product/products.php" class="menu-link <?php echo ($currentPage === 'products.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                    <span>Products</span>
                </a>
            </li>
            <li class="menu-item">
                <a href="../product/categories.php" class="menu-link <?php echo ($currentPage === 'categories.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                    <span>Categories</span>
                </a>
            </li>
            <li class="menu-item">
                <a href="../product/units.php" class="menu-link <?php echo ($currentPage === 'units.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 6H3"/><path d="M21 12H3"/><path d="M21 18H3"/></svg>
                    <span>Units</span>
                </a>
            </li>
            <li class="menu-item">
                <a href="../product/inventory.php" class="menu-link <?php echo (in_array($currentPage, ['inventory.php', 'inventory_adjust.php', 'inventory_ledger.php'])) ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                    <span>Stock & Inventory</span>
                </a>
            </li>

            <li class="menu-category">COMMERCE & SALES</li>
            <li class="menu-item">
                <a href="../product/sales.php" class="menu-link <?php echo (in_array($currentPage, ['sales.php', 'sales_create.php', 'sales_view.php', 'sales_return.php'])) ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    <span>Sales Orders</span>
                </a>
            </li>
            <li class="menu-item">
                <a href="../product/purchases.php" class="menu-link <?php echo (in_array($currentPage, ['purchases.php', 'purchases_create.php', 'purchases_view.php', 'purchases_return.php'])) ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                    <span>Purchases</span>
                </a>
            </li>

            <li class="menu-category">STAKEHOLDERS</li>
            <li class="menu-item">
                <a href="../product/customers.php" class="menu-link <?php echo ($currentPage === 'customers.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <span>Customers</span>
                </a>
            </li>
            <li class="menu-item">
                <a href="../product/suppliers.php" class="menu-link <?php echo ($currentPage === 'suppliers.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                    <span>Suppliers</span>
                </a>
            </li>

        <?php else: ?>
            <li class="menu-item">
                <a href="../service/dashboard.php" class="menu-link <?php echo ($currentDir === 'service' && $currentPage === 'dashboard.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
                    <span>Dashboard</span>
                </a>
            </li>

            <li class="menu-item">
                <a href="../service/setup.php" class="menu-link <?php echo ($currentPage === 'setup.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                    <span>Setup Guide</span>
                </a>
            </li>

            <li class="menu-category">SERVICE CATALOG</li>
            <li class="menu-item">
                <a href="../service/services.php" class="menu-link <?php echo ($currentPage === 'services.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                    <span>Services Catalog</span>
                </a>
            </li>
            <li class="menu-item">
                <a href="../service/categories.php" class="menu-link <?php echo ($currentPage === 'categories.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7h18M3 12h18M3 17h18"/></svg>
                    <span>Service Categories</span>
                </a>
            </li>

            <li class="menu-category">SALES & BILLING</li>
            <li class="menu-item">
                <a href="../service/quotes.php" class="menu-link <?php echo (in_array($currentPage, ['quotes.php', 'quote_create.php', 'quote_view.php', 'quote_print.php'])) ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="15" x2="15" y2="15"/><line x1="12" y1="12" x2="12" y2="18"/></svg>
                    <span>Quotes & Estimates</span>
                </a>
            </li>
            <li class="menu-item">
                <a href="../service/service_orders.php" class="menu-link <?php echo (in_array($currentPage, ['service_orders.php', 'orders_create.php', 'order_view.php'])) ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    <span>Service Orders</span>
                </a>
            </li>
            <li class="menu-item">
                <a href="../service/contracts.php" class="menu-link <?php echo ($currentPage === 'contracts.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h11l5 5v11a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><path d="M14 4v6h6"/><path d="M8 14h8"/><path d="M8 18h5"/></svg>
                    <span>Recurring Contracts</span>
                </a>
            </li>
            <li class="menu-item">
                <a href="../service/invoices.php" class="menu-link <?php echo (in_array($currentPage, ['invoices.php', 'invoice_view.php'])) ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                    <span>Invoices & Billing</span>
                </a>
            </li>

            <li class="menu-category">OPERATIONS</li>
            <li class="menu-item">
                <a href="../service/appointments.php" class="menu-link <?php echo ($currentPage === 'appointments.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    <span>Appointments & Schedule</span>
                </a>
            </li>
            <li class="menu-item">
                <a href="../service/team.php" class="menu-link <?php echo ($currentPage === 'team.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <span>Service Team</span>
                </a>
            </li>

            <li class="menu-category">CLIENTS</li>
            <li class="menu-item">
                <a href="../service/customers.php" class="menu-link <?php echo ($currentPage === 'customers.php') ? 'active' : ''; ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <span>Customers</span>
                </a>
            </li>
        <?php endif; ?>

        <li class="menu-category">PLATFORM</li>
        <li class="menu-item">
            <a href="<?php echo ($businessType === 'product') ? '../product/settings.php' : '../service/settings.php'; ?>" class="menu-link <?php echo ($currentPage === 'settings.php') ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.08a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h.08a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.08a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                <span>Settings</span>
            </a>
        </li>
        <li class="menu-item">
            <a href="../platform/index.php" class="menu-link <?php echo ($currentDir === 'platform') ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
                <span>Platform</span>
            </a>
        </li>

        <li class="menu-category">FINANCE & REPORTS</li>
        <li class="menu-item">
            <a href="../finance/dashboard.php" class="menu-link <?php echo ($currentDir === 'finance') ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                <span>Accounting &amp; Finance</span>
            </a>
        </li>
        <li class="menu-item">
            <a href="<?php echo ($businessType === 'product') ? '../product/expenses.php' : '../service/expenses.php'; ?>" class="menu-link <?php echo ($currentPage === 'expenses.php') ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                <span>Expenses</span>
            </a>
        </li>
        <li class="menu-item">
            <a href="<?php echo ($businessType === 'product') ? '../product/reports.php' : '../service/reports.php'; ?>" class="menu-link <?php echo (in_array($currentPage, ['reports.php', 'report_view.php'], true)) ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                <span>Reports & Analytics</span>
            </a>
        </li>
    </ul>

    <div class="sidebar-footer">
        <div class="user-pill">
            <div class="user-avatar"><?php echo strtoupper(substr($userName, 0, 1)); ?></div>
            <div class="user-info">
                <div class="user-name"><?php echo sanitize($userName); ?></div>
                <div class="user-role"><?php echo ucfirst($businessType); ?> · <?php echo sanitize($roleName); ?></div>
            </div>
        </div>
    </div>
</aside>
