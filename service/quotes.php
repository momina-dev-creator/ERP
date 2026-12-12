<?php
/**
 * Dizoora ERP - Service Quotes
 *
 * Price the work before it starts. An accepted quote becomes a job order.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
svc_ensure_schema($pdo);
$csrfToken = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security check failed. Try again.');
        header('Location: quotes.php');
        exit();
    }
    $id = (int)($_POST['id'] ?? 0);
    try {
        $stmt = $pdo->prepare('SELECT * FROM service_quotes WHERE id = ? AND business_id = ?');
        $stmt->execute([$id, $businessId]);
        $quote = $stmt->fetch();
        if (!$quote) {
            throw new RuntimeException('Quote not found.');
        }
        if (!in_array($quote['status'], ['Draft', 'Declined'], true)) {
            throw new RuntimeException('Only draft or declined quotes can be deleted.');
        }
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM service_quote_items WHERE quote_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM service_quotes WHERE id = ? AND business_id = ?')->execute([$id, $businessId]);
        $pdo->commit();
        setFlash('success', 'Quote deleted.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }
    header('Location: quotes.php');
    exit();
}

$stmt = $pdo->prepare("SELECT q.*, c.name AS customer_name,
        (SELECT COUNT(*) FROM service_quote_items qi WHERE qi.quote_id = q.id) AS item_count
    FROM service_quotes q JOIN customers c ON c.id = q.customer_id
    WHERE q.business_id = ? ORDER BY q.id DESC");
$stmt->execute([$businessId]);
$quotes = $stmt->fetchAll();

$openCount = 0;
$acceptedCount = 0;
$convertedCount = 0;
$pipeline = 0.0;
$today = date('Y-m-d');
foreach ($quotes as $q) {
    if (in_array($q['status'], ['Draft', 'Sent'], true)) {
        $openCount++;
        $pipeline += (float)$q['total_amount'];
    }
    if ($q['status'] === 'Accepted') {
        $acceptedCount++;
        $pipeline += (float)$q['total_amount'];
    }
    if ($q['status'] === 'Converted') {
        $convertedCount++;
    }
}

function quote_status_badge(array $q): string
{
    if (in_array($q['status'], ['Draft', 'Sent'], true) && !empty($q['valid_until']) && $q['valid_until'] < date('Y-m-d')) {
        return '<span class="badge badge-warning">Expired</span>';
    }
    $map = [
        'Draft' => 'badge-secondary',
        'Sent' => 'badge-info',
        'Accepted' => 'badge-success',
        'Declined' => 'badge-danger',
        'Converted' => 'badge-primary',
    ];
    $class = $map[$q['status']] ?? 'badge-secondary';
    return '<span class="badge ' . $class . '">' . sanitize($q['status']) . '</span>';
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="service_ui.css?v=<?php echo filemtime(__DIR__ . '/service_ui.css'); ?>">

<div class="svc-page">

<div class="page-header">
    <div>
        <h1 class="page-title">Quotes & Estimates</h1>
        <p class="page-subtitle">Send a price, win the work, then turn it into a job order</p>
    </div>
    <div class="page-actions">
        <a href="service_orders.php" class="btn btn-secondary">Service Orders</a>
        <a href="quote_create.php" class="btn btn-primary">+ New Quote</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card"><div><div class="stat-title">Total Quotes</div><div class="stat-value"><?php echo count($quotes); ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">Open</div><div class="stat-value"><?php echo $openCount; ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">Accepted, Not Converted</div><div class="stat-value"><?php echo $acceptedCount; ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">Pipeline Value</div><div class="stat-value" style="font-size:1.05rem;"><?php echo formatCurrency($pipeline); ?></div></div></div>
</div>

<div class="card" style="padding: 10px 12px; margin-bottom: 10px;">
    <input type="text" id="tableSearchInput" class="form-control" placeholder="Search by quote number, client or status..." style="max-width: 420px;">
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Quote #</th>
                    <th>Client</th>
                    <th>Quote Date</th>
                    <th>Valid Until</th>
                    <th>Items</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($quotes)): ?>
                    <tr><td colspan="8">
                        <div class="empty-note">
                            No quotes yet. Send your first price to a client.<br><br>
                            <a href="quote_create.php" class="btn btn-primary btn-sm">Create Quote</a>
                        </div>
                    </td></tr>
                <?php else: ?>
                    <?php foreach ($quotes as $q): ?>
                        <tr>
                            <td><a href="quote_view.php?id=<?php echo (int)$q['id']; ?>" style="text-decoration:none;"><code><?php echo sanitize($q['quote_no']); ?></code></a></td>
                            <td><strong><?php echo sanitize($q['customer_name']); ?></strong></td>
                            <td><?php echo date('M d, Y', strtotime($q['quote_date'])); ?></td>
                            <td><?php echo !empty($q['valid_until']) ? date('M d, Y', strtotime($q['valid_until'])) : '—'; ?></td>
                            <td><span class="badge badge-info"><?php echo (int)$q['item_count']; ?></span></td>
                            <td><strong><?php echo formatCurrency($q['total_amount']); ?></strong></td>
                            <td><?php echo quote_status_badge($q); ?></td>
                            <td style="text-align: right; white-space: nowrap;">
                                <a href="quote_view.php?id=<?php echo (int)$q['id']; ?>" class="btn btn-secondary btn-sm">Open</a>
                                <a href="quote_print.php?id=<?php echo (int)$q['id']; ?>" target="_blank" class="btn btn-secondary btn-sm">Print</a>
                                <?php if (in_array($q['status'], ['Draft', 'Declined'], true)): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this quote?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo (int)$q['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</div><!-- /.svc-page -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
