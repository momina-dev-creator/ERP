<?php
/**
 * Dizoora ERP - Database migrations
 *
 * Shows the schema versions of this workspace and applies the pending ones.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$pdo = getDBConnection();
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: migrations.php');
        exit();
    }

    try {
        $done = platform_run_migrations($pdo);
        setFlash('success', $done
            ? count($done) . ' migration(s) applied: ' . implode(', ', $done) . '.'
            : 'The database is already up to date.');
    } catch (Throwable $e) {
        setFlash('danger', 'Migration failed: ' . $e->getMessage());
    }

    header('Location: migrations.php');
    exit();
}

$status = platform_migration_status($pdo);
$pending = 0;
foreach ($status as $row) {
    if ($row['applied_at'] === null) {
        $pending++;
    }
}

$version = $pdo->query('SELECT VERSION()')->fetchColumn();
$dbName = $pdo->query('SELECT DATABASE()')->fetchColumn();

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-violet">

<?php platform_nav('migrations'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Database Migrations</h1>
        <p class="page-subtitle">Versioned schema changes for <?php echo sanitize((string)$dbName); ?></p>
    </div>
    <div class="btn-row">
        <?php if ($pending > 0): ?>
            <form action="migrations.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <button type="submit" class="btn btn-primary">Run <?php echo $pending; ?> Pending Migration(s)</button>
            </form>
        <?php else: ?>
            <span class="badge badge-success">Database up to date</span>
        <?php endif; ?>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-violet">
        <div>
            <div class="stat-title">Schema Version</div>
            <div class="stat-value">v<?php echo count($status); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Applied</div>
            <div class="stat-value"><?php echo number_format(count($status) - $pending); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
    </div>
    <div class="stat-card <?php echo $pending > 0 ? 'c-amber' : 'c-teal'; ?>">
        <div>
            <div class="stat-title">Pending</div>
            <div class="stat-value"><?php echo number_format($pending); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
    </div>
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Database</div>
            <div class="stat-value" style="font-size:1rem;">MySQL <?php echo sanitize((string)$version); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding:0;">
    <div class="card-toolbar">
        <h3 class="card-heading">Migration List</h3>
        <span class="badge badge-info"><?php echo count($status); ?> version(s)</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Version</th>
                    <th>Change</th>
                    <th>Status</th>
                    <th>Applied at</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($status as $row): ?>
                    <tr>
                        <td><code>v<?php echo (int)$row['version']; ?></code></td>
                        <td><strong><?php echo sanitize($row['name']); ?></strong></td>
                        <td>
                            <?php echo $row['applied_at'] !== null
                                ? '<span class="badge badge-success">Applied</span>'
                                : '<span class="badge badge-warning">Pending</span>'; ?>
                        </td>
                        <td><?php echo $row['applied_at'] ? date('M d, Y H:i', strtotime($row['applied_at'])) : '—'; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card" style="margin-top:10px;">
    <p class="muted" style="margin:0;font-size:.8rem;">
        Each migration runs once and is recorded in the <code>schema_migrations</code> table. A migration is written to be safe if a column already exists, so a re-run cannot break the data.
    </p>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
