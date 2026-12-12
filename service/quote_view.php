<?php
/**
 * Dizoora ERP - Quote detail
 *
 * Send, accept or decline a quote, then convert it into a job order.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
require_once __DIR__ . '/../finance/finance_bootstrap.php';
svc_ensure_schema($pdo);
$userId = (int)($_SESSION['user_id'] ?? 0);
$csrfToken = generateCSRFToken();
$quoteId = (int)($_GET['id'] ?? $_POST['quote_id'] ?? 0);

$stmt = $pdo->prepare('SELECT q.*, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone, c.address AS customer_address
    FROM service_quotes q JOIN customers c ON c.id = q.customer_id
    WHERE q.id = ? AND q.business_id = ?');
$stmt->execute([$quoteId, $businessId]);
$quote = $stmt->fetch();

if (!$quote) {
    setFlash('danger', 'Quote not found in this business.');
    header('Location: quotes.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security check failed. Try again.');
        header('Location: quote_view.php?id=' . $quoteId);
        exit();
    }

    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'mark_sent') {
            if ($quote['status'] !== 'Draft') {
                throw new RuntimeException('Only a draft quote can be marked as sent.');
            }
            $pdo->prepare("UPDATE service_quotes SET status = 'Sent' WHERE id = ? AND business_id = ?")->execute([$quoteId, $businessId]);
            setFlash('success', 'Quote marked as sent.');
        } elseif ($action === 'accept') {
            if (!in_array($quote['status'], ['Draft', 'Sent'], true)) {
                throw new RuntimeException('This quote cannot be accepted now.');
            }
            $pdo->prepare("UPDATE service_quotes SET status = 'Accepted', accepted_at = NOW() WHERE id = ? AND business_id = ?")->execute([$quoteId, $businessId]);
            setFlash('success', 'Quote accepted. You can now convert it to a job.');
        } elseif ($action === 'decline') {
            if (!in_array($quote['status'], ['Draft', 'Sent'], true)) {
                throw new RuntimeException('This quote cannot be declined now.');
            }
            $pdo->prepare("UPDATE service_quotes SET status = 'Declined' WHERE id = ? AND business_id = ?")->execute([$quoteId, $businessId]);
            setFlash('success', 'Quote marked as declined.');
        } elseif ($action === 'convert') {
            if ($quote['status'] !== 'Accepted') {
                throw new RuntimeException('Accept the quote before you convert it.');
            }
            if (!empty($quote['converted_order_id'])) {
                throw new RuntimeException('This quote is already converted.');
            }

            $stmt = $pdo->prepare('SELECT qi.*, s.name AS service_name FROM service_quote_items qi
                LEFT JOIN services s ON s.id = qi.service_id WHERE qi.quote_id = ? ORDER BY qi.id ASC');
            $stmt->execute([$quoteId]);
            $items = $stmt->fetchAll();
            if (empty($items)) {
                throw new RuntimeException('This quote has no lines.');
            }

            $pdo->beginTransaction();
            $orderNo = svc_unique_doc_no($pdo, 'service_orders', 'order_no', 'SORD');
            $orderDate = date('Y-m-d');
            $pdo->prepare('INSERT INTO service_orders
                (business_id, order_no, customer_id, total_amount, tax_rate, tax_amount, status, payment_status, order_date, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    $businessId, $orderNo, (int)$quote['customer_id'], $quote['total_amount'], $quote['tax_rate'], $quote['tax_amount'],
                    'Pending', 'Unpaid', $orderDate, 'Created from quote ' . $quote['quote_no'],
                ]);
            $orderId = (int)$pdo->lastInsertId();

            $stmtItem = $pdo->prepare('INSERT INTO order_items (order_id, service_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)');
            foreach ($items as $item) {
                $stmtItem->execute([$orderId, (int)$item['service_id'], (int)$item['quantity'], $item['unit_price'], $item['subtotal']]);
            }

            $invNo = svc_unique_doc_no($pdo, 'invoices', 'invoice_no', 'SINV');
            $pdo->prepare('INSERT INTO invoices (business_id, invoice_no, order_id, customer_id, amount, tax_rate, tax_amount, paid_amount, status, due_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, 0.00, ?, ?)')
                ->execute([
                    $businessId, $invNo, $orderId, (int)$quote['customer_id'], $quote['total_amount'], $quote['tax_rate'], $quote['tax_amount'],
                    'Unpaid', date('Y-m-d', strtotime('+14 days')),
                ]);

            finance_post_service_order($pdo, (int)$businessId, $orderId, $orderDate, (float)$quote['subtotal'], (float)$quote['tax_amount'], $orderNo, $userId);
            $pdo->prepare("UPDATE service_quotes SET status = 'Converted', converted_order_id = ? WHERE id = ? AND business_id = ?")
                ->execute([$orderId, $quoteId, $businessId]);
            svc_log_event($pdo, (int)$businessId, $orderId, 'Created', 'Job created from quote ' . $quote['quote_no'], $userId);
            $pdo->commit();

            setFlash('success', 'Quote converted to job ' . $orderNo . '.');
            header('Location: order_view.php?id=' . $orderId);
            exit();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }
    header('Location: quote_view.php?id=' . $quoteId);
    exit();
}

$stmt = $pdo->prepare('SELECT qi.*, s.name AS service_name FROM service_quote_items qi
    LEFT JOIN services s ON s.id = qi.service_id WHERE qi.quote_id = ? ORDER BY qi.id ASC');
$stmt->execute([$quoteId]);
$items = $stmt->fetchAll();

$isExpired = in_array($quote['status'], ['Draft', 'Sent'], true) && !empty($quote['valid_until']) && $quote['valid_until'] < date('Y-m-d');
$badgeMap = ['Draft' => 'badge-secondary', 'Sent' => 'badge-info', 'Accepted' => 'badge-success', 'Declined' => 'badge-danger', 'Converted' => 'badge-primary'];
$badgeClass = $badgeMap[$quote['status']] ?? 'badge-secondary';

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="service_ui.css?v=<?php echo filemtime(__DIR__ . '/service_ui.css'); ?>">

<div class="svc-page">

<div class="page-header">
    <div>
        <h1 class="page-title">Quote <?php echo sanitize($quote['quote_no']); ?></h1>
        <p class="page-subtitle"><?php echo sanitize($quote['customer_name']); ?> · <?php echo date('M d, Y', strtotime($quote['quote_date'])); ?></p>
    </div>
    <div class="page-actions">
        <a href="quotes.php" class="btn btn-secondary">Back to Quotes</a>
        <a href="quote_print.php?id=<?php echo $quoteId; ?>" target="_blank" class="btn btn-secondary">Print / PDF</a>
        <?php if ($quote['status'] === 'Draft'): ?>
            <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="mark_sent">
                <input type="hidden" name="quote_id" value="<?php echo $quoteId; ?>">
                <button type="submit" class="btn btn-secondary">Mark as Sent</button>
            </form>
        <?php endif; ?>
        <?php if (in_array($quote['status'], ['Draft', 'Sent'], true)): ?>
            <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="accept">
                <input type="hidden" name="quote_id" value="<?php echo $quoteId; ?>">
                <button type="submit" class="btn btn-primary">Mark Accepted</button>
            </form>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Mark this quote as declined?');">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="decline">
                <input type="hidden" name="quote_id" value="<?php echo $quoteId; ?>">
                <button type="submit" class="btn btn-danger">Decline</button>
            </form>
        <?php endif; ?>
        <?php if ($quote['status'] === 'Accepted'): ?>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Create a job order and invoice from this quote?');">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="convert">
                <input type="hidden" name="quote_id" value="<?php echo $quoteId; ?>">
                <button type="submit" class="btn btn-primary">Convert to Job</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($isExpired): ?>
    <div class="card" style="padding:10px 14px; border-left:4px solid #F59E0B; margin-bottom:12px;">
        <strong style="color:#B45309;">This quote is past its validity date.</strong>
        <span style="color:#475569;">Ask the client to confirm the price before you convert it.</span>
    </div>
<?php endif; ?>

<div class="svc-grid">
    <div>
        <div class="card" style="padding:0; margin-bottom:12px;">
            <div style="padding:12px 14px; border-bottom:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center;">
                <h3 class="card-title" style="margin:0; font-size:1rem;">Quoted Services</h3>
                <span class="badge <?php echo $badgeClass; ?>"><?php echo sanitize($quote['status']); ?></span>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr><th>Service</th><th>Note</th><th>Qty</th><th>Unit Price</th><th style="text-align:right;">Amount</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr><td colspan="5" class="empty-note">No lines on this quote.</td></tr>
                        <?php else: ?>
                            <?php foreach ($items as $item): ?>
                                <tr>
                                    <td><strong><?php echo sanitize($item['service_name'] ?? 'Removed service'); ?></strong></td>
                                    <td style="color:#64748B;"><?php echo !empty($item['description']) ? sanitize($item['description']) : '—'; ?></td>
                                    <td><?php echo (int)$item['quantity']; ?></td>
                                    <td><?php echo formatCurrency($item['unit_price']); ?></td>
                                    <td style="text-align:right;"><?php echo formatCurrency($item['subtotal']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div style="padding:12px 14px;">
                <div class="summary-row"><span>Subtotal</span><strong><?php echo formatCurrency($quote['subtotal']); ?></strong></div>
                <div class="summary-row"><span>Tax (<?php echo (float)$quote['tax_rate']; ?>%)</span><strong><?php echo formatCurrency($quote['tax_amount']); ?></strong></div>
                <div class="summary-row"><span>Total</span><strong><?php echo formatCurrency($quote['total_amount']); ?></strong></div>
            </div>
        </div>

        <?php if (!empty($quote['notes'])): ?>
            <div class="card" style="padding:14px;">
                <h3 class="card-title" style="margin:0 0 6px; font-size:1rem;">Notes / Terms</h3>
                <p style="margin:0; font-size:.86rem; color:#334155; white-space:pre-line;"><?php echo sanitize($quote['notes']); ?></p>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <div class="card" style="padding:14px; margin-bottom:12px;">
            <h3 class="card-title" style="margin:0 0 8px; font-size:1rem;">Client</h3>
            <div class="summary-row"><span>Name</span><strong><?php echo sanitize($quote['customer_name']); ?></strong></div>
            <div class="summary-row"><span>Phone</span><strong><?php echo sanitize($quote['customer_phone'] ?? '—'); ?></strong></div>
            <div class="summary-row"><span>Email</span><strong style="word-break:break-all;"><?php echo sanitize($quote['customer_email'] ?? '—'); ?></strong></div>
            <div class="summary-row"><span>Address</span><strong style="text-align:right;"><?php echo sanitize($quote['customer_address'] ?? '—'); ?></strong></div>
        </div>

        <div class="card" style="padding:14px;">
            <h3 class="card-title" style="margin:0 0 8px; font-size:1rem;">Quote Dates</h3>
            <div class="summary-row"><span>Quote date</span><strong><?php echo date('M d, Y', strtotime($quote['quote_date'])); ?></strong></div>
            <div class="summary-row"><span>Valid until</span><strong><?php echo !empty($quote['valid_until']) ? date('M d, Y', strtotime($quote['valid_until'])) : 'No expiry'; ?></strong></div>
            <?php if (!empty($quote['accepted_at'])): ?>
                <div class="summary-row"><span>Accepted</span><strong><?php echo date('M d, Y', strtotime($quote['accepted_at'])); ?></strong></div>
            <?php endif; ?>
            <?php if (!empty($quote['converted_order_id'])): ?>
                <div class="summary-row"><span>Job order</span><strong><a href="order_view.php?id=<?php echo (int)$quote['converted_order_id']; ?>" style="color:#0D9488;">Open job</a></strong></div>
            <?php endif; ?>
        </div>
    </div>
</div>

</div><!-- /.svc-page -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
