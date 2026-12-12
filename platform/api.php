<?php
/**
 * Dizoora ERP - API access
 *
 * Creates and revokes bearer tokens for the read-only JSON API.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$csrfToken = generateCSRFToken();

platform_ensure_tables($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: api.php');
        exit();
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $token = platform_token_create($pdo, $businessId, (string)($_POST['name'] ?? ''));
        setFlash('success', 'New token created. Copy it now, it is shown only once: ' . $token);
    } elseif ($action === 'revoke') {
        $pdo->prepare('DELETE FROM platform_api_tokens WHERE id = ? AND business_id = ?')
            ->execute([(int)($_POST['token_id'] ?? 0), $businessId]);
        setFlash('success', 'Token revoked.');
    }

    header('Location: api.php');
    exit();
}

$stmt = $pdo->prepare('SELECT * FROM platform_api_tokens WHERE business_id = ? ORDER BY id DESC');
$stmt->execute([$businessId]);
$tokens = $stmt->fetchAll();

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$folder = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$endpoint = $scheme . '://' . $host . $folder . '/platform/api_endpoint.php';

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-violet">

<?php platform_nav('api'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">API Access</h1>
        <p class="page-subtitle">Read-only JSON access for your website, app or partner</p>
    </div>
</div>

<div class="doc-layout">
    <div class="card">
        <h3 class="card-heading" style="margin-bottom:10px;">Create Token</h3>
        <form action="api.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
            <input type="hidden" name="action" value="create">

            <div class="form-group">
                <label class="form-label">Token name *</label>
                <input type="text" name="name" class="form-control" placeholder="Website, mobile app, partner" required>
            </div>

            <button type="submit" class="btn btn-primary">Create Token</button>
        </form>

        <div class="muted" style="font-size:.78rem;margin-top:10px;">
            The token is shown one time only. Store it in the other system, not in this page.
        </div>
    </div>

    <div class="doc-side">
        <div class="card">
            <h3 class="card-heading">Endpoint</h3>
            <div class="sum-list">
                <div class="sum-row"><span>Base URL</span><span style="font-size:.75rem;word-break:break-all;"><?php echo sanitize($endpoint); ?></span></div>
                <div class="sum-row"><span>Header</span><span style="font-size:.75rem;">Authorization: Bearer TOKEN</span></div>
                <div class="sum-row"><span>Format</span><span>JSON</span></div>
            </div>
        </div>
    </div>
</div>

<div class="card" style="padding:0;margin-top:10px;">
    <div class="card-toolbar">
        <h3 class="card-heading">Active Tokens</h3>
        <span class="badge badge-info"><?php echo count($tokens); ?> token(s)</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Token</th>
                    <th>Created</th>
                    <th>Last used</th>
                    <th style="text-align:right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($tokens)): ?>
                    <tr><td colspan="5">No token yet. Create one to call the API.</td></tr>
                <?php else: ?>
                    <?php foreach ($tokens as $token): ?>
                        <tr>
                            <td><strong><?php echo sanitize($token['name']); ?></strong></td>
                            <td><code><?php echo sanitize($token['token_prefix']); ?>…</code></td>
                            <td><?php echo date('M d, Y', strtotime($token['created_at'])); ?></td>
                            <td><?php echo $token['last_used_at'] ? date('M d, Y H:i', strtotime($token['last_used_at'])) : 'Never'; ?></td>
                            <td style="text-align:right;">
                                <form action="api.php" method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="revoke">
                                    <input type="hidden" name="token_id" value="<?php echo (int)$token['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Revoke</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card" style="margin-top:10px;">
    <h3 class="card-heading">Example Calls</h3>
    <div class="muted" style="font-size:.8rem;margin-top:8px;line-height:1.7;">
        <div>Products: <code><?php echo sanitize($endpoint); ?>?resource=products</code></div>
        <div>Stock: <code>...?resource=stock</code> · Sales: <code>...?resource=sales</code> · Purchases: <code>...?resource=purchases</code></div>
        <div>Customers: <code>...?resource=customers</code> · Summary: <code>...?resource=summary</code></div>
        <div>Command line: <code>curl -H "Authorization: Bearer TOKEN" "<?php echo sanitize($endpoint); ?>?resource=products"</code></div>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
