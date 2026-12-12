<?php
/**
 * Dizoora ERP - Service Team
 *
 * The people who do the work: add, edit and retire technicians.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
svc_ensure_schema($pdo);
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security check failed. Try again.');
        header('Location: team.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $role = trim($_POST['role'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    try {
        if ($action === 'add' || $action === 'edit') {
            if ($name === '') {
                throw new RuntimeException('Enter the team member name.');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid email address.');
            }

            if ($action === 'add') {
                $pdo->prepare('INSERT INTO service_staff (business_id, name, role, email, phone, is_active) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$businessId, $name, $role !== '' ? $role : null, $email !== '' ? $email : null, $phone !== '' ? $phone : null, $isActive]);
                setFlash('success', 'Team member "' . sanitize($name) . '" added.');
            } else {
                $pdo->prepare('UPDATE service_staff SET name = ?, role = ?, email = ?, phone = ?, is_active = ? WHERE id = ? AND business_id = ?')
                    ->execute([$name, $role !== '' ? $role : null, $email !== '' ? $email : null, $phone !== '' ? $phone : null, $isActive, $id, $businessId]);
                setFlash('success', 'Team member updated.');
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM service_orders WHERE staff_id = ? AND business_id = ?');
            $stmt->execute([$id, $businessId]);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException('This person has job orders. Mark them inactive instead of deleting.');
            }
            $pdo->prepare('DELETE FROM service_staff WHERE id = ? AND business_id = ?')->execute([$id, $businessId]);
            setFlash('success', 'Team member removed.');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: team.php');
    exit();
}

$stmt = $pdo->prepare("SELECT s.*,
        (SELECT COUNT(*) FROM service_orders o WHERE o.staff_id = s.id AND o.business_id = s.business_id AND o.status IN ('Pending', 'In Progress')) AS active_jobs,
        (SELECT COUNT(*) FROM service_orders o WHERE o.staff_id = s.id AND o.business_id = s.business_id) AS total_jobs
    FROM service_staff s
    WHERE s.business_id = ?
    ORDER BY s.is_active DESC, s.name ASC");
$stmt->execute([$businessId]);
$team = $stmt->fetchAll();

$activeStaff = 0;
$assignedJobs = 0;
foreach ($team as $member) {
    if ((int)$member['is_active'] === 1) {
        $activeStaff++;
    }
    $assignedJobs += (int)$member['active_jobs'];
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="service_ui.css?v=<?php echo filemtime(__DIR__ . '/service_ui.css'); ?>">

<div class="svc-page">

<div class="page-header">
    <div>
        <h1 class="page-title">Service Team</h1>
        <p class="page-subtitle">The technicians and consultants who carry out the jobs</p>
    </div>
    <div class="page-actions">
        <a href="service_orders.php" class="btn btn-secondary">Open Service Orders</a>
        <button type="button" class="btn btn-primary" onclick="openTeamModal()">+ Add Team Member</button>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card"><div><div class="stat-title">Team Members</div><div class="stat-value"><?php echo count($team); ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">Active</div><div class="stat-value"><?php echo $activeStaff; ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">Open Jobs Assigned</div><div class="stat-value"><?php echo $assignedJobs; ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">Inactive</div><div class="stat-value"><?php echo count($team) - $activeStaff; ?></div></div></div>
</div>

<div class="card" style="padding: 10px 12px; margin-bottom: 10px;">
    <input type="text" id="tableSearchInput" class="form-control" placeholder="Search by name, role, email or phone..." style="max-width: 420px;">
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Role</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Open Jobs</th>
                    <th>Total Jobs</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($team)): ?>
                    <tr><td colspan="8">
                        <div class="empty-note">
                            No team members yet. Add the people who do the work, then assign them to job orders.<br><br>
                            <button type="button" class="btn btn-primary btn-sm" onclick="openTeamModal()">Add Team Member</button>
                        </div>
                    </td></tr>
                <?php else: ?>
                    <?php foreach ($team as $m): ?>
                        <tr>
                            <td><strong><?php echo sanitize($m['name']); ?></strong></td>
                            <td><?php echo $m['role'] !== null && $m['role'] !== '' ? sanitize($m['role']) : '<span style="color:#94A3B8;">—</span>'; ?></td>
                            <td><?php echo $m['email'] !== null && $m['email'] !== '' ? sanitize($m['email']) : '—'; ?></td>
                            <td><?php echo $m['phone'] !== null && $m['phone'] !== '' ? sanitize($m['phone']) : '—'; ?></td>
                            <td><span class="badge badge-info"><?php echo (int)$m['active_jobs']; ?></span></td>
                            <td><?php echo (int)$m['total_jobs']; ?></td>
                            <td>
                                <?php if ((int)$m['is_active'] === 1): ?>
                                    <span class="badge badge-success">Active</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <?php $viewRows = [
                                    ['Name', $m['name']],
                                    ['Role', $m['role'] ?? ''],
                                    ['Email', $m['email'] ?? ''],
                                    ['Phone', $m['phone'] ?? ''],
                                    ['Open jobs', (int)$m['active_jobs'] . ' job(s)'],
                                    ['Total jobs', (int)$m['total_jobs'] . ' job(s)'],
                                    ['Status', (int)$m['is_active'] === 1 ? 'Active' : 'Inactive'],
                                ]; ?>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="viewRecord('Team member details', <?php echo htmlspecialchars(json_encode($viewRows, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>)">View</button>
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='openEditMember(<?php echo htmlspecialchars(json_encode($m, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, "UTF-8"); ?>)'>Edit</button>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Remove this team member?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" <?php echo (int)$m['total_jobs'] > 0 ? 'disabled title="Person has jobs; mark inactive instead"' : ''; ?>>Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="teamModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="teamModalTitle">Add Team Member</h3>
            <button type="button" class="modal-close" onclick="closeTeamModal()">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="teamAction" value="add">
                <input type="hidden" name="id" id="teamId" value="">

                <div class="form-group">
                    <label class="form-label">Full Name *</label>
                    <input type="text" name="name" id="teamName" class="form-control" placeholder="e.g. Usman Tariq" required>
                </div>
                <div class="svc-grid">
                    <div class="form-group">
                        <label class="form-label">Role</label>
                        <input type="text" name="role" id="teamRole" class="form-control" placeholder="e.g. Technician">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" id="teamPhone" class="form-control" placeholder="+92 300 1234567">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" id="teamEmail" class="form-control" placeholder="name@company.com">
                </div>
                <div class="form-group" style="display:flex; align-items:center; gap:8px;">
                    <input type="checkbox" name="is_active" id="teamActive" value="1" checked>
                    <label for="teamActive" style="margin:0; cursor:pointer;">Active and can take new jobs</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeTeamModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Team Member</button>
            </div>
        </form>
    </div>
</div>

</div><!-- /.svc-page -->

<script>
function openTeamModal() {
    document.getElementById('teamModalTitle').innerText = 'Add Team Member';
    document.getElementById('teamAction').value = 'add';
    document.getElementById('teamId').value = '';
    document.getElementById('teamName').value = '';
    document.getElementById('teamRole').value = '';
    document.getElementById('teamEmail').value = '';
    document.getElementById('teamPhone').value = '';
    document.getElementById('teamActive').checked = true;
    document.getElementById('teamModal').classList.add('show');
    document.getElementById('teamName').focus();
}

function openEditMember(m) {
    document.getElementById('teamModalTitle').innerText = 'Edit Team Member';
    document.getElementById('teamAction').value = 'edit';
    document.getElementById('teamId').value = m.id;
    document.getElementById('teamName').value = m.name;
    document.getElementById('teamRole').value = m.role || '';
    document.getElementById('teamEmail').value = m.email || '';
    document.getElementById('teamPhone').value = m.phone || '';
    document.getElementById('teamActive').checked = String(m.is_active) === '1';
    document.getElementById('teamModal').classList.add('show');
}

function closeTeamModal() {
    document.getElementById('teamModal').classList.remove('show');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
