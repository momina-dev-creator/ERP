<?php
/**
 * Dizoora ERP - Chart of Accounts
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
        header('Location: accounts.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    $validTypes = ['Asset', 'Liability', 'Equity', 'Income', 'Expense'];

    if ($action === 'add') {
        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? '';

        if ($code === '' || $name === '' || !in_array($type, $validTypes, true)) {
            setFlash('danger', 'Account code, name and type are required.');
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO finance_accounts (business_id, code, name, type, subtype, is_system)
                    VALUES (?, ?, ?, ?, NULL, 0)");
                $stmt->execute([$businessId, $code, $name, $type]);
                setFlash('success', 'Account ' . $code . ' - ' . $name . ' added.');
            } catch (PDOException $e) {
                setFlash('danger', 'That account code already exists.');
            }
        }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM finance_accounts WHERE id = ? AND business_id = ?");
        $stmt->execute([$id, $businessId]);
        $account = $stmt->fetch();

        if (!$account) {
            setFlash('danger', 'Account not found.');
        } elseif ($code === '' || $name === '' || !in_array($type, $validTypes, true)) {
            setFlash('danger', 'Account code, name and type are required.');
        } else {
            if ($account['is_system']) {
                $code = $account['code'];
                $type = $account['type'];
            }
            try {
                $stmt = $pdo->prepare("UPDATE finance_accounts SET code = ?, name = ?, type = ? WHERE id = ? AND business_id = ?");
                $stmt->execute([$code, $name, $type, $id, $businessId]);
                setFlash('success', 'Account updated.');
            } catch (PDOException $e) {
                setFlash('danger', 'That account code already exists.');
            }
        }
    } elseif ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT is_active, is_system FROM finance_accounts WHERE id = ? AND business_id = ?");
        $stmt->execute([$id, $businessId]);
        $account = $stmt->fetch();
        if ($account && !$account['is_system']) {
            $pdo->prepare("UPDATE finance_accounts SET is_active = ? WHERE id = ? AND business_id = ?")
                ->execute([$account['is_active'] ? 0 : 1, $id, $businessId]);
            setFlash('success', 'Account status changed.');
        } else {
            setFlash('danger', 'System accounts cannot be deactivated.');
        }
    }

    header('Location: accounts.php');
    exit();
}

$accounts = finance_accounts($pdo, $businessId);
$balances = finance_balances($pdo, $businessId);
$typeBadge = [
    'Asset' => 'badge-info',
    'Liability' => 'badge-warning',
    'Equity' => 'badge-secondary',
    'Income' => 'badge-success',
    'Expense' => 'badge-danger',
];

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">
<link rel="stylesheet" href="finance_theme.css?v=<?php echo filemtime(__DIR__ . '/finance_theme.css'); ?>">

<div class="dash t-emerald">

<?php finance_nav('accounts'); ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Chart of Accounts</h1>
        <p class="page-subtitle">The ledger behind every sale, purchase, expense and payment</p>
    </div>
    <div>
        <button class="btn btn-primary" data-modal-target="accountModal">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            New Account
        </button>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Account Name</th>
                    <th>Type</th>
                    <th class="fin-num">Current Balance</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($accounts)): ?>
                    <tr><td colspan="6" class="fin-empty">No accounts yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($accounts as $account):
                        $balance = finance_signed($balances[(int)$account['id']] ?? ['debit' => 0, 'credit' => 0], $account['type']);
                    ?>
                        <tr>
                            <td><code><?php echo sanitize($account['code']); ?></code></td>
                            <td>
                                <strong><?php echo sanitize($account['name']); ?></strong>
                                <?php if ($account['is_system']): ?>
                                    <span class="badge badge-secondary" style="margin-left: 6px;">System</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?php echo $typeBadge[$account['type']] ?? 'badge-secondary'; ?>"><?php echo sanitize($account['type']); ?></span></td>
                            <td class="fin-num fin-num-wide <?php echo $balance < 0 ? 'fin-neg' : ''; ?>"><?php echo formatCurrency($balance); ?></td>
                            <td>
                                <?php if ($account['is_active']): ?>
                                    <span class="badge badge-success">Active</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='openAccount(<?php echo htmlspecialchars(json_encode($account), ENT_QUOTES, "UTF-8"); ?>)'>Edit</button>
                                <?php if (!$account['is_system']): ?>
                                    <form action="accounts.php" method="POST" class="fin-inline-form">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?php echo (int)$account['id']; ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm"><?php echo $account['is_active'] ? 'Disable' : 'Enable'; ?></button>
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

<div class="fin-note">
    System accounts are locked. They receive automatic postings from sales, purchases, expenses, payments and credit notes.
    Add your own accounts (rent, salaries, marketing) to report them separately.
</div>

<div class="modal-backdrop" id="accountModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="accountModalTitle">New Account</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form action="accounts.php" method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="accountAction" value="add">
                <input type="hidden" name="id" id="accountId" value="">

                <div class="form-group">
                    <label class="form-label">Account Code *</label>
                    <input type="text" name="code" id="accountCode" class="form-control" placeholder="e.g. 6200" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Account Name *</label>
                    <input type="text" name="name" id="accountName" class="form-control" placeholder="e.g. Rent Expense" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Type *</label>
                    <select name="type" id="accountType" class="form-control">
                        <option value="Asset">Asset</option>
                        <option value="Liability">Liability</option>
                        <option value="Equity">Equity</option>
                        <option value="Income">Income</option>
                        <option value="Expense">Expense</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Account</button>
            </div>
        </form>
    </div>
</div>

</div><!-- /.dash -->

<script>
function openAccount(account) {
    document.getElementById('accountModalTitle').innerText = 'Edit Account';
    document.getElementById('accountAction').value = 'update';
    document.getElementById('accountId').value = account.id;
    document.getElementById('accountCode').value = account.code;
    document.getElementById('accountName').value = account.name;
    document.getElementById('accountType').value = account.type;
    document.getElementById('accountCode').readOnly = !!parseInt(account.is_system, 10);
    document.getElementById('accountModal').classList.add('show');
    document.body.style.overflow = 'hidden';
}
document.getElementById('accountModal').addEventListener('click', function (event) {
    if (event.target === this) {
        document.getElementById('accountCode').readOnly = false;

        document.getElementById('accountAction').value = 'add';
        document.getElementById('accountId').value = '';
        document.getElementById('accountCode').value = '';
        document.getElementById('accountName').value = '';
        document.getElementById('accountModalTitle').innerText = 'New Account';
    }
});
document.querySelectorAll('[data-modal-target="accountModal"]').forEach(function (button) {
    button.addEventListener('click', function () {
        document.getElementById('accountModalTitle').innerText = 'New Account';
        document.getElementById('accountAction').value = 'add';
        document.getElementById('accountId').value = '';
        document.getElementById('accountCode').value = '';
        document.getElementById('accountName').value = '';
        document.getElementById('accountCode').readOnly = false;

    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
