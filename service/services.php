<?php
/**
 * Dizoora ERP - Services Catalog Management
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: services.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'add' || $action === 'edit') {
        $name = trim($_POST['name'] ?? '');
        $categoryId = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
        $description = trim($_POST['description'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $durationMins = (int)($_POST['duration_mins'] ?? 60);

        // A category from another business is never accepted.
        if ($categoryId !== null) {
            $stmtCat = $pdo->prepare("SELECT COUNT(*) FROM service_categories WHERE id = ? AND business_id = ?");
            $stmtCat->execute([$categoryId, $businessId]);
            if ((int)$stmtCat->fetchColumn() !== 1) {
                $categoryId = null;
            }
        }

        if (!empty($name) && $price >= 0) {
            try {
                if ($action === 'add') {
                    $stmt = $pdo->prepare("INSERT INTO services (business_id, category_id, name, description, price, duration_mins) VALUES (:bid, :cat, :name, :desc, :price, :duration)");
                    $stmt->execute([':bid' => $businessId, ':cat' => $categoryId, ':name' => $name, ':desc' => $description, ':price' => $price, ':duration' => $durationMins]);
                    setFlash('success', 'Service "' . sanitize($name) . '" added to catalog.');
                } else {
                    $id = (int)$_POST['id'];
                    $stmt = $pdo->prepare("UPDATE services SET category_id = :cat, name = :name, description = :desc, price = :price, duration_mins = :duration WHERE id = :id AND business_id = :bid");
                    $stmt->execute([':cat' => $categoryId, ':name' => $name, ':desc' => $description, ':price' => $price, ':duration' => $durationMins, ':id' => $id, ':bid' => $businessId]);
                    setFlash('success', 'Service updated successfully.');
                }
            } catch (PDOException $e) {
                setFlash('danger', 'Error saving service: ' . $e->getMessage());
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM services WHERE id = :id AND business_id = :bid");
            $stmt->execute([':id' => $id, ':bid' => $businessId]);
            setFlash('success', 'Service removed from catalog.');
        } catch (PDOException $e) {
            setFlash('danger', 'Cannot delete service referenced in existing job orders.');
        }
    }

    header('Location: services.php');
    exit();
}

$stmt = $pdo->prepare("SELECT * FROM service_categories WHERE business_id = ? ORDER BY name ASC");
$stmt->execute([$businessId]);
$categories = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT s.*, c.name as category_name FROM services s LEFT JOIN service_categories c ON s.category_id = c.id AND c.business_id = s.business_id WHERE s.business_id = ? ORDER BY s.id DESC");
$stmt->execute([$businessId]);
$services = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<!-- Dizoora service theme (embedded) -->
<style>
:root {
    --sv-navy: #0F172A;
    --sv-navy2: #1E293B;
    --sv-cyan: #0EA5E9;
    --sv-teal: #14B8A6;
    --sv-line: #E2E8F0;
    --sv-muted: #64748B;
    --sv-tint: #F0F9FF;
}

/* Page header */
.page-header {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    margin: 0 0 10px 0 !important; padding: 10px 14px !important;
    background: #fff; border: 1px solid var(--sv-line);
    border-left: 4px solid var(--sv-teal); border-radius: 8px;
    box-shadow: 0 1px 3px rgba(15,23,42,.06);
}
.page-title {
    margin: 0 !important; font-size: 1.2rem !important; font-weight: 800 !important;
    line-height: 1.2; color: var(--sv-navy) !important; letter-spacing: .1px;
}
.page-subtitle { margin: 2px 0 0 0 !important; font-size: .78rem !important; color: var(--sv-muted) !important; }

/* Cards */
.card { border: 1px solid var(--sv-line); border-radius: 8px; box-shadow: 0 1px 3px rgba(15,23,42,.06); }
.card[style*="padding: 0"] { overflow: hidden; }
.table-responsive { overflow-x: auto; }

/* Tables */
.data-table { width: 100%; border-collapse: separate; border-spacing: 0; }
.data-table thead th {
    background: linear-gradient(180deg, var(--sv-navy2) 0%, var(--sv-navy) 100%) !important;
    color: #fff !important; font-size: .7rem !important; font-weight: 700 !important;
    text-transform: uppercase; letter-spacing: .6px; padding: 9px 12px !important;
    white-space: nowrap; border-bottom: 3px solid var(--sv-cyan) !important;
}
.data-table tbody td {
    padding: 7px 12px !important; font-size: .84rem; line-height: 1.3; vertical-align: middle;
    border-bottom: 1px solid #EEF2F7; white-space: nowrap;
    max-width: 280px; overflow: hidden; text-overflow: ellipsis;
}
.data-table tbody td[style*="text-align: right"] { max-width: none; overflow: visible; }
.data-table tbody tr:nth-child(even) { background: #F8FAFC; }
.data-table tbody tr:hover { background: var(--sv-tint); }
.data-table code {
    background: #E0F2FE; color: #0369A1; padding: 2px 6px; border-radius: 4px;
    font-size: .76rem; font-weight: 700; white-space: nowrap;
}

/* Badges */
.badge { padding: 2px 8px !important; font-size: .7rem !important; font-weight: 700; border-radius: 999px; }

/* Buttons (colors left to the app theme) */
.btn { padding: 7px 14px; font-size: .82rem; font-weight: 600; border-radius: 6px; line-height: 1.2; transition: transform .12s, filter .12s; }
.btn:hover { transform: translateY(-1px); filter: brightness(1.05); }
.btn svg { width: 16px; height: 16px; }
.btn-sm { padding: 4px 10px !important; font-size: .74rem !important; }
.btn-lg { padding: 9px 18px !important; font-size: .88rem !important; }

/* KPI cards (reports) */
.stats-grid { gap: 10px !important; margin-bottom: 0 !important; }
.stat-card { padding: 10px 14px !important; border-top: 3px solid var(--sv-cyan); }
.stat-title { font-size: .68rem !important; font-weight: 700; letter-spacing: .6px; }
.stat-value { font-size: 1.35rem !important; margin-top: 2px; }
div[style*="padding: 16px; background: #0F172A"] { padding: 10px 14px !important; }
div[style*="font-size: 1.8rem"] { font-size: 1.4rem !important; }
div[style*="flex-direction: column; gap: 16px"] { gap: 10px !important; }
.card > h3 {
    font-size: .85rem !important; margin: 0 0 10px 0 !important; padding-left: 8px;
    text-transform: uppercase; letter-spacing: .5px; color: var(--sv-navy);
    border-left: 3px solid var(--sv-teal);
}
.card > div[style*="padding: 20px; border-bottom"] {
    padding: 9px 14px !important; background: #F8FAFC; border-bottom: 1px solid var(--sv-line) !important;
}
.card > div[style*="padding: 20px; border-bottom"] h3 {
    font-size: .85rem !important; margin: 0 !important; padding-left: 8px;
    text-transform: uppercase; letter-spacing: .5px; color: var(--sv-navy);
    border-left: 3px solid var(--sv-teal);
}

/* Forms and modals */
.form-group { margin-bottom: 10px !important; }
.form-label { font-size: .72rem !important; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: #334155 !important; margin-bottom: 3px !important; }
.form-control { padding: 7px 10px !important; font-size: .85rem !important; border-radius: 6px; }
.form-control:focus { border-color: var(--sv-teal) !important; box-shadow: 0 0 0 2px rgba(20,184,166,.18) !important; outline: 0; }
input[readonly].form-control { background: #F1F5F9 !important; }
textarea.form-control { min-height: 60px; }
.modal-header {
    padding: 10px 16px !important; background: linear-gradient(90deg, var(--sv-navy2), var(--sv-navy));
    border-bottom: 3px solid var(--sv-cyan) !important;
}
.modal-title { margin: 0; font-size: 1rem !important; font-weight: 700; color: #fff !important; }
.modal-close { color: #fff !important; }
.modal-body { padding: 14px 16px !important; }
.modal-footer { padding: 10px 16px !important; gap: 8px; border-top: 1px solid var(--sv-line); }
.form-grid-2, .form-grid-3 { gap: 12px !important; margin-bottom: 10px !important; }

/* New job order screen */
.service-item-row {
    margin-bottom: 8px !important; gap: 8px !important; padding: 8px 10px;
    background: #F8FAFC; border: 1px solid var(--sv-line); border-radius: 6px;
}
.card > form > h3 {
    font-size: .78rem !important; margin: 0 0 10px 0 !important; padding: 6px 10px !important;
    text-transform: uppercase; letter-spacing: .6px; color: #fff;
    background: linear-gradient(90deg, var(--sv-navy2), var(--sv-navy));
    border-left: 3px solid var(--sv-cyan) !important; border-bottom: 0 !important; border-radius: 4px;
}

/* ===== Polish pass: badges ===== */
.badge {
    display: inline-flex !important; align-items: center; gap: 5px;
    padding: 3px 10px !important; font-size: .68rem !important; font-weight: 700 !important;
    letter-spacing: .3px; line-height: 1.2; border-radius: 999px !important;
    background: #F1F5F9; color: #475569; border: 1px solid #E2E8F0;
}
.badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; flex: none; }
.badge-success   { background: #DCFCE7 !important; color: #15803D !important; border-color: #BBF7D0 !important; }
.badge-danger    { background: #FEE2E2 !important; color: #B91C1C !important; border-color: #FECACA !important; }
.badge-warning   { background: #FEF3C7 !important; color: #B45309 !important; border-color: #FDE68A !important; }
.badge-info      { background: #E0F2FE !important; color: #0369A1 !important; border-color: #BAE6FD !important; }
.badge-primary   { background: #DBEAFE !important; color: #1D4ED8 !important; border-color: #BFDBFE !important; }
.badge-secondary { background: #EDE9FE !important; color: #6D28D9 !important; border-color: #DDD6FE !important; }

/* ===== Buttons: soft secondary / danger ===== */
.btn-secondary { background: #fff !important; color: #0F766E !important; border: 1px solid #99F6E4 !important; }
.btn-secondary:hover { background: #F0FDFA !important; border-color: var(--sv-teal) !important; }
.btn-danger { background: #FEF2F2 !important; color: #B91C1C !important; border: 1px solid #FECACA !important; }
.btn-danger:hover { background: #FEE2E2 !important; border-color: #F87171 !important; }
.btn-primary { box-shadow: 0 2px 8px rgba(14,165,233,.28); }

/* ===== Header and rows ===== */
.page-header { background: linear-gradient(90deg, #F0FDFA 0%, #FFFFFF 45%); }
.data-table tbody tr { transition: background .12s; }
.data-table tbody tr:hover td:first-child { box-shadow: inset 3px 0 0 var(--sv-teal); }
.data-table td[colspan] {
    white-space: normal; max-width: none; text-align: center !important;
    color: var(--sv-muted) !important; font-style: italic; padding: 16px 12px !important;
}
.data-table select.form-control {
    background-color: #fff; border: 1px solid #CBD5E1; font-weight: 600; color: var(--sv-navy);
    cursor: pointer; min-width: 112px; transition: border-color .12s;
}
.data-table select.form-control:hover { border-color: var(--sv-teal); }
.table-responsive::-webkit-scrollbar { height: 8px; }
.table-responsive::-webkit-scrollbar-thumb { background: #CBD5E1; border-radius: 8px; }
.table-responsive::-webkit-scrollbar-track { background: #F1F5F9; }

/* ===== KPI cards (reports + expenses) ===== */
.stat-card { transition: transform .15s, box-shadow .15s; }
.stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 18px rgba(15,23,42,.10); }
.stat-card:nth-child(1) { border-top-color: var(--sv-cyan); }
.stat-card:nth-child(2) { border-top-color: var(--sv-teal); }
.stat-card:nth-child(3) { border-top-color: #EF4444; }
.stat-card:nth-child(4) { border-top-color: #22C55E; }
.card[style*="margin-bottom: 12px; padding: 10px 14px"] { border-left: 4px solid #EF4444; }

/* ===== Modals ===== */
.modal-box { border-radius: 12px; overflow: hidden; box-shadow: 0 20px 50px rgba(15,23,42,.35); }
.modal-backdrop { backdrop-filter: blur(2px); }
.modal-backdrop.show .modal-box { animation: svPop .18s ease-out; }
.modal-close { opacity: .8; transition: opacity .12s, transform .12s; }
.modal-close:hover { opacity: 1; transform: scale(1.1); }

/* ===== Subtle entrance ===== */
.page-header, .card, .stats-grid { animation: svFade .25s ease-out both; }
@keyframes svFade { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }
@keyframes svPop  { from { opacity: 0; transform: scale(.97); } to { opacity: 1; transform: none; } }
</style>


<div class="page-header">
    <div>
        <h1 class="page-title">Service Catalog</h1>
        <p class="page-subtitle">Configure professional services, billing rates, service categories and duration specs</p>
    </div>

    <div>
        <button class="btn btn-primary" data-modal-target="addServiceModal">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add New Service
        </button>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Service Name</th>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Est. Duration</th>
                    <th>Standard Price Rate</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($services)): ?>
                    <tr><td colspan="6" style="text-align: center; color: var(--text-muted); padding: 30px;">No services in catalog. Create your first service entry.</td></tr>
                <?php else: ?>
                    <?php foreach ($services as $s): ?>
                        <tr>
                            <td><strong><?php echo sanitize($s['name']); ?></strong></td>
                            <td><span class="badge badge-secondary"><?php echo sanitize($s['category_name'] ?? 'General Service'); ?></span></td>
                            <td><?php echo sanitize($s['description'] ?? '—'); ?></td>
                            <td><?php echo $s['duration_mins'] . ' mins'; ?></td>
                            <td><strong style="color: var(--gold-light);"><?php echo formatCurrency($s['price']); ?></strong></td>
                            <td style="text-align: right;">
                                <?php $viewRows = [
                                    ['Service name', $s['name']],
                                    ['Category', $s['category_name'] ?? 'General Service'],
                                    ['Standard price', formatCurrency($s['price'])],
                                    ['Estimated duration', $s['duration_mins'] . ' minutes'],
                                    ['Description', $s['description'] ?? ''],
                                ]; ?>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="viewRecord('Service details', <?php echo htmlspecialchars(json_encode($viewRows, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>)">View</button>
                                <button class="btn btn-secondary btn-sm" onclick="editService(<?php echo htmlspecialchars(json_encode($s)); ?>)">Edit</button>
                                <form action="services.php" method="POST" style="display: inline;" onsubmit="return confirm('Delete service?');">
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
<div class="modal-backdrop" id="addServiceModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="srvModalTitle">Add Service</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form action="services.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="srvAction" value="add">
                <input type="hidden" name="id" id="srvId" value="">

                <div class="form-group">
                    <label class="form-label">Service Title *</label>
                    <input type="text" name="name" id="srvName" class="form-control" required placeholder="e.g. Enterprise Security Audit">
                </div>

                <div class="form-group">
                    <label class="form-label">Category</label>
                    <select name="category_id" id="srvCategory" class="form-control">
                        <option value="">Select Category</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?php echo $c['id']; ?>"><?php echo sanitize($c['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label">Standard Price Rate (PKR) *</label>
                        <input type="number" step="0.01" name="price" id="srvPrice" class="form-control" value="150.00" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Estimated Duration (Minutes)</label>
                        <input type="number" name="duration_mins" id="srvDuration" class="form-control" value="60">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Description / Scope of Work</label>
                    <textarea name="description" id="srvDescription" class="form-control" placeholder="Detailed service description..."></textarea>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Service</button>
            </div>
        </form>
    </div>
</div>

<script>
function editService(s) {
    document.getElementById('srvModalTitle').innerText = 'Edit Service';
    document.getElementById('srvAction').value = 'edit';
    document.getElementById('srvId').value = s.id;
    document.getElementById('srvName').value = s.name;
    document.getElementById('srvCategory').value = s.category_id || '';
    document.getElementById('srvPrice').value = s.price;
    document.getElementById('srvDuration').value = s.duration_mins;
    document.getElementById('srvDescription').value = s.description || '';
    document.getElementById('addServiceModal').classList.add('show');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
