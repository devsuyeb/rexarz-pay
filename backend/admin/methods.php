<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers/auth.php';
require_once __DIR__ . '/../includes/helpers/csrf.php';
require_once __DIR__ . '/../includes/helpers/sanitize.php';
require_once __DIR__ . '/../includes/models/payment_method.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $provider = (string)($_POST['provider'] ?? '');
    if (is_valid_provider($provider)) {
        update_payment_method(
            $provider,
            clean_phone((string)($_POST['account_number'] ?? '')),
            (string)($_POST['account_type'] ?? 'send_money'),
            !empty($_POST['is_enabled']),
            trim((string)($_POST['instructions_send_money'] ?? '')),
            trim((string)($_POST['instructions_payment'] ?? ''))
        );
        set_flash('methods_notice', ucfirst($provider) . ' settings saved.');
    }
    redirect('/admin/methods.php');
}

$notice = get_flash('methods_notice');
$admin_title = 'Methods';
require_once __DIR__ . '/includes/header.php';

$methods = get_payment_methods(false);
$csrf = csrf_token();
?>
<div class="page-head">
    <h1>Payment Methods</h1>
</div>

<?php if ($notice !== ''): ?>
    <div class="alert alert-success"><?= e($notice) ?></div>
<?php endif; ?>

<div class="methods-grid">
    <?php foreach ($methods as $m): ?>
        <form method="post" class="card method-card">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="provider" value="<?= e($m['provider']) ?>">

            <div class="method-head">
                <div style="display:flex;align-items:center;gap:10px;">
                    <img src="/assets/img/providers/<?= e($m['provider']) ?>.png" alt="<?= e($m['display_name']) ?>" width="28" height="28" style="background:#fff;padding:3px;border-radius:7px;object-fit:contain;">
                    <h2><?= e($m['display_name']) ?></h2>
                </div>
                <label style="font-size:0.875rem;font-weight:600;display:flex;align-items:center;gap:6px;">
                    <input type="checkbox" name="is_enabled" value="1" <?= (int)$m['is_enabled'] ? 'checked' : '' ?>>
                    Enabled
                </label>
            </div>

            <div class="form-group">
                <label class="form-label">Account Number</label>
                <input class="form-input" type="text" name="account_number" value="<?= e($m['account_number']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label">Account Mode</label>
                <div class="segmented">
                    <label>
                        <input type="radio" name="account_type" value="send_money" <?= $m['account_type'] === 'send_money' ? 'checked' : '' ?>>
                        Send Money
                    </label>
                    <label>
                        <input type="radio" name="account_type" value="payment" <?= $m['account_type'] === 'payment' ? 'checked' : '' ?>>
                        Payment
                    </label>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Send Money Instructions</label>
                <textarea class="form-input" name="instructions_send_money" rows="4"><?= e($m['instructions_send_money']) ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Payment Instructions</label>
                <textarea class="form-input" name="instructions_payment" rows="4"><?= e($m['instructions_payment']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary btn-sm">Save <?= e($m['display_name']) ?></button>
        </form>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
