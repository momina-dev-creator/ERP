<?php
/**
 * Dizoora ERP - Suppliers Directory & Ledger
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: suppliers.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'add' || $action === 'edit') {
        $name = trim($_POST['name'] ?? '');
        $company = trim($_POST['company'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if (!empty($name)) {
            if ($action === 'add') {
                $stmt = $pdo->prepare("INSERT INTO suppliers (business_id, name, company, email, phone, address) VALUES (:business_id, :name, :company, :email, :phone, :address)");
                $stmt->execute([':business_id' => $businessId, ':name' => $name, ':company' => $company, ':email' => $email, ':phone' => $phone, ':address' => $address]);
                setFlash('success', 'Supplier registered successfully.');
            } else {
                $id = (int)$_POST['id'];
                $stmt = $pdo->prepare("UPDATE suppliers SET name = :name, company = :company, email = :email, phone = :phone, address = :address WHERE id = :id AND business_id = :business_id");
                $stmt->execute([':name' => $name, ':company' => $company, ':email' => $email, ':phone' => $phone, ':address' => $address, ':id' => $id, ':business_id' => $businessId]);
                setFlash('success', 'Supplier updated successfully.');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM suppliers WHERE id = :id AND business_id = :business_id");
        $stmt->execute([':id' => $id, ':business_id' => $businessId]);
        setFlash('success', 'Supplier removed.');
    }

    header('Location: suppliers.php');
    exit();
}

$stmtSup = $pdo->prepare("SELECT s.*, (SELECT COUNT(*) FROM purchases WHERE supplier_id = s.id AND business_id = ?) as total_orders FROM suppliers s WHERE s.business_id = ? ORDER BY s.id DESC");
$stmtSup->execute([$businessId, $businessId]);
$suppliers = $stmtSup->fetchAll();

// KPI summaries (derived from the rows loaded above)
$supCount  = count($suppliers);
$supPOs    = array_sum(array_column($suppliers, 'total_orders'));
$supActive = count(array_filter($suppliers, function ($s) { return (int)$s['total_orders'] > 0; }));

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-violet">

<div class="page-header">
    <div>
        <h1 class="page-title">Suppliers & Vendor Management</h1>
        <p class="page-subtitle">Manage wholesale suppliers, vendor contact records, and procurement links</p>
    </div>

    <div>
        <button class="btn btn-primary" data-modal-target="addSupplierModal">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Register New Supplier
        </button>
    </div>
</div>

<!-- KPI summary -->
<div class="stats-grid">
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Registered Suppliers</div>
            <div class="stat-value"><?php echo number_format($supCount); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
        </div>
    </div>
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Purchase Orders Placed</div>
            <div class="stat-value"><?php echo number_format($supPOs); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Active Suppliers</div>
            <div class="stat-value"><?php echo number_format($supActive); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Supplier Name</th>
                    <th>Company</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Address</th>
                    <th>Orders Fulfilled</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($suppliers)): ?>
                    <tr><td colspan="7" style="text-align: center; color: var(--text-muted); padding: 30px;">No suppliers registered yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($suppliers as $s): ?>
                        <tr>
                            <td><strong><?php echo sanitize($s['name']); ?></strong></td>
                            <td><?php echo sanitize($s['company'] ?? 'N/A'); ?></td>
                            <td><?php echo sanitize($s['email'] ?? '—'); ?></td>
                            <td><?php echo sanitize($s['phone'] ?? '—'); ?></td>
                            <td><?php echo sanitize($s['address'] ?? '—'); ?></td>
                            <td><span class="badge badge-info"><?php echo $s['total_orders']; ?> POs</span></td>
                            <td style="text-align: right;">
                                <?php $viewRows = [
                                    ['Contact name', $s['name']],
                                    ['Company', $s['company'] ?? ''],
                                    ['Email', $s['email'] ?? ''],
                                    ['Phone', $s['phone'] ?? ''],
                                    ['Address', $s['address'] ?? ''],
                                    ['Orders fulfilled', ($s['total_orders'] ?? 0) . ' purchase order(s)'],
                                ]; ?>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="viewRecord('Supplier details', <?php echo htmlspecialchars(json_encode($viewRows, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>)">View</button>
                                <button class="btn btn-secondary btn-sm" onclick="editSupplier(<?php echo htmlspecialchars(json_encode($s)); ?>)">Edit</button>
                                <form action="suppliers.php" method="POST" style="display: inline;" onsubmit="return confirm('Delete supplier?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $s['id']; ?>">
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
<div class="modal-backdrop" id="addSupplierModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="supModalTitle">Register Supplier</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form action="suppliers.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="supAction" value="add">
                <input type="hidden" name="id" id="supId" value="">

                <div class="form-group">
                    <label class="form-label">Contact Name *</label>
                    <input type="text" name="name" id="supName" class="form-control" required placeholder="e.g. John Miller">
                </div>
                <div class="form-group">
                    <label class="form-label">Company Name</label>
                    <input type="text" name="company" id="supCompany" class="form-control" placeholder="e.g. TechGlobal Wholesalers">
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" id="supEmail" class="form-control" placeholder="supplier@techglobal.com">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Phone Number</label>
                        <input type="text" name="phone" id="supPhone" class="form-control" placeholder="+1 (555) 234-5678">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Office / Warehouse Address</label>
                    <textarea name="address" id="supAddress" class="form-control" placeholder="Address..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Supplier</button>
            </div>
        </form>
    </div>
</div>

<script>
function editSupplier(s) {
    document.getElementById('supModalTitle').innerText = 'Edit Supplier';
    document.getElementById('supAction').value = 'edit';
    document.getElementById('supId').value = s.id;
    document.getElementById('supName').value = s.name;
    document.getElementById('supCompany').value = s.company || '';
    document.getElementById('supEmail').value = s.email || '';
    document.getElementById('supPhone').value = s.phone || '';
    document.getElementById('supAddress').value = s.address || '';
    document.getElementById('addSupplierModal').classList.add('show');
}
</script>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
