<?php
/**
 * Dizoora ERP - Workspace settings (shared by product and service).
 *
 * The wrapper page must set $pdo, $businessId, $businessType and $userId,
 * then include this file.
 */

require_once __DIR__ . '/../finance/finance_bootstrap.php';
require_once __DIR__ . '/roles.php';

$businessId = (int)$businessId;
$userId = (int)$userId;
$businessType = $_SESSION['business_type'] ?? 'product';
$role = current_role();

$stmt = $pdo->prepare('SELECT * FROM businesses WHERE id = ? LIMIT 1');
$stmt->execute([$businessId]);
$business = $stmt->fetch();

$stmt = $pdo->prepare('SELECT id, name, email, password FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$business || !$user) {
    setFlash('danger', 'The workspace details could not be loaded. Sign in again.');
    header('Location: ../login.php');
    exit();
}

$finance = finance_settings($pdo, $businessId);
$csrfToken = generateCSRFToken();
$role = current_role();
$roleLabel = role_label($businessType, $role);
$canManageBusiness = in_array($role, ['owner', 'manager'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security check failed. Try again.');
        header('Location: settings.php');
        exit();
    }

    $action = $_POST['action'] ?? '';

    try {
        if (!$canManageBusiness && in_array($action, ['save_profile', 'save_finance'], true)) {
            throw new RuntimeException('Only the owner or manager can change business details.');
        }

        if ($action === 'save_profile') {
            $name = trim($_POST['business_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $address = trim($_POST['address'] ?? '');

            if ($name === '' || $phone === '' || $address === '') {
                throw new RuntimeException('Business name, phone and address are required.');
            }
            if (mb_strlen($name) > 150 || mb_strlen($phone) > 50) {
                throw new RuntimeException('The business name or phone is too long.');
            }

            $logoPath = $business['logo'];
            if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
                $fileName = $_FILES['logo']['name'];
                $fileSize = (int)$_FILES['logo']['size'];
                $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'svg'], true)) {
                    throw new RuntimeException('Logo must be a PNG, JPG, WEBP or SVG file.');
                }
                if ($fileSize > 5 * 1024 * 1024) {
                    throw new RuntimeException('The logo is larger than 5 MB.');
                }
                $uploadDir = __DIR__ . '/../uploads/logos/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $newFileName = 'logo_' . uniqid() . '_' . md5(time() . $fileName) . '.' . $extension;
                if (!move_uploaded_file($_FILES['logo']['tmp_name'], $uploadDir . $newFileName)) {
                    throw new RuntimeException('The logo could not be saved.');
                }
                $logoPath = 'uploads/logos/' . $newFileName;
            }

            $pdo->prepare('UPDATE businesses SET business_name = ?, phone = ?, address = ?, logo = ? WHERE id = ?')
                ->execute([$name, $phone, $address, $logoPath, $businessId]);

            $_SESSION['business_name'] = $name;
            $_SESSION['business_logo'] = $logoPath;
            setFlash('success', 'Business profile updated.');
        } elseif ($action === 'save_finance') {
            $taxLabel = trim($_POST['tax_label'] ?? '');
            $taxRate = (float)($_POST['tax_rate'] ?? 0);
            $taxNumber = trim($_POST['tax_number'] ?? '');

            if ($taxLabel === '') {
                throw new RuntimeException('Enter a tax label, for example Sales Tax or GST.');
            }
            if (mb_strlen($taxLabel) > 24) {
                throw new RuntimeException('The tax label must be 24 characters or less.');
            }
            if ($taxRate < 0 || $taxRate > 100) {
                throw new RuntimeException('Tax rate must be between 0 and 100.');
            }
            if (mb_strlen($taxNumber) > 60) {
                throw new RuntimeException('The tax number must be 60 characters or less.');
            }

            $pdo->prepare('INSERT INTO finance_settings (business_id, tax_label, tax_rate, tax_number)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE tax_label = VALUES(tax_label), tax_rate = VALUES(tax_rate), tax_number = VALUES(tax_number)')
                ->execute([$businessId, $taxLabel, $taxRate, $taxNumber !== '' ? $taxNumber : null]);
            setFlash('success', 'Tax and finance defaults updated.');
        } elseif ($action === 'save_account') {
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');

            if ($name === '') {
                throw new RuntimeException('Enter your name.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid email address.');
            }

            $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
            $stmt->execute([$email, $userId]);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException('Another account already uses this email address.');
            }

            $pdo->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')
                ->execute([$name, $email, $userId]);

            $_SESSION['user_name'] = $name;
            $_SESSION['user_email'] = $email;
            setFlash('success', 'Account details updated.');
        } elseif ($action === 'save_password') {
            $current = (string)($_POST['current_password'] ?? '');
            $new = (string)($_POST['new_password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');
            $stored = (string)$user['password'];

            if ($current === '' || $new === '' || $confirm === '') {
                throw new RuntimeException('Fill in the current password and the new password twice.');
            }
            if (strlen($new) < 8) {
                throw new RuntimeException('The new password must have at least 8 characters.');
            }
            if ($new !== $confirm) {
                throw new RuntimeException('The two new passwords do not match.');
            }

            $ok = password_verify($current, $stored);
            if (!$ok) {
                $info = password_get_info($stored);
                // Old accounts may still hold a plain password. Accept it once and
                // store a proper hash from now on.
                if (empty($info['algo'])) {
                    $ok = hash_equals($stored, $current);
                }
            }
            if (!$ok) {
                throw new RuntimeException('The current password is not correct.');
            }

            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
            setFlash('success', 'Password changed.');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    header('Location: settings.php');
    exit();
}

$dashClass = $businessType === 'service' ? 'dash t-teal' : 'dash';
$logoFile = !empty($business['logo']) ? __DIR__ . '/../' . $business['logo'] : '';

include __DIR__ . '/header.php';
?>
<link rel="stylesheet" href="../product/product_theme.css?v=<?php echo filemtime(__DIR__ . '/../product/product_theme.css'); ?>">

<div class="<?php echo $dashClass; ?>">

<div class="page-header">
    <div>
        <h1 class="page-title">Settings</h1>
        <p class="page-subtitle">Business profile, tax defaults and your login details</p>
    </div>
    <div class="btn-row">
        <a href="setup.php" class="btn btn-secondary">Setup Guide</a>
    </div>
</div>

<div class="grid-2col">

    <?php if ($canManageBusiness): ?>
    <div class="card" style="padding:16px;">
        <h3 class="card-title" style="margin:0 0 12px;">Business Profile</h3>
        <p class="muted" style="margin:0 0 12px;font-size:.8rem;">These details show in the header and on printed documents.</p>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
            <input type="hidden" name="action" value="save_profile">

            <div style="display:flex;align-items:center;gap:14px;margin-bottom:14px;">
                <?php if ($business['logo'] && $logoFile !== '' && file_exists($logoFile)): ?>
                    <img src="../<?php echo sanitize($business['logo']); ?>" alt="Business logo"
                        style="width:64px;height:64px;object-fit:contain;border:1px solid #E2E8F0;border-radius:8px;background:#FFFFFF;padding:4px;">
                <?php else: ?>
                    <div style="width:64px;height:64px;border:1px dashed #CBD5E1;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:1.4rem;font-weight:800;color:#0D9488;background:#F0FDFA;">
                        <?php echo strtoupper(substr($business['business_name'], 0, 1)); ?>
                    </div>
                <?php endif; ?>
                <div style="flex:1;min-width:0;">
                    <label class="form-label" for="logo">Change Logo</label>
                    <input type="file" id="logo" name="logo" class="form-control" accept="image/png, image/jpeg, image/webp, image/svg+xml">
                    <div class="muted" style="font-size:.72rem;margin-top:3px;">PNG, JPG, WEBP or SVG. Maximum 5 MB.</div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="business_name">Business Name *</label>
                <input type="text" id="business_name" name="business_name" class="form-control" maxlength="150"
                    value="<?php echo sanitize($business['business_name']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="phone">Phone *</label>
                <input type="text" id="phone" name="phone" class="form-control" maxlength="50"
                    value="<?php echo sanitize($business['phone']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="address">Address *</label>
                <textarea id="address" name="address" class="form-control" rows="3" required><?php echo sanitize($business['address']); ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Save Profile</button>
        </form>
    </div>
    <?php endif; ?>

    <div style="grid-column: <?php echo $canManageBusiness ? 'auto' : '1 / -1'; ?>;">
        <?php if ($canManageBusiness): ?>
        <div class="card" style="padding:16px;margin-bottom:14px;">
            <h3 class="card-title" style="margin:0 0 12px;">Tax &amp; Finance</h3>
            <p class="muted" style="margin:0 0 12px;font-size:.8rem;">New invoices, quotes and contracts use this tax rate by default.</p>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="save_finance">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="tax_label">Tax Label *</label>
                        <input type="text" id="tax_label" name="tax_label" class="form-control" maxlength="24"
                            value="<?php echo sanitize($finance['tax_label']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="tax_rate">Rate (%)</label>
                        <input type="number" id="tax_rate" name="tax_rate" class="form-control" min="0" max="100" step="0.001"
                            value="<?php echo (float)$finance['tax_rate']; ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="tax_number">Tax Registration Number</label>
                    <input type="text" id="tax_number" name="tax_number" class="form-control" maxlength="60"
                        value="<?php echo sanitize($finance['tax_number'] ?? ''); ?>" placeholder="Optional">
                </div>

                <button type="submit" class="btn btn-primary">Save Tax Settings</button>
            </form>
        </div>
        <?php endif; ?>

        <div class="card" style="padding:16px;margin-bottom:14px;">
            <h3 class="card-title" style="margin:0 0 12px;">Account</h3>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="save_account">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="name">Your Name *</label>
                        <input type="text" id="name" name="name" class="form-control" maxlength="100"
                            value="<?php echo sanitize($user['name']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="email">Email *</label>
                        <input type="email" id="email" name="email" class="form-control" maxlength="150"
                            value="<?php echo sanitize($user['email']); ?>" required>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Workspace Type</label>
                        <input type="text" class="form-control" value="<?php echo ucfirst($businessType); ?> workspace" readonly>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Your Role</label>
                        <input type="text" class="form-control" value="<?php echo sanitize($roleLabel); ?>" readonly>
                    </div>
                </div>
                <div class="muted" style="font-size:.72rem;margin-bottom:8px;">The owner can change your role.</div>

                <button type="submit" class="btn btn-primary">Save Account</button>
            </form>
        </div>

        <div class="card" style="padding:16px;">
            <h3 class="card-title" style="margin:0 0 12px;">Change Password</h3>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="save_password">

                <div class="form-group">
                    <label class="form-label" for="current_password">Current Password *</label>
                    <input type="password" id="current_password" name="current_password" class="form-control" autocomplete="current-password" required>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="new_password">New Password *</label>
                        <input type="password" id="new_password" name="new_password" class="form-control" minlength="8" autocomplete="new-password" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="confirm_password">Repeat New Password *</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="8" autocomplete="new-password" required>
                    </div>
                </div>

                <div class="muted" style="font-size:.72rem;margin-bottom:8px;">Use at least 8 characters.</div>
                <button type="submit" class="btn btn-primary">Change Password</button>
            </form>
        </div>
    </div>

</div>

</div><!-- /.dash -->

<?php include __DIR__ . '/footer.php'; ?>
