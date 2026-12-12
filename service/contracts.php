<?php
/**
 * Dizoora ERP - Recurring Service Contracts
 *
 * Retainers and maintenance plans that bill on a Monthly, Quarterly or
 * Yearly cycle. Each billing run creates a completed job order, an unpaid
 * invoice and the matching finance journal.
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
$finance = finance_settings($pdo, (int)$businessId);
$defaultTaxRate = (float)$finance['tax_rate'];
$taxLabel = $finance['tax_label'];
$today = date('Y-m-d');

/**
 * Create one invoice for a contract and move the next billing date forward.
 * Returns [order_id, order_no, invoice_no].
 */
function contract_generate_invoice(PDO $pdo, int $businessId, array $contract, int $userId): array
{
    $subtotal = round((int)$contract['quantity'] * (float)$contract['unit_price'], 2);
    $taxAmount = round($subtotal * (float)$contract['tax_rate'] / 100, 2);
    $total = round($subtotal + $taxAmount, 2);

    // Bill on the scheduled date when it is due, otherwise on today.
    $billDate = $contract['next_invoice_date'] <= date('Y-m-d') ? $contract['next_invoice_date'] : date('Y-m-d');
    $orderNo = svc_unique_doc_no($pdo, 'service_orders', 'order_no', 'SORD');
    $invNo = svc_unique_doc_no($pdo, 'invoices', 'invoice_no', 'SINV');

    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO service_orders
            (business_id, order_no, customer_id, total_amount, tax_rate, tax_amount, status, payment_status, order_date, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $businessId, $orderNo, (int)$contract['customer_id'], $total,
                $contract['tax_rate'], $taxAmount, 'Completed', 'Unpaid', $billDate,
                'Recurring contract ' . $contract['contract_no'] . ' - ' . $contract['title'],
            ]);
        $orderId = (int)$pdo->lastInsertId();

        $pdo->prepare('INSERT INTO order_items (order_id, service_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)')
            ->execute([$orderId, (int)$contract['service_id'], (int)$contract['quantity'], $contract['unit_price'], $subtotal]);

        $pdo->prepare('INSERT INTO invoices
            (business_id, invoice_no, order_id, customer_id, amount, tax_rate, tax_amount, paid_amount, status, due_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0.00, ?, ?)')
            ->execute([
                $businessId, $invNo, $orderId, (int)$contract['customer_id'], $total,
                $contract['tax_rate'], $taxAmount, 'Unpaid', date('Y-m-d', strtotime($billDate . ' +14 days')),
            ]);

        finance_post_service_order($pdo, $businessId, $orderId, $billDate, $subtotal, $taxAmount, $orderNo, $userId);
        svc_log_event($pdo, $businessId, $orderId, 'Created', 'Recurring invoice from contract ' . $contract['contract_no'], $userId);

        $nextDate = svc_advance_cycle($contract['next_invoice_date'], $contract['billing_cycle']);
        $ended = !empty($contract['end_date']) && $nextDate > $contract['end_date'];
        if ($ended) {
            $pdo->prepare("UPDATE service_contracts SET next_invoice_date = ?, last_invoice_at = NOW(), status = 'Ended' WHERE id = ? AND business_id = ?")
                ->execute([$nextDate, (int)$contract['id'], $businessId]);
        } else {
            $pdo->prepare('UPDATE service_contracts SET next_invoice_date = ?, last_invoice_at = NOW() WHERE id = ? AND business_id = ?')
                ->execute([$nextDate, (int)$contract['id'], $businessId]);
        }

        $pdo->commit();
        return ['order_id' => $orderId, 'order_no' => $orderNo, 'invoice_no' => $invNo];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security check failed. Try again.');
        header('Location: contracts.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    try {
        if ($action === 'add' || $action === 'edit') {
            $customerId = (int)($_POST['customer_id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            $serviceId = (int)($_POST['service_id'] ?? 0);
            $quantity = max(1, (int)($_POST['quantity'] ?? 1));
            $unitPrice = round((float)($_POST['unit_price'] ?? 0), 2);
            $taxRate = (float)($_POST['tax_rate'] ?? $defaultTaxRate);
            $cycle = $_POST['billing_cycle'] ?? 'Monthly';
            $startDate = $_POST['start_date'] ?? $today;
            $nextDate = $_POST['next_invoice_date'] ?? $startDate;
            $endDate = trim($_POST['end_date'] ?? '');
            $notes = trim($_POST['notes'] ?? '');

            if ($title === '') {
                throw new RuntimeException('Enter a contract title.');
            }
            if ($customerId <= 0) {
                throw new RuntimeException('Select a client.');
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE id = ? AND business_id = ?');
            $stmt->execute([$customerId, $businessId]);
            if ((int)$stmt->fetchColumn() !== 1) {
                throw new RuntimeException('The selected client is not in this business.');
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM services WHERE id = ? AND business_id = ?');
            $stmt->execute([$serviceId, $businessId]);
            if ((int)$stmt->fetchColumn() !== 1) {
                throw new RuntimeException('Select a service for this contract.');
            }
            if (!in_array($cycle, ['Monthly', 'Quarterly', 'Yearly'], true)) {
                throw new RuntimeException('Choose a valid billing cycle.');
            }
            if (!strtotime($startDate) || !strtotime($nextDate)) {
                throw new RuntimeException('Enter valid start and next billing dates.');
            }
            if ($endDate !== '' && !strtotime($endDate)) {
                throw new RuntimeException('Enter a valid end date.');
            }
            if ($taxRate < 0 || $taxRate > 100) {
                throw new RuntimeException('Tax rate must be between 0 and 100.');
            }
            $startDate = date('Y-m-d', strtotime($startDate));
            $nextDate = date('Y-m-d', strtotime($nextDate));
            $endDate = $endDate !== '' ? date('Y-m-d', strtotime($endDate)) : null;

            if ($action === 'add') {
                $contractNo = svc_next_number($pdo, (int)$businessId, 'service_contracts', 'contract_no', 'CTR');
                $pdo->prepare('INSERT INTO service_contracts
                    (business_id, contract_no, customer_id, title, service_id, quantity, unit_price, tax_rate,
                     billing_cycle, start_date, next_invoice_date, end_date, status, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([
                        $businessId, $contractNo, $customerId, $title, $serviceId, $quantity, $unitPrice, $taxRate,
                        $cycle, $startDate, $nextDate, $endDate, 'Active', $notes !== '' ? $notes : null,
                    ]);
                setFlash('success', 'Contract ' . $contractNo . ' created.');
            } else {
                $stmt = $pdo->prepare('SELECT status FROM service_contracts WHERE id = ? AND business_id = ?');
                $stmt->execute([$id, $businessId]);
                $current = $stmt->fetchColumn();
                if ($current === false) {
                    throw new RuntimeException('Contract not found.');
                }
                if ($current === 'Ended') {
                    throw new RuntimeException('An ended contract cannot be edited.');
                }
                $pdo->prepare('UPDATE service_contracts SET
                    customer_id = ?, title = ?, service_id = ?, quantity = ?, unit_price = ?, tax_rate = ?,
                    billing_cycle = ?, start_date = ?, next_invoice_date = ?, end_date = ?, notes = ?
                    WHERE id = ? AND business_id = ?')
                    ->execute([
                        $customerId, $title, $serviceId, $quantity, $unitPrice, $taxRate,
                        $cycle, $startDate, $nextDate, $endDate, $notes !== '' ? $notes : null,
                        $id, $businessId,
                    ]);
                setFlash('success', 'Contract updated.');
            }
        } elseif ($action === 'pause' || $action === 'resume' || $action === 'end') {
            $stmt = $pdo->prepare('SELECT status FROM service_contracts WHERE id = ? AND business_id = ?');
            $stmt->execute([$id, $businessId]);
            $current = $stmt->fetchColumn();
            if ($current === false) {
                throw new RuntimeException('Contract not found.');
            }
            if ($action === 'pause') {
                if ($current !== 'Active') {
                    throw new RuntimeException('Only an active contract can be paused.');
                }
                $pdo->prepare("UPDATE service_contracts SET status = 'Paused' WHERE id = ? AND business_id = ?")->execute([$id, $businessId]);
                setFlash('success', 'Contract paused. No new invoices will be due.');
            } elseif ($action === 'resume') {
                if ($current !== 'Paused') {
                    throw new RuntimeException('Only a paused contract can be resumed.');
                }
                $pdo->prepare("UPDATE service_contracts SET status = 'Active' WHERE id = ? AND business_id = ?")->execute([$id, $businessId]);
                setFlash('success', 'Contract resumed.');
            } else {
                if ($current === 'Ended') {
                    throw new RuntimeException('This contract already ended.');
                }
                $pdo->prepare("UPDATE service_contracts SET status = 'Ended', end_date = ? WHERE id = ? AND business_id = ?")
                    ->execute([$today, $id, $businessId]);
                setFlash('success', 'Contract ended. No more invoices will be raised.');
            }
        } elseif ($action === 'bill_now') {
            $stmt = $pdo->prepare('SELECT * FROM service_contracts WHERE id = ? AND business_id = ?');
            $stmt->execute([$id, $businessId]);
            $contract = $stmt->fetch();
            if (!$contract) {
                throw new RuntimeException('Contract not found.');
            }
            if ($contract['status'] !== 'Active') {
                throw new RuntimeException('Only an active contract can bill.');
            }
            $result = contract_generate_invoice($pdo, (int)$businessId, $contract, $userId);
            setFlash('success', 'Invoice ' . $result['invoice_no'] . ' created from ' . $contract['contract_no'] . '.');
        } elseif ($action === 'generate_due') {
            $stmt = $pdo->prepare("SELECT * FROM service_contracts
                WHERE business_id = ? AND status = 'Active' AND next_invoice_date <= ?
                  AND (end_date IS NULL OR end_date >= next_invoice_date)
                ORDER BY next_invoice_date ASC");
            $stmt->execute([$businessId, $today]);
            $due = $stmt->fetchAll();
            $made = 0;
            foreach ($due as $contract) {
                contract_generate_invoice($pdo, (int)$businessId, $contract, $userId);
                $made++;
            }
            if ($made === 0) {
                setFlash('info', 'No contract is due for billing today.');
            } else {
                setFlash('success', $made . ' invoice(s) created from due contracts.');
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('SELECT last_invoice_at FROM service_contracts WHERE id = ? AND business_id = ?');
            $stmt->execute([$id, $businessId]);
            $lastInvoice = $stmt->fetchColumn();
            if ($lastInvoice === false) {
                throw new RuntimeException('Contract not found.');
            }
            if (!empty($lastInvoice)) {
                throw new RuntimeException('This contract has invoices. End it instead of deleting it.');
            }
            $pdo->prepare('DELETE FROM service_contracts WHERE id = ? AND business_id = ?')->execute([$id, $businessId]);
            setFlash('success', 'Contract deleted.');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: contracts.php');
    exit();
}

$stmt = $pdo->prepare("SELECT ctr.*, c.name AS customer_name, s.name AS service_name
    FROM service_contracts ctr
    JOIN customers c ON c.id = ctr.customer_id
    LEFT JOIN services s ON s.id = ctr.service_id
    WHERE ctr.business_id = ? ORDER BY ctr.id DESC");
$stmt->execute([$businessId]);
$contracts = $stmt->fetchAll();

$activeCount = 0;
$pausedCount = 0;
$dueCount = 0;
$monthlyValue = 0.0;
$cycleFactor = ['Monthly' => 1, 'Quarterly' => 3, 'Yearly' => 12];
foreach ($contracts as $ctr) {
    if ($ctr['status'] === 'Active') {
        $activeCount++;
        $monthlyValue += (float)$ctr['quantity'] * (float)$ctr['unit_price'] / ($cycleFactor[$ctr['billing_cycle']] ?? 1);
        if ($ctr['next_invoice_date'] <= $today && (empty($ctr['end_date']) || $ctr['end_date'] >= $ctr['next_invoice_date'])) {
            $dueCount++;
        }
    } elseif ($ctr['status'] === 'Paused') {
        $pausedCount++;
    }
}

function contract_invoice_total(array $ctr): float
{
    $subtotal = (int)$ctr['quantity'] * (float)$ctr['unit_price'];
    return round($subtotal + $subtotal * (float)$ctr['tax_rate'] / 100, 2);
}

$stmt = $pdo->prepare('SELECT id, name FROM customers WHERE business_id = ? ORDER BY name ASC');
$stmt->execute([$businessId]);
$customers = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, name, price FROM services WHERE business_id = ? ORDER BY name ASC');
$stmt->execute([$businessId]);
$services = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="service_ui.css?v=<?php echo filemtime(__DIR__ . '/service_ui.css'); ?>">

<div class="svc-page">

<div class="page-header">
    <div>
        <h1 class="page-title">Recurring Contracts</h1>
        <p class="page-subtitle">Retainers and maintenance plans that invoice on a fixed cycle</p>
    </div>
    <div class="page-actions">
        <form method="POST" style="display:inline;" onsubmit="return confirm('Create invoices for every contract that is due today?');">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
            <input type="hidden" name="action" value="generate_due">
            <button type="submit" class="btn btn-secondary" <?php echo $dueCount === 0 ? 'disabled title="No contract is due"' : ''; ?>>Generate Due Invoices (<?php echo $dueCount; ?>)</button>
        </form>
        <button type="button" class="btn btn-primary" onclick="openContractModal()">+ New Contract</button>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card"><div><div class="stat-title">Total Contracts</div><div class="stat-value"><?php echo count($contracts); ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">Active</div><div class="stat-value"><?php echo $activeCount; ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">Due Now</div><div class="stat-value"><?php echo $dueCount; ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">Monthly Recurring Value</div><div class="stat-value" style="font-size:1.05rem;"><?php echo formatCurrency($monthlyValue); ?></div></div></div>
</div>

<div class="card" style="padding: 10px 12px; margin-bottom: 10px;">
    <input type="text" id="tableSearchInput" class="form-control" placeholder="Search by contract number, client, title or cycle..." style="max-width: 420px;">
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Contract #</th>
                    <th>Client / Title</th>
                    <th>Cycle</th>
                    <th>Per Invoice</th>
                    <th>Next Invoice</th>
                    <th>Ends</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($contracts)): ?>
                    <tr><td colspan="8">
                        <div class="empty-note">
                            No recurring contracts yet. Set up a retainer to bill the same client every month.<br><br>
                            <button type="button" class="btn btn-primary btn-sm" onclick="openContractModal()">Create Contract</button>
                        </div>
                    </td></tr>
                <?php else: ?>
                    <?php foreach ($contracts as $ctr): ?>
                        <?php
                        $isDue = $ctr['status'] === 'Active' && $ctr['next_invoice_date'] <= $today
                            && (empty($ctr['end_date']) || $ctr['end_date'] >= $ctr['next_invoice_date']);
                        $badge = ['Active' => 'badge-success', 'Paused' => 'badge-warning', 'Ended' => 'badge-secondary'][$ctr['status']] ?? 'badge-secondary';
                        ?>
                        <tr>
                            <td><code><?php echo sanitize($ctr['contract_no']); ?></code></td>
                            <td>
                                <strong><?php echo sanitize($ctr['customer_name']); ?></strong>
                                <div style="font-size:.76rem; color:#64748B;"><?php echo sanitize($ctr['title']); ?></div>
                            </td>
                            <td><span class="badge badge-info"><?php echo sanitize($ctr['billing_cycle']); ?></span></td>
                            <td><strong><?php echo formatCurrency(contract_invoice_total($ctr)); ?></strong></td>
                            <td>
                                <?php echo date('M d, Y', strtotime($ctr['next_invoice_date'])); ?>
                                <?php if ($isDue): ?><br><span class="badge badge-danger">Due</span><?php endif; ?>
                            </td>
                            <td><?php echo !empty($ctr['end_date']) ? date('M d, Y', strtotime($ctr['end_date'])) : '—'; ?></td>
                            <td><span class="badge <?php echo $badge; ?>"><?php echo sanitize($ctr['status']); ?></span></td>
                            <td style="text-align: right; white-space: nowrap;">
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='openEditModal(<?php echo htmlspecialchars(json_encode($ctr, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, "UTF-8"); ?>)'
                                    <?php echo $ctr['status'] === 'Ended' ? 'disabled' : ''; ?>>Edit</button>

                                <?php if ($ctr['status'] === 'Active'): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Create one invoice for <?php echo sanitize($ctr['contract_no']); ?> now?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                        <input type="hidden" name="action" value="bill_now">
                                        <input type="hidden" name="id" value="<?php echo (int)$ctr['id']; ?>">
                                        <button type="submit" class="btn btn-primary btn-sm">Bill Now</button>
                                    </form>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                        <input type="hidden" name="action" value="pause">
                                        <input type="hidden" name="id" value="<?php echo (int)$ctr['id']; ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm">Pause</button>
                                    </form>
                                <?php elseif ($ctr['status'] === 'Paused'): ?>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                        <input type="hidden" name="action" value="resume">
                                        <input type="hidden" name="id" value="<?php echo (int)$ctr['id']; ?>">
                                        <button type="submit" class="btn btn-primary btn-sm">Resume</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($ctr['status'] !== 'Ended'): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('End this contract? No more invoices will be raised.');">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                        <input type="hidden" name="action" value="end">
                                        <input type="hidden" name="id" value="<?php echo (int)$ctr['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">End</button>
                                    </form>
                                <?php endif; ?>

                                <?php if (empty($ctr['last_invoice_at'])): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this contract?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo (int)$ctr['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm" title="Only contracts without invoices can be deleted">Delete</button>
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

<div class="modal-backdrop" id="contractModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="contractModalTitle">New Contract</h3>
            <button type="button" class="modal-close" onclick="closeContractModal()">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="contractAction" value="add">
                <input type="hidden" name="id" id="contractId" value="">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Client *</label>
                        <select name="customer_id" id="contractCustomer" class="form-control" required>
                            <option value="">Select client</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?php echo (int)$c['id']; ?>"><?php echo sanitize($c['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Contract Title *</label>
                        <input type="text" name="title" id="contractTitle" class="form-control" maxlength="150" placeholder="e.g. Monthly IT support" required>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Service *</label>
                        <select name="service_id" id="contractService" class="form-control" required onchange="contractPickService(this)">
                            <option value="">Select service</option>
                            <?php foreach ($services as $s): ?>
                                <option value="<?php echo (int)$s['id']; ?>" data-price="<?php echo (float)$s['price']; ?>"><?php echo sanitize($s['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Billing Cycle *</label>
                        <select name="billing_cycle" id="contractCycle" class="form-control" required>
                            <option value="Monthly">Monthly</option>
                            <option value="Quarterly">Quarterly</option>
                            <option value="Yearly">Yearly</option>
                        </select>
                    </div>
                </div>

                <div class="form-grid-3">
                    <div class="form-group">
                        <label class="form-label">Quantity</label>
                        <input type="number" name="quantity" id="contractQuantity" class="form-control" min="1" value="1" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Unit Price</label>
                        <input type="number" name="unit_price" id="contractUnitPrice" class="form-control" min="0" step="0.01" value="0.00" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label"><?php echo sanitize($taxLabel); ?> Rate (%)</label>
                        <input type="number" name="tax_rate" id="contractTaxRate" class="form-control" min="0" max="100" step="0.001" value="<?php echo $defaultTaxRate; ?>">
                    </div>
                </div>

                <div class="form-grid-3">
                    <div class="form-group">
                        <label class="form-label">Start Date *</label>
                        <input type="date" name="start_date" id="contractStart" class="form-control" value="<?php echo $today; ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Next Invoice Date *</label>
                        <input type="date" name="next_invoice_date" id="contractNext" class="form-control" value="<?php echo $today; ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">End Date (optional)</label>
                        <input type="date" name="end_date" id="contractEnd" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" id="contractNotes" class="form-control" rows="2" placeholder="Scope, response time, renewal terms"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeContractModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Contract</button>
            </div>
        </form>
    </div>
</div>

</div><!-- /.svc-page -->

<script>
function openContractModal() {
    document.getElementById('contractModalTitle').innerText = 'New Contract';
    document.getElementById('contractAction').value = 'add';
    document.getElementById('contractId').value = '';
    document.getElementById('contractCustomer').value = '';
    document.getElementById('contractTitle').value = '';
    document.getElementById('contractService').value = '';
    document.getElementById('contractCycle').value = 'Monthly';
    document.getElementById('contractQuantity').value = 1;
    document.getElementById('contractUnitPrice').value = '0.00';
    document.getElementById('contractTaxRate').value = '<?php echo $defaultTaxRate; ?>';
    document.getElementById('contractStart').value = '<?php echo $today; ?>';
    document.getElementById('contractNext').value = '<?php echo $today; ?>';
    document.getElementById('contractEnd').value = '';
    document.getElementById('contractNotes').value = '';
    document.getElementById('contractModal').classList.add('show');
    document.getElementById('contractCustomer').focus();
}

function openEditModal(ctr) {
    document.getElementById('contractModalTitle').innerText = 'Edit Contract ' + ctr.contract_no;
    document.getElementById('contractAction').value = 'edit';
    document.getElementById('contractId').value = ctr.id;
    document.getElementById('contractCustomer').value = ctr.customer_id;
    document.getElementById('contractTitle').value = ctr.title;
    document.getElementById('contractService').value = ctr.service_id;
    document.getElementById('contractCycle').value = ctr.billing_cycle;
    document.getElementById('contractQuantity').value = ctr.quantity;
    document.getElementById('contractUnitPrice').value = parseFloat(ctr.unit_price).toFixed(2);
    document.getElementById('contractTaxRate').value = ctr.tax_rate;
    document.getElementById('contractStart').value = ctr.start_date;
    document.getElementById('contractNext').value = ctr.next_invoice_date;
    document.getElementById('contractEnd').value = ctr.end_date || '';
    document.getElementById('contractNotes').value = ctr.notes || '';
    document.getElementById('contractModal').classList.add('show');
}

function closeContractModal() {
    document.getElementById('contractModal').classList.remove('show');
}

function contractPickService(select) {
    var opt = select.options[select.selectedIndex];
    if (document.getElementById('contractAction').value === 'add') {
        document.getElementById('contractUnitPrice').value = parseFloat(opt.getAttribute('data-price') || 0).toFixed(2);
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
