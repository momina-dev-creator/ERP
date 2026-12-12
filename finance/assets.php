<?php
/**
 * Dizoora ERP - Fixed asset register and depreciation
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/finance_bootstrap.php';

$pdo = getDBConnection();
$businessId = (int)$businessId;
$settings = finance_settings($pdo, $businessId);
$csrfToken = generateCSRFToken();
$userId = (int)($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security validation failed.');
        header('Location: assets.php');
        exit();
    }

    if (($_POST['action'] ?? '') === 'add_asset') {
        $name = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $purchaseDate = finance_valid_date($_POST['purchase_date'] ?? '');
        $cost = round((float)($_POST['cost'] ?? 0), 2);
        $salvage = round((float)($_POST['salvage_value'] ?? 0), 2);
        $life = max(1, (int)($_POST['useful_life_months'] ?? 60));

        if ($name === '' || $cost <= 0) {
            setFlash('danger', 'Asset name and a cost above zero are required.');
        } elseif ($salvage > $cost) {
            setFlash('danger', 'Salvage value cannot be more than the asset cost.');
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("INSERT INTO finance_assets
                    (business_id, name, category, purchase_date, cost, salvage_value, useful_life_months)
                    VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$businessId, $name, $category !== '' ? $category : null, $purchaseDate, $cost, $salvage, $life]);
                $assetId = (int)$pdo->lastInsertId();

                finance_post_journal($pdo, $businessId, $purchaseDate, 'Fixed asset purchase: ' . $name, 'fixed_asset', $assetId, [
                    ['code' => '1500', 'description' => 'Fixed asset: ' . $name, 'debit' => $cost],
                    ['code' => '1000', 'description' => 'Paid for ' . $name, 'credit' => $cost],
                ], $userId);

                $pdo->commit();
                setFlash('success', 'Asset registered and posted to Fixed Assets.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                setFlash('danger', $e->getMessage());
            }
        }
    } elseif (($_POST['action'] ?? '') === 'run_depreciation') {
        $period = $_POST['period'] ?? date('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
            $period = date('Y-m');
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT * FROM finance_assets WHERE business_id = ? AND status = 'Active'");
            $stmt->execute([$businessId]);
            $assets = $stmt->fetchAll();

            $total = 0.0;
            $updated = 0;
            $update = $pdo->prepare("UPDATE finance_assets SET accumulated_depreciation = ?, last_depreciated = ? WHERE id = ? AND business_id = ?");

            foreach ($assets as $asset) {
                if (!empty($asset['last_depreciated']) && $asset['last_depreciated'] >= $period) {
                    continue;
                }
                $purchaseYm = date('Y-m', strtotime($asset['purchase_date']));
                if ($purchaseYm > $period) {
                    continue;
                }

                $startYm = !empty($asset['last_depreciated'])
                    ? date('Y-m', strtotime($asset['last_depreciated'] . '-01 +1 month'))
                    : $purchaseYm;
                if ($startYm > $period) {
                    continue;
                }

                $months = 0;
                $cursor = $startYm;
                while ($cursor <= $period && $months < 120) {
                    $months++;
                    $cursor = date('Y-m', strtotime($cursor . '-01 +1 month'));
                }

                $monthly = round(((float)$asset['cost'] - (float)$asset['salvage_value']) / max(1, (int)$asset['useful_life_months']), 2);
                $remaining = round((float)$asset['cost'] - (float)$asset['salvage_value'] - (float)$asset['accumulated_depreciation'], 2);
                $charge = min(round($monthly * $months, 2), max(0.0, $remaining));

                if ($charge <= 0) {
                    $update->execute([$asset['accumulated_depreciation'], $period, (int)$asset['id'], $businessId]);
                    continue;
                }

                $update->execute([
                    (float)$asset['accumulated_depreciation'] + $charge,
                    $period,
                    (int)$asset['id'],
                    $businessId,
                ]);
                $total += $charge;
                $updated++;
            }

            if ($total > 0) {
                finance_post_journal($pdo, $businessId, date('Y-m-t', strtotime($period . '-01')), 'Depreciation for ' . date('F Y', strtotime($period . '-01')), 'depreciation', null, [
                    ['code' => '6100', 'description' => 'Monthly depreciation ' . $period, 'debit' => round($total, 2)],
                    ['code' => '1590', 'description' => 'Accumulated depreciation ' . $period, 'credit' => round($total, 2)],
                ], $userId);
            }

            $pdo->commit();
            setFlash('success', $updated > 0
                ? 'Depreciation posted for ' . $updated . ' asset(s): ' . formatCurrency($total) . '.'
                : 'Nothing to depreciate for this period.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('danger', $e->getMessage());
        }
    }

    header('Location: assets.php');
    exit();
}

$stmt = $pdo->prepare("SELECT * FROM finance_assets WHERE business_id = ? ORDER BY id DESC");
$stmt->execute([$businessId]);
$assets = $stmt->fetchAll();

$totalCost = 0.0;
$totalAccumulated = 0.0;
foreach ($assets as $asset) {
    $totalCost += (float)$asset['cost'];
    $totalAccumulated += (float)$asset['accumulated_depreciation'];
}
$netBookValue = $totalCost - $totalAccumulated;

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('assets'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Fixed Assets</h1>
        <p class="page-subtitle">Register equipment and property, then post straight-line depreciation each month</p>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <form action="assets.php" method="POST" class="fin-filter">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
            <input type="hidden" name="action" value="run_depreciation">
            <div class="form-group">
                <input type="month" name="period" class="form-control" value="<?php echo date('Y-m'); ?>">
            </div>
            <button type="submit" class="btn btn-secondary">Run Depreciation</button>
        </form>
        <button class="btn btn-primary" data-modal-target="assetModal">Add Asset</button>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card c-cyan">
        <div>
            <div class="stat-title">Total Cost</div>
            <div class="stat-value"><?php echo formatCurrency($totalCost); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
        </div>
    </div>
    <div class="stat-card c-amber">
        <div>
            <div class="stat-title">Accumulated Depreciation</div>
            <div class="stat-value"><?php echo formatCurrency($totalAccumulated); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 18 13.5 8.5 8.5 13.5 1 6"/><polyline points="17 18 23 18 23 12"/></svg>
        </div>
    </div>
    <div class="stat-card c-emerald">
        <div>
            <div class="stat-title">Net Book Value</div>
            <div class="stat-value"><?php echo formatCurrency($netBookValue); ?></div>
        </div>
        <div class="stat-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </div>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Asset</th>
                    <th>Category</th>
                    <th>Purchased</th>
                    <th class="fin-num">Cost</th>
                    <th class="fin-num">Monthly</th>
                    <th class="fin-num">Accumulated</th>
                    <th class="fin-num">Book Value</th>
                    <th>Last Run</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assets)): ?>
                    <tr><td colspan="8" class="fin-empty">No fixed assets registered.</td></tr>
                <?php else: ?>
                    <?php foreach ($assets as $asset):
                        $monthly = round(((float)$asset['cost'] - (float)$asset['salvage_value']) / max(1, (int)$asset['useful_life_months']), 2);
                        $bookValue = (float)$asset['cost'] - (float)$asset['accumulated_depreciation'];
                    ?>
                        <tr>
                            <td><strong><?php echo sanitize($asset['name']); ?></strong></td>
                            <td><?php echo sanitize($asset['category'] ?? '—'); ?></td>
                            <td><?php echo date('M d, Y', strtotime($asset['purchase_date'])); ?></td>
                            <td class="fin-num"><?php echo formatCurrency($asset['cost']); ?></td>
                            <td class="fin-num"><?php echo formatCurrency($monthly); ?></td>
                            <td class="fin-num"><?php echo formatCurrency($asset['accumulated_depreciation']); ?></td>
                            <td class="fin-num"><?php echo formatCurrency($bookValue); ?></td>
                            <td>
                                <?php if ($asset['last_depreciated']): ?>
                                    <span class="badge badge-secondary"><?php echo sanitize($asset['last_depreciated']); ?></span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Not started</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="fin-note">
    Depreciation uses the straight-line method: (cost − salvage value) ÷ useful life in months.
    A run posts one journal entry and stops at the salvage value.
</div>

<div class="modal-backdrop" id="assetModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Register Fixed Asset</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form action="assets.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="add_asset">

                <div class="form-group">
                    <label class="form-label">Asset Name *</label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Delivery van, laptop, warehouse racking" required>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Category</label>
                        <input type="text" name="category" class="form-control" placeholder="e.g. Vehicles">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Purchase Date</label>
                        <input type="date" name="purchase_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>
                <div class="form-grid-3">
                    <div class="form-group">
                        <label class="form-label">Cost *</label>
                        <input type="number" step="0.01" min="0.01" name="cost" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Salvage Value</label>
                        <input type="number" step="0.01" min="0" name="salvage_value" class="form-control" value="0.00">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Life (months)</label>
                        <input type="number" min="1" name="useful_life_months" class="form-control" value="60">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Asset</button>
            </div>
        </form>
    </div>
</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
