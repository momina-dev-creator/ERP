<?php
/**
 * Dizoora ERP - Invoice PDF
 *
 * Builds a real PDF invoice for a sales invoice. No library is needed.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/platform_helper.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$businessType = $_SESSION['business_type'] ?? 'product';

$saleId = (int)($_GET['id'] ?? 0);

if ($saleId > 0 && $businessType === 'product') {
    require_once __DIR__ . '/pdf_writer.php';
    platform_ensure_tables($pdo);

    $stmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? AND business_id = ? LIMIT 1');
    $stmt->execute([$saleId, $businessId]);
    $sale = $stmt->fetch();

    if ($sale) {
        $stmt = $pdo->prepare('SELECT business_name, address, phone FROM businesses WHERE id = ? LIMIT 1');
        $stmt->execute([$businessId]);
        $row = $stmt->fetch();
        $business = ['name' => $row['business_name'] ?? 'My Business', 'address' => $row['address'] ?? '', 'phone' => $row['phone'] ?? ''];

        $customer = null;
        if (!empty($sale['customer_id'])) {
            $stmt = $pdo->prepare('SELECT name, address, phone FROM customers WHERE id = ? LIMIT 1');
            $stmt->execute([(int)$sale['customer_id']]);
            $customer = $stmt->fetch() ?: null;
        }

        $stmt = $pdo->prepare('SELECT si.quantity, si.unit_price, si.subtotal, p.name AS product_name, p.sku,
                COALESCE(u.short_name, p.unit) AS unit_name
            FROM sale_items si
            JOIN products p ON p.id = si.product_id
            LEFT JOIN units u ON u.id = si.unit_id
            WHERE si.sale_id = ? ORDER BY si.id ASC');
        $stmt->execute([$saleId]);
        $items = $stmt->fetchAll();

        $settings = platform_settings_get($pdo, $businessId);

        $pdf = new SimplePdf('Invoice ' . $sale['invoice_no']);
        $left = 45;
        $right = 550;

        $drawHead = static function (SimplePdf $pdf, bool $continued) use ($business, $sale, $left, $right): void {
            if ($continued) {
                $pdf->text($left, 50, 8, 'Invoice ' . $sale['invoice_no'] . ' (continued)', true);
                return;
            }
            $pdf->text($left, 62, 16, (string)$business['name'], true);
            $y = 78;
            if (!empty($business['address'])) {
                foreach (explode("\n", wordwrap((string)$business['address'], 55)) as $line) {
                    $pdf->text($left, $y, 9, $line);
                    $y += 12;
                }
            }
            if (!empty($business['phone'])) {
                $pdf->text($left, $y, 9, 'Phone: ' . $business['phone']);
            }

            $pdf->textRight($right, 66, 22, 'INVOICE', true);
            $pdf->textRight($right, 84, 9, 'No: ' . $sale['invoice_no']);
            $pdf->textRight($right, 96, 9, 'Date: ' . date('M d, Y', strtotime($sale['sale_date'])));
            $pdf->line($left, 112, $right, 112, 0.8);

            $pdf->text($left, 132, 8, 'BILL TO', true);
            $pdf->text($left, 146, 11, $customer['name'] ?? 'Walk-in Client', true);
            $cy = 160;
            if (!empty($customer['address'])) {
                foreach (explode("\n", wordwrap((string)$customer['address'], 55)) as $line) {
                    $pdf->text($left, $cy, 9, $line);
                    $cy += 12;
                }
            }
            if (!empty($customer['phone'])) {
                $pdf->text($left, $cy, 9, 'Phone: ' . $customer['phone']);
            }

            $pdf->text(380, 132, 8, 'PAYMENT', true);
            $pdf->text(380, 146, 10, (string)$sale['payment_status'], true);
            $pdf->text(380, 160, 9, 'Tax rate: ' . number_format((float)$sale['tax_rate'], 2) . '%');
        };

        $drawTableHead = static function (SimplePdf $pdf, float $y) use ($left, $right): void {
            $pdf->text($left, $y, 9, 'Item', true);
            $pdf->textRight(350, $y, 9, 'Qty', true);
            $pdf->textRight(430, $y, 9, 'Unit Price', true);
            $pdf->textRight($right, $y, 9, 'Amount', true);
            $pdf->line($left, $y + 5, $right, $y + 5, 0.6);
        };

        $drawHead($pdf, false);
        $y = 195;
        $drawTableHead($pdf, $y);
        $y += 20;

        foreach ($items as $item) {
            if ($y > 720) {
                $pdf->addPage();
                $drawHead($pdf, true);
                $y = 75;
                $drawTableHead($pdf, $y);
                $y += 20;
            }
            $name = $item['product_name'] . ' (' . $item['sku'] . ')';
            $pdf->text($left, $y, 9, function_exists('mb_substr') ? mb_substr($name, 0, 58) : substr($name, 0, 58));
            $pdf->textRight(350, $y, 9, (string)(int)$item['quantity'] . ' ' . ($item['unit_name'] ?? ''));
            $pdf->textRight(430, $y, 9, number_format((float)$item['unit_price'], 2));
            $pdf->textRight($right, $y, 9, number_format((float)$item['subtotal'], 2));
            $y += 16;
        }

        $pdf->line($left, $y, $right, $y, 0.6);
        $y += 18;

        $subtotal = (float)$sale['total_amount'] - (float)$sale['tax_amount'];
        $rows = [
            ['Subtotal', $subtotal, false],
            ['Tax (' . number_format((float)$sale['tax_rate'], 2) . '%)', (float)$sale['tax_amount'], false],
            ['Invoice total', (float)$sale['total_amount'], true],
            ['Received', (float)$sale['paid_amount'], false],
            ['Balance due', (float)$sale['total_amount'] - (float)$sale['paid_amount'], true],
        ];
        foreach ($rows as $row) {
            $pdf->textRight(430, $y, 9, $row[0]);
            $pdf->textRight($right, $y, 9, 'PKR ' . number_format((float)$row[1], 2), $row[2]);
            $y += 15;
        }

        $y += 10;
        $pdf->line($left, $y, $right, $y, 0.4);
        $y += 16;
        $pdf->text($left, $y, 9, 'Thank you for your business.', true);

        if (!empty($settings['payment_link'])) {
            $link = str_replace(
                ['{invoice}', '{amount}'],
                [$sale['invoice_no'], number_format((float)$sale['total_amount'], 2, '.', '')],
                (string)$settings['payment_link']
            );
            $pdf->text($left, $y + 16, 9, 'Pay online: ' . $link);
        }

        $pdfData = $pdf->output();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $sale['invoice_no']) . '.pdf"');
        header('Content-Length: ' . strlen($pdfData));
        echo $pdfData;
        exit();
    }

    setFlash('danger', 'Invoice not found in this business.');
    header('Location: pdf.php');
    exit();
}

$invoices = [];
if ($businessType === 'product') {
    $stmt = $pdo->prepare("SELECT s.id, s.invoice_no, s.sale_date, s.total_amount, s.paid_amount, c.name AS customer_name
        FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
        WHERE s.business_id = ? ORDER BY s.sale_date DESC, s.id DESC LIMIT 50");
    $stmt->execute([$businessId]);
    $invoices = $stmt->fetchAll();
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="dash t-cyan">

<?php platform_nav('pdf'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">PDF Invoice</h1>
        <p class="page-subtitle">Download a ready-to-print PDF invoice for any sale</p>
    </div>
</div>

<?php if ($businessType !== 'product'): ?>
    <div class="card">
        <p class="muted" style="margin:0;">PDF invoices are built from sales invoices, so this page belongs to the product workspace.</p>
    </div>
<?php else: ?>
    <div class="card" style="padding:0;">
        <div class="card-toolbar">
            <h3 class="card-heading">Sales Invoices</h3>
            <span class="badge badge-info">Latest 50</span>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Customer</th>
                        <th>Date</th>
                        <th class="num">Total</th>
                        <th class="num">Balance</th>
                        <th style="text-align:right;">PDF</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($invoices)): ?>
                        <tr><td colspan="6">No sales invoice yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($invoices as $inv): ?>
                            <tr>
                                <td><code><?php echo sanitize($inv['invoice_no']); ?></code></td>
                                <td><strong><?php echo sanitize($inv['customer_name'] ?? 'Walk-in Client'); ?></strong></td>
                                <td><?php echo date('M d, Y', strtotime($inv['sale_date'])); ?></td>
                                <td class="num"><?php echo formatCurrency($inv['total_amount']); ?></td>
                                <td class="num"><?php echo formatCurrency((float)$inv['total_amount'] - (float)$inv['paid_amount']); ?></td>
                                <td style="text-align:right;">
                                    <a href="pdf.php?id=<?php echo (int)$inv['id']; ?>" class="btn btn-primary btn-sm">Download PDF</a>
                                    <a href="../product/sales_view.php?id=<?php echo (int)$inv['id']; ?>" class="btn btn-secondary btn-sm">Open</a>
                                </td>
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
