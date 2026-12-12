<?php
/**
 * Dizoora ERP - Product Units & Measurement Master
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('product');

$pdo = getDBConnection('product');
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: units.php');
        exit();
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $name = trim($_POST['name'] ?? '');
        $shortName = trim($_POST['short_name'] ?? '');
        $allowDecimal = isset($_POST['allow_decimal']) ? 1 : 0;

        if ($name === '' || $shortName === '') {
            setFlash('danger', 'Unit name and short symbol are required.');
            header('Location: units.php');
            exit();
        }

        try {
            if ($action === 'add') {
                $stmt = $pdo->prepare("INSERT INTO units (business_id, name, short_name, allow_decimal) VALUES (:business_id, :name, :short_name, :allow_decimal)");
                $stmt->execute([':business_id' => $businessId, ':name' => $name, ':short_name' => $shortName, ':allow_decimal' => $allowDecimal]);
                setFlash('success', 'Unit "' . $name . '" added successfully.');
            } else {
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare("UPDATE units SET name = :name, short_name = :short_name, allow_decimal = :allow_decimal WHERE id = :id AND business_id = :business_id");
                $stmt->execute([':name' => $name, ':short_name' => $shortName, ':allow_decimal' => $allowDecimal, ':id' => $id, ':business_id' => $businessId]);
                setFlash('success', 'Unit updated successfully.');
            }
        } catch (PDOException $e) {
            setFlash('danger', 'Could not save unit: ' . ($e->getCode() === '23000' ? 'A unit with that name already exists.' : $e->getMessage()));
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);

        $stmtBase = $pdo->prepare("SELECT COUNT(*) FROM products WHERE base_unit_id = ? AND business_id = ?");
        $stmtBase->execute([$id, $businessId]);
        $baseCount = (int)$stmtBase->fetchColumn();

        $stmtAlt = $pdo->prepare("SELECT COUNT(*) FROM product_units pu JOIN products p ON pu.product_id = p.id WHERE pu.unit_id = ? AND p.business_id = ?");
        $stmtAlt->execute([$id, $businessId]);
        $altCount = (int)$stmtAlt->fetchColumn();

        if ($baseCount > 0 || $altCount > 0) {
            setFlash('warning', 'Cannot delete this unit because it is currently assigned to ' . ($baseCount + $altCount) . ' product(s).');
        } else {
            $stmt = $pdo->prepare("DELETE FROM units WHERE id = ? AND business_id = ?");
            $stmt->execute([$id, $businessId]);
            setFlash('success', 'Unit removed.');
        }
    }

    header('Location: units.php');
    exit();
}

$stmtUnits = $pdo->prepare("
    SELECT u.*,
           (SELECT COUNT(*) FROM products p WHERE p.base_unit_id = u.id AND p.business_id = ?) AS base_usage,
           (SELECT COUNT(*) FROM product_units pu JOIN products p2 ON pu.product_id = p2.id WHERE pu.unit_id = u.id AND p2.business_id = ?) AS alt_usage
    FROM units u
    WHERE u.business_id = ?
    ORDER BY u.name ASC
");
$stmtUnits->execute([$businessId, $businessId, $businessId]);
$units = $stmtUnits->fetchAll();

// Fetch all alternative unit conversions across products
$stmtAltConv = $pdo->prepare("
    SELECT pu.id, pu.product_id, pu.unit_id, pu.conversion_factor,
           p.name AS product_name, p.sku,
           COALESCE(bu.short_name, p.unit, 'pcs') AS base_short,
           au.name AS alt_name, au.short_name AS alt_short
    FROM product_units pu
    JOIN products p ON pu.product_id = p.id
    JOIN units au ON pu.unit_id = au.id
    LEFT JOIN units bu ON p.base_unit_id = bu.id
    WHERE p.business_id = ?
    ORDER BY p.name ASC, pu.conversion_factor ASC
");
$stmtAltConv->execute([$businessId]);
$altConversions = $stmtAltConv->fetchAll();

// Group product usage per unit for the View modal
$unitUsageMap = [];
$baseProducts = $pdo->query("SELECT id, name, sku, base_unit_id FROM products WHERE base_unit_id IS NOT NULL")->fetchAll();
foreach ($baseProducts as $bp) {
    $unitUsageMap[(int)$bp['base_unit_id']][] = [
        'product_name' => $bp['name'],
        'sku' => $bp['sku'],
        'role' => 'Base Unit',
        'conversion' => '1 (Base)'
    ];
}
foreach ($altConversions as $ac) {
    $unitUsageMap[(int)$ac['unit_id']][] = [
        'product_name' => $ac['product_name'],
        'sku' => $ac['sku'],
        'role' => 'Alternative Unit',
        'conversion' => '1 ' . $ac['alt_short'] . ' = ' . (float)$ac['conversion_factor'] . ' ' . $ac['base_short']
    ];
}

// KPI summaries
$totalUnits = count($units);
$decimalUnits = 0;
$usedUnits = 0;
foreach ($units as $u) {
    if ((int)$u['allow_decimal'] === 1) $decimalUnits++;
    if (((int)$u['base_usage'] + (int)$u['alt_usage']) > 0) $usedUnits++;
}
$totalConversions = count($altConversions);

$pageTitle = 'Units Management';
include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="product_theme.css?v=<?php echo filemtime(__DIR__ . '/product_theme.css'); ?>">

<div class="dash t-teal">

<div class="page-header">
    <div>
        <h1 class="page-title">Units of Measurement</h1>
        <p class="page-subtitle">Manage global units and view alternative packaging conversions across products</p>
    </div>
    <div class="page-actions">
        <button type="button" class="btn btn-primary" onclick="openAddUnitModal()">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add New Unit
        </button>
    </div>
</div>

<?php echo displayFlash(); ?>

<!-- KPI Summary Strip -->
<div class="stats-grid">
    <div class="stat-card c-teal">
        <div>
            <div class="stat-title">Total Global Units</div>
            <div class="stat-value"><?php echo number_format($totalUnits); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 6H3"/><path d="M21 12H3"/><path d="M21 18H3"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Decimal-Enabled Units</div>
            <div class="stat-value"><?php echo number_format($decimalUnits); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
    </div>
    <div class="stat-card c-rose">
        <div>
            <div class="stat-title">Units In Use</div>
            <div class="stat-value"><?php echo number_format($usedUnits); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        </div>
    </div>
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Alternative Conversions</div>
            <div class="stat-value"><?php echo number_format($totalConversions); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>
        </div>
    </div>
</div>

<!-- Global Units Table -->
<div class="card" style="padding: 0; margin-bottom: 24px;">
    <div class="card-header" style="padding: 16px 20px; border-bottom: 1px solid var(--border-color, #e2e8f0);">
        <h3 class="card-title" style="margin: 0;">Global Unit Master</h3>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Unit Name</th>
                    <th>Short Symbol</th>
                    <th>Decimal Quantities</th>
                    <th>Used In Products</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($units)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 40px; color: var(--text-muted);">
                            No units defined yet. Click "Add New Unit" to create one.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($units as $u): ?>
                        <?php $totalUsage = (int)$u['base_usage'] + (int)$u['alt_usage']; ?>
                        <tr>
                            <td><strong><?php echo sanitize($u['name']); ?></strong></td>
                            <td><span class="badge badge-secondary"><?php echo sanitize($u['short_name']); ?></span></td>
                            <td>
                                <?php if ($u['allow_decimal']): ?>
                                    <span class="badge badge-success">Allowed</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary">Whole Numbers</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $totalUsage; ?> product(s)</td>
                            <td style="text-align: right; white-space: nowrap;">
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='openViewUnitModal(<?php echo htmlspecialchars(json_encode($u), ENT_QUOTES, "UTF-8"); ?>)'>View</button>
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='openEditUnitModal(<?php echo htmlspecialchars(json_encode($u), ENT_QUOTES, "UTF-8"); ?>)'>Edit</button>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this unit?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" <?php echo $totalUsage > 0 ? 'disabled title="Unit is in use"' : ''; ?>>Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Product Alternative Unit Conversions Table -->
<div class="card" style="padding: 0;">
    <div class="card-header" style="padding: 16px 20px; border-bottom: 1px solid var(--border-color, #e2e8f0); display:flex; justify-content:space-between; align-items:center;">
        <div>
            <h3 class="card-title" style="margin: 0;">Product Alternative Units &amp; Conversions</h3>
            <p style="font-size: 0.85rem; color: var(--text-muted); margin: 4px 0 0 0;">
                Assigned per product in <a href="products.php">Products</a> (e.g., 1 Box = 12 pcs).
            </p>
        </div>
        <a href="products.php" class="btn btn-secondary btn-sm">Manage in Products</a>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product</th>
                    <th>Alternative Unit</th>
                    <th>Conversion Rule</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($altConversions)): ?>
                    <tr>
                        <td colspan="4" style="text-align: center; padding: 32px; color: var(--text-muted);">
                            No alternative units assigned to products yet. Edit any product in <a href="products.php">Products</a> to add alternative units.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($altConversions as $ac): ?>
                        <tr>
                            <td><code><?php echo sanitize($ac['sku']); ?></code></td>
                            <td><strong><?php echo sanitize($ac['product_name']); ?></strong></td>
                            <td><?php echo sanitize($ac['alt_name']); ?> <span class="badge badge-secondary"><?php echo sanitize($ac['alt_short']); ?></span></td>
                            <td><span class="badge badge-success">1 <?php echo sanitize($ac['alt_short']); ?> = <?php echo (float)$ac['conversion_factor']; ?> <?php echo sanitize($ac['base_short']); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Unit Modal -->
<div class="modal-backdrop" id="unitModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="unitModalTitle">Add New Unit</h3>
            <button type="button" class="modal-close" data-modal-close onclick="closeUnitModal()">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="unitAction" value="add">
                <input type="hidden" name="id" id="unitId" value="">

                <div class="form-group">
                    <label class="form-label">Unit Name *</label>
                    <input type="text" name="name" id="unitName" class="form-control" placeholder="e.g., Box, Piece, Kilogram" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Short Symbol *</label>
                    <input type="text" name="short_name" id="unitShortName" class="form-control" placeholder="e.g., box, pcs, kg" required>
                </div>

                <div class="form-group" style="display:flex; align-items:center; gap:8px; margin-top: 8px;">
                    <input type="checkbox" name="allow_decimal" id="unitAllowDecimal" value="1">
                    <label for="unitAllowDecimal" style="margin:0; cursor:pointer;">Allow decimal quantities (e.g., 1.5 kg)</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close onclick="closeUnitModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Unit</button>
            </div>
        </form>
    </div>
</div>

<!-- View Unit Details Modal -->
<div class="modal-backdrop" id="viewUnitModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="viewUnitTitle">Unit Details</h3>
            <button type="button" class="modal-close" onclick="closeViewUnitModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px;">
                <div>
                    <div style="font-size:0.8rem; color:var(--text-muted);">Unit Name</div>
                    <strong id="viewUnitName"></strong>
                </div>
                <div>
                    <div style="font-size:0.8rem; color:var(--text-muted);">Short Symbol</div>
                    <strong id="viewUnitShort"></strong>
                </div>
                <div>
                    <div style="font-size:0.8rem; color:var(--text-muted);">Decimal Quantities</div>
                    <strong id="viewUnitDecimal"></strong>
                </div>
                <div>
                    <div style="font-size:0.8rem; color:var(--text-muted);">Assigned Products</div>
                    <strong id="viewUnitCount"></strong>
                </div>
            </div>
            <div id="viewUnitProducts"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeViewUnitModal()">Close</button>
        </div>
    </div>
</div>

<script>
const unitUsageMap = <?php echo json_encode($unitUsageMap); ?>;

function openAddUnitModal() {
    document.getElementById('unitModalTitle').innerText = 'Add New Unit';
    document.getElementById('unitAction').value = 'add';
    document.getElementById('unitId').value = '';
    document.getElementById('unitName').value = '';
    document.getElementById('unitShortName').value = '';
    document.getElementById('unitAllowDecimal').checked = false;
    document.getElementById('unitModal').classList.add('show');
}

function openEditUnitModal(unit) {
    document.getElementById('unitModalTitle').innerText = 'Edit Unit';
    document.getElementById('unitAction').value = 'edit';
    document.getElementById('unitId').value = unit.id;
    document.getElementById('unitName').value = unit.name;
    document.getElementById('unitShortName').value = unit.short_name;
    document.getElementById('unitAllowDecimal').checked = parseInt(unit.allow_decimal) === 1;
    document.getElementById('unitModal').classList.add('show');
}

function closeUnitModal() {
    document.getElementById('unitModal').classList.remove('show');
}

function openViewUnitModal(unit) {
    document.getElementById('viewUnitTitle').innerText = 'Unit: ' + unit.name;
    document.getElementById('viewUnitName').innerText = unit.name;
    document.getElementById('viewUnitShort').innerText = unit.short_name;
    document.getElementById('viewUnitDecimal').innerText = parseInt(unit.allow_decimal) === 1 ? 'Allowed' : 'Whole Numbers Only';

    const list = unitUsageMap[unit.id] || [];
    document.getElementById('viewUnitCount').innerText = list.length + ' product(s)';

    const container = document.getElementById('viewUnitProducts');
    if (list.length === 0) {
        container.innerHTML = '<p style="color:var(--text-muted); font-size:0.9rem;">No products are currently using this unit.</p>';
    } else {
        let html = '<table class="data-table"><thead><tr><th>SKU</th><th>Product</th><th>Role</th><th>Conversion</th></tr></thead><tbody>';
        list.forEach(item => {
            html += `<tr><td><code>${item.sku}</code></td><td>${item.product_name}</td><td>${item.role}</td><td>${item.conversion}</td></tr>`;
        });
        html += '</tbody></table>';
        container.innerHTML = html;
    }

    document.getElementById('viewUnitModal').classList.add('show');
}

function closeViewUnitModal() {
    document.getElementById('viewUnitModal').classList.remove('show');
}
</script>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
