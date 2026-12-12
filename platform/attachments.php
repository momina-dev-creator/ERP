<?php
/**
 * Dizoora ERP - Attachments
 *
 * Files that belong to a sales invoice: signed copies, delivery notes,
 * pictures. Files stay on this computer in uploads/platform.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';
$product = $businessType === 'product';
$csrfToken = generateCSRFToken();
platform_ensure_tables($pdo);

$settings = platform_settings_get($pdo, $businessId);
$allowed = array_values(array_filter(array_map('trim', explode(',', strtolower((string)$settings['allowed_extensions'])))));
$maxBytes = max(1, (int)$settings['max_upload_mb']) * 1024 * 1024;

$docId = (int)($_GET['doc_id'] ?? $_POST['doc_id'] ?? 0);
$docType = 'sale';

// Download a stored file (login and same business only).
if (($_GET['download'] ?? '') !== '') {
    $stmt = $pdo->prepare('SELECT * FROM platform_attachments WHERE id = ? AND business_id = ? LIMIT 1');
    $stmt->execute([(int)$_GET['download'], $businessId]);
    $file = $stmt->fetch();
    $path = $file ? platform_upload_dir() . '/' . $file['stored_name'] : '';
    if (!$file || !is_file($path)) {
        setFlash('danger', 'The file is not on this computer any more.');
        header('Location: attachments.php?doc_id=' . $docId);
        exit();
    }
    header('Content-Type: ' . ($file['mime'] ?: 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $file['original_name']) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: attachments.php');
        exit();
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'upload') {
            if (!$product) {
                throw new RuntimeException('Invoice attachments belong to the product workspace.');
            }
            if ($docId <= 0) {
                throw new RuntimeException('Choose an invoice first.');
            }
            $stmt = $pdo->prepare('SELECT id FROM sales WHERE id = ? AND business_id = ? LIMIT 1');
            $stmt->execute([$docId, $businessId]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException('Invoice not found in this business.');
            }
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Choose a file to upload.');
            }

            $file = $_FILES['file'];
            if ((int)$file['size'] > $maxBytes) {
                throw new RuntimeException('The file is larger than ' . (int)$settings['max_upload_mb'] . ' MB.');
            }

            $original = basename((string)$file['name']);
            $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed, true)) {
                throw new RuntimeException('This file type is not allowed. Allowed: ' . implode(', ', $allowed) . '.');
            }
            $mime = mime_content_type($file['tmp_name']) ?: 'application/octet-stream';
            $stored = bin2hex(random_bytes(12)) . '.' . $ext;
            $path = platform_upload_dir() . '/' . $stored;

            if (!move_uploaded_file($file['tmp_name'], $path)) {
                throw new RuntimeException('The file could not be saved.');
            }

            $pdo->prepare('INSERT INTO platform_attachments (business_id, doc_type, doc_id, original_name, stored_name, mime, size)
                VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$businessId, $docType, $docId, $original, $stored, $mime, (int)$file['size']]);
            setFlash('success', 'Attachment uploaded.');
        } elseif ($action === 'delete') {
            $id = (int)($_POST['attachment_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM platform_attachments WHERE id = ? AND business_id = ? LIMIT 1');
            $stmt->execute([$id, $businessId]);
            $file = $stmt->fetch();
            if ($file) {
                @unlink(platform_upload_dir() . '/' . $file['stored_name']);
                $pdo->prepare('DELETE FROM platform_attachments WHERE id = ? AND business_id = ?')->execute([$id, $businessId]);
                setFlash('success', 'Attachment deleted.');
            }
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: attachments.php?doc_id=' . $docId);
    exit();
}

$invoices = [];
if ($product) {
    $stmt = $pdo->prepare("SELECT s.id, s.invoice_no, s.sale_date, s.total_amount, c.name AS customer_name
        FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
        WHERE s.business_id = ? ORDER BY s.sale_date DESC, s.id DESC LIMIT 100");
    $stmt->execute([$businessId]);
    $invoices = $stmt->fetchAll();
}

$files = [];
if ($product && $docId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM platform_attachments WHERE business_id = ? AND doc_type = ? AND doc_id = ? ORDER BY id DESC');
    $stmt->execute([$businessId, $docType, $docId]);
    $files = $stmt->fetchAll();
}

$stmt = $pdo->prepare('SELECT a.*, s.invoice_no FROM platform_attachments a
    LEFT JOIN sales s ON a.doc_type = "sale" AND s.id = a.doc_id
    WHERE a.business_id = ? ORDER BY a.id DESC LIMIT 20');
$stmt->execute([$businessId]);
$recent = $stmt->fetchAll();

$selected = null;
foreach ($invoices as $inv) {
    if ((int)$inv['id'] === $docId) {
        $selected = $inv;
        break;
    }
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-teal">

<?php platform_nav('attachments'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Attachments</h1>
        <p class="page-subtitle">Signed invoices, delivery notes and pictures, kept with the document</p>
    </div>
</div>

<?php if (!$product): ?>
    <div class="card"><p class="muted" style="margin:0;">Attachments are linked to sales invoices, so this page is for the product workspace.</p></div>
<?php else: ?>
    <div class="doc-layout">
        <div class="card" style="padding:0;">
            <div class="card-toolbar">
                <h3 class="card-heading">Files <?php echo $selected ? 'on ' . sanitize($selected['invoice_no']) : ''; ?></h3>
                <span class="badge badge-info"><?php echo count($files); ?> file(s)</span>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>File</th>
                            <th>Type</th>
                            <th class="num">Size</th>
                            <th>Added</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$selected): ?>
                            <tr><td colspan="5">Choose an invoice to see its files.</td></tr>
                        <?php elseif (empty($files)): ?>
                            <tr><td colspan="5">No file on this invoice yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($files as $file): ?>
                                <tr>
                                    <td><strong><?php echo sanitize($file['original_name']); ?></strong></td>
                                    <td><?php echo sanitize(strtoupper(pathinfo($file['original_name'], PATHINFO_EXTENSION))); ?></td>
                                    <td class="num"><?php echo platform_size((int)$file['size']); ?></td>
                                    <td><?php echo date('M d, Y H:i', strtotime($file['created_at'])); ?></td>
                                    <td style="text-align:right;">
                                        <div class="btn-row" style="justify-content:flex-end;">
                                            <a href="attachments.php?download=<?php echo (int)$file['id']; ?>&doc_id=<?php echo $docId; ?>" class="btn btn-secondary btn-sm">Download</a>
                                            <form action="attachments.php" method="POST" style="display:inline;">
                                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="attachment_id" value="<?php echo (int)$file['id']; ?>">
                                                <input type="hidden" name="doc_id" value="<?php echo $docId; ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="doc-side">
            <div class="card">
                <h3 class="card-heading">Choose Invoice</h3>
                <form action="attachments.php" method="GET" style="margin-top:8px;">
                    <div class="form-group">
                        <label class="form-label">Invoice</label>
                        <select name="doc_id" class="form-control" onchange="this.form.submit()">
                            <option value="">Select invoice</option>
                            <?php foreach ($invoices as $inv): ?>
                                <option value="<?php echo (int)$inv['id']; ?>" <?php echo (int)$inv['id'] === $docId ? 'selected' : ''; ?>>
                                    <?php echo sanitize($inv['invoice_no'] . ' — ' . ($inv['customer_name'] ?? 'Walk-in Client')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>

            <div class="card">
                <h3 class="card-heading">Upload File</h3>
                <?php if ($docId > 0): ?>
                    <form action="attachments.php" method="POST" enctype="multipart/form-data" style="margin-top:8px;">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                        <input type="hidden" name="action" value="upload">
                        <input type="hidden" name="doc_id" value="<?php echo $docId; ?>">
                        <div class="form-group">
                            <label class="form-label">File</label>
                            <input type="file" name="file" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary" style="width:100%;">Upload</button>
                    </form>
                    <div class="muted" style="font-size:.75rem;margin-top:6px;">
                        Allowed: <?php echo sanitize(implode(', ', $allowed)); ?>. Max <?php echo (int)$settings['max_upload_mb']; ?> MB.
                    </div>
                <?php else: ?>
                    <p class="muted" style="font-size:.8rem;margin:8px 0 0;">Choose an invoice first.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card" style="padding:0;margin-top:10px;">
        <div class="card-toolbar">
            <h3 class="card-heading">Recent Uploads</h3>
            <span class="badge badge-info">Latest 20</span>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>File</th>
                        <th>Invoice</th>
                        <th class="num">Size</th>
                        <th>Added</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent)): ?>
                        <tr><td colspan="4">No file uploaded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recent as $file): ?>
                            <tr>
                                <td><strong><?php echo sanitize($file['original_name']); ?></strong></td>
                                <td><?php echo sanitize($file['invoice_no'] ?? '—'); ?></td>
                                <td class="num"><?php echo platform_size((int)$file['size']); ?></td>
                                <td><?php echo date('M d, Y H:i', strtotime($file['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
