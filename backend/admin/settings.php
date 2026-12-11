<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers/auth.php';
require_once __DIR__ . '/../includes/helpers/csrf.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? null)) {
    if (!empty($_POST['rotate_merchant'])) {
        set_setting('merchant_api_key', 'mk_live_' . bin2hex(random_bytes(16)));
        set_setting('merchant_webhook_secret', 'whsec_' . bin2hex(random_bytes(16)));
        set_flash('settings_notice', 'Merchant API credentials rotated.');
    } elseif (!empty($_POST['rotate_device'])) {
        set_setting('device_key', 'dev_' . bin2hex(random_bytes(8)));
        set_setting('device_secret', 'ds_' . bin2hex(random_bytes(20)));
        set_flash('settings_notice', 'Android device credentials rotated.');
    }
    redirect('/admin/settings.php');
}

$notice = get_flash('settings_notice');
$admin_title = 'API & App';
require_once __DIR__ . '/includes/header.php';

$merchantKey = get_setting('merchant_api_key');
$webhookSecret = get_setting('merchant_webhook_secret');
$deviceKey = get_setting('device_key');
$deviceSecret = get_setting('device_secret');

$androidConfig = json_encode([
    'server_url' => APP_URL,
    'device_key' => $deviceKey,
    'device_secret' => $deviceSecret,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

$csrf = csrf_token();
$deviceStatus = get_device_connection_status();
?>
<div class="page-head">
    <div style="display:flex;align-items:center;flex-wrap:wrap;gap:10px;">
        <h1>API &amp; Android App</h1>
        <span class="badge badge-<?= e($deviceStatus['badge_class']) ?>">
            <?= e($deviceStatus['label']) ?> · <?= e($deviceStatus['ago']) ?>
        </span>
    </div>
</div>

<?php if ($notice !== ''): ?>
    <div class="alert alert-success"><?= e($notice) ?></div>
<?php endif; ?>

<section class="card section-card">
    <h2 class="section-title">Merchant Integration Keys</h2>
    <div class="form-group">
        <label class="form-label">API Key (X-API-Key)</label>
        <div class="code-block"><?= e($merchantKey) ?></div>
    </div>
    <div class="form-group">
        <label class="form-label">Webhook Secret (HMAC-SHA256)</label>
        <div class="code-block"><?= e($webhookSecret) ?></div>
    </div>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <button type="submit" name="rotate_merchant" value="1" class="btn btn-secondary btn-sm">Rotate Merchant Keys</button>
    </form>
</section>

<section class="card section-card">
    <h2 class="section-title">Android SMS Collector Config</h2>
    <div class="form-group">
        <label class="form-label">Ingest Endpoint</label>
        <div class="code-block"><?= e(APP_URL . '/api/v1/sms/ingest.php') ?></div>
    </div>
    <div class="form-group">
        <label class="form-label">Pairing JSON (Paste in Android App)</label>
        <pre class="code-block" id="pairingJson"><?= e($androidConfig) ?></pre>
    </div>
    <div class="action-row">
        <button type="button" class="btn btn-primary btn-sm" data-copy="<?= e($androidConfig) ?>">Copy Pairing JSON</button>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <button type="submit" name="rotate_device" value="1" class="btn btn-secondary btn-sm">Rotate Device Keys</button>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
