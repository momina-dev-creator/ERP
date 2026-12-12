<?php
/**
 * Dizoora ERP - Product Business Customers Directory
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: customers.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'add' || $action === 'edit') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if (!empty($name)) {
            if ($action === 'add') {
                $stmt = $pdo->prepare("INSERT INTO customers (business_id, name, email, phone, address) VALUES (:business_id, :name, :email, :phone, :address)");
                $stmt->execute([':business_id' => $businessId, ':name' => $name, ':email' => $email, ':phone' => $phone, ':address' => $address]);
                setFlash('success', 'Customer registered successfully.');
            } else {
                $id = (int)$_POST['id'];
                $stmt = $pdo->prepare("UPDATE customers SET name = :name, email = :email, phone = :phone, address = :address WHERE id = :id AND business_id = :business_id");
                $stmt->execute([':name' => $name, ':email' => $email, ':phone' => $phone, ':address' => $address, ':id' => $id, ':business_id' => $businessId]);
                setFlash('success', 'Customer updated.');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM customers WHERE id = :id AND business_id = :business_id");
        $stmt->execute([':id' => $id, ':business_id' => $businessId]);
        setFlash('success', 'Customer removed.');
    }

    header('Location: customers.php');
    exit();
}

$stmtCust = $pdo->prepare("SELECT c.*, (SELECT COUNT(*) FROM sales WHERE customer_id = c.id AND business_id = ?) as total_sales, (SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE customer_id = c.id AND business_id = ?) as total_spent FROM customers c WHERE c.business_id = ? ORDER BY c.id DESC");
$stmtCust->execute([$businessId, $businessId, $businessId]);
$customers = $stmtCust->fetchAll();

// KPI summaries (derived from the rows loaded above)
$custCount   = count($customers);
$custBuyers  = count(array_filter($customers, function ($c) { return (int)$c['total_sales'] > 0; }));
$custRevenue = array_sum(array_column($customers, 'total_spent'));

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-cyan">

<div class="page-header">
    <div>
        <h1 class="page-title">Customer CRM Directory</h1>
        <p class="page-subtitle">Track wholesale clients, retail customers, sales frequency, and total expenditure</p>
    </div>

    <div>
        <button class="btn btn-primary" data-modal-target="addCustomerModal">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add New Customer
        </button>
    </div>
</div>

<!-- KPI summary -->
<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Registered Customers</div>
            <div class="stat-value"><?php echo number_format($custCount); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Active Buyers</div>
            <div class="stat-value"><?php echo number_format($custBuyers); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Lifetime Revenue</div>
            <div class="stat-value"><?php echo formatCurrency($custRevenue); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Customer Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Address</th>
                    <th>Orders Placed</th>
                    <th>Total Spent</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                    <tr><td colspan="7" style="text-align: center; color: var(--text-muted); padding: 30px;">No customers registered yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($customers as $c): ?>
                        <tr>
                            <td><strong><?php echo sanitize($c['name']); ?></strong></td>
                            <td><?php echo sanitize($c['email'] ?? '—'); ?></td>
                            <td><?php echo sanitize($c['phone'] ?? '—'); ?></td>
                            <td><?php echo sanitize($c['address'] ?? '—'); ?></td>
                            <td><span class="badge badge-info"><?php echo $c['total_sales']; ?> Orders</span></td>
                            <td><strong class="money"><?php echo formatCurrency($c['total_spent']); ?></strong></td>
                            <td style="text-align: right;">
                                <?php $viewRows = [
                                    ['Customer name', $c['name']],
                                    ['Email', $c['email'] ?? ''],
                                    ['Phone', $c['phone'] ?? ''],
                                    ['Address', $c['address'] ?? ''],
                                    ['Orders placed', ($c['total_sales'] ?? 0) . ' order(s)'],
                                    ['Total spent', formatCurrency($c['total_spent'] ?? 0)],
                                ]; ?>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="viewRecord('Customer details', <?php echo htmlspecialchars(json_encode($viewRows, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>)">View</button>
                                <button class="btn btn-secondary btn-sm" onclick="editCustomer(<?php echo htmlspecialchars(json_encode($c)); ?>)">Edit</button>
                                <form action="customers.php" method="POST" style="display: inline;" onsubmit="return confirm('Delete customer?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal-backdrop" id="addCustomerModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="custModalTitle">Add Customer</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form action="customers.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="custAction" value="add">
                <input type="hidden" name="id" id="custId" value="">

                <div class="form-group">
                    <label class="form-label">Full Name / Business Name *</label>
                    <input type="text" name="name" id="custName" class="form-control" required placeholder="e.g. Nexus Retailers">
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="custEmail" class="form-control" placeholder="buying@nexusretail.com">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Phone Number</label>
                        <input type="text" name="phone" id="custPhone" class="form-control" placeholder="+1 (555) 111-2222">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Address</label>
                    <textarea name="address" id="custAddress" class="form-control" placeholder="Shipping/Billing Address..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Customer</button>
            </div>
        </form>
    </div>
</div>

<script>
function editCustomer(c) {
    document.getElementById('custModalTitle').innerText = 'Edit Customer';
    document.getElementById('custAction').value = 'edit';
    document.getElementById('custId').value = c.id;
    document.getElementById('custName').value = c.name;
    document.getElementById('custEmail').value = c.email || '';
    document.getElementById('custPhone').value = c.phone || '';
    document.getElementById('custAddress').value = c.address || '';
    document.getElementById('addCustomerModal').classList.add('show');
}
</script>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
