<?php
/**
 * Dizoora ERP - Email and payment settings
 *
 * Templates for the invoice email and the online payment link, plus the
 * rules for invoice attachments. No provider is connected yet.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';
$csrfToken = generateCSRFToken();
platform_ensure_tables($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'CSRF verification failed.');
        header('Location: integrations.php');
        exit();
    }

    $settings = [
        'email_subject' => trim((string)($_POST['email_subject'] ?? '')),
        'email_body' => trim((string)($_POST['email_body'] ?? '')),
        'payment_provider' => trim((string)($_POST['payment_provider'] ?? '')),
        'payment_link' => trim((string)($_POST['payment_link'] ?? '')),
        'allowed_extensions' => trim((string)($_POST['allowed_extensions'] ?? 'pdf,png,jpg,jpeg')),
        'max_upload_mb' => (string)max(1, min(20, (int)($_POST['max_upload_mb'] ?? 5))),
    ];
    platform_settings_save($pdo, $businessId, $settings);
    setFlash('success', 'Platform settings saved.');
    header('Location: integrations.php');
    exit();
}

$settings = platform_settings_get($pdo, $businessId);

$invoices = [];
if ($businessType === 'product') {
    $stmt = $pdo->prepare("SELECT s.id, s.invoice_no, s.sale_date, s.total_amount, s.paid_amount, c.name AS customer_name, c.email
        FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
        WHERE s.business_id = ? ORDER BY s.sale_date DESC, s.id DESC LIMIT 20");
    $stmt->execute([$businessId]);
    $invoices = $stmt->fetchAll();
}

$previewId = (int)($_GET['invoice_id'] ?? ($invoices[0]['id'] ?? 0));
$preview = null;
foreach ($invoices as $inv) {
    if ((int)$inv['id'] === $previewId) {
        $preview = $inv;
        break;
    }
}

$fill = static function (string $template, ?array $invoice, string $businessName): string {
    if (!$invoice) {
        return $template;
    }
    return str_replace(
        ['{invoice}', '{amount}', '{date}', '{customer}', '{business}'],
        [
            $invoice['invoice_no'],
            number_format((float)$invoice['total_amount'], 2),
            date('M d, Y', strtotime($invoice['sale_date'])),
            $invoice['customer_name'] ?? 'Customer',
            $businessName,
        ],
        $template
    );
};

$subject = $fill($settings['email_subject'], $preview, (string)($_SESSION['business_name'] ?? 'Business'));
$body = $fill($settings['email_body'], $preview, (string)($_SESSION['business_name'] ?? 'Business'));
$mailto = 'mailto:' . rawurlencode((string)($preview['email'] ?? ''))
    . '?subject=' . rawurlencode($subject)
    . '&body=' . rawurlencode($body);

$paymentPreview = $preview
    ? str_replace(['{invoice}', '{amount}'], [$preview['invoice_no'], number_format((float)$preview['total_amount'], 2, '.', '')], $settings['payment_link'])
    : $settings['payment_link'];

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-cyan">

<?php platform_nav('integrations'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Email &amp; Payment</h1>
        <p class="page-subtitle">Invoice email text, payment link and file upload rules</p>
    </div>
</div>

<form action="integrations.php" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

    <div class="doc-layout">
        <div class="card">
            <h3 class="card-heading" style="margin-bottom:10px;">Invoice Email Template</h3>

            <div class="form-group">
                <label class="form-label">Subject</label>
                <input type="text" name="email_subject" class="form-control" value="<?php echo sanitize($settings['email_subject']); ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Body</label>
                <textarea name="email_body" class="form-control" rows="8"><?php echo sanitize($settings['email_body']); ?></textarea>
            </div>

            <div class="muted" style="font-size:.78rem;">
                Placeholders: {invoice}, {amount}, {date}, {customer}, {business}.
            </div>

            <h3 class="card-heading" style="margin:14px 0 10px;">Payment Link</h3>
            <div class="form-grid-2">
                <div class="form-group">
                    <label class="form-label">Provider</label>
                    <input type="text" name="payment_provider" class="form-control" value="<?php echo sanitize($settings['payment_provider']); ?>" placeholder="Bank, JazzCash, Easypaisa, Stripe">
                </div>
                <div class="form-group">
                    <label class="form-label">Link template</label>
                    <input type="text" name="payment_link" class="form-control" value="<?php echo sanitize($settings['payment_link']); ?>" placeholder="https://pay.example.com/{invoice}/{amount}">
                </div>
            </div>
            <div class="muted" style="font-size:.78rem;margin-bottom:10px;">
                The link is printed on the PDF invoice and added to the email text. Use {invoice} and {amount}.
            </div>

            <h3 class="card-heading" style="margin:14px 0 10px;">Attachment Rules</h3>
            <div class="form-grid-2">
                <div class="form-group">
                    <label class="form-label">Allowed extensions</label>
                    <input type="text" name="allowed_extensions" class="form-control" value="<?php echo sanitize($settings['allowed_extensions']); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Max file size (MB)</label>
                    <input type="number" name="max_upload_mb" class="form-control" min="1" max="20" value="<?php echo (int)$settings['max_upload_mb']; ?>">
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Save Settings</button>
        </div>

        <div class="doc-side">
            <div class="card">
                <h3 class="card-heading">Email Preview</h3>
                <?php if ($preview): ?>
                    <div class="sum-list">
                        <div class="sum-row"><span>Invoice</span><span><?php echo sanitize($preview['invoice_no']); ?></span></div>
                        <div class="sum-row"><span>Customer</span><span><?php echo sanitize($preview['customer_name'] ?? 'Walk-in Client'); ?></span></div>
                        <div class="sum-row"><span>Email</span><span><?php echo sanitize($preview['email'] ?: 'Not set'); ?></span></div>
                    </div>
                    <div style="margin-top:10px;font-size:.8rem;color:#334155;">
                        <strong><?php echo sanitize($subject); ?></strong>
                        <pre style="white-space:pre-wrap;font-family:inherit;margin:6px 0 0;font-size:.8rem;"><?php echo sanitize($body); ?></pre>
                    </div>
                    <a href="<?php echo sanitize($mailto); ?>" class="btn btn-primary btn-sm" style="margin-top:10px;">Open in Email App</a>
                    <?php if (empty($preview['email'])): ?>
                        <div class="muted" style="font-size:.75rem;margin-top:6px;">Add an email to the customer first.</div>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="muted" style="font-size:.82rem;margin:8px 0 0;">Create a sales invoice to preview the email.</p>
                <?php endif; ?>
            </div>

            <div class="card">
                <h3 class="card-heading">Payment Link Preview</h3>
                <p style="font-size:.8rem;word-break:break-all;margin:8px 0 0;">
                    <?php echo $paymentPreview !== '' ? sanitize($paymentPreview) : '<span class="muted">No link set yet.</span>'; ?>
                </p>
            </div>

            <div class="card">
                <h3 class="card-heading">Status</h3>
                <div class="sum-list">
                    <div class="sum-row"><span>Email sending</span><span>Email app (manual)</span></div>
                    <div class="sum-row"><span>Automatic email</span><span class="muted">Needs a provider</span></div>
                    <div class="sum-row"><span>Online payment</span><span class="muted">Link only</span></div>
                </div>
            </div>
        </div>
    </div>
</form>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
