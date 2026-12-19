<?php
declare(strict_types=1);

/**
 * Standalone database migration & initial seed runner.
 * Usage: php database/migrate.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/database.php';

$pdo = get_db();
$sql = file_get_contents(__DIR__ . '/schema.sql');
if ($sql === false) {
    fwrite(STDERR, "Failed to read schema.sql\n");
    exit(1);
}

$pdo->exec($sql);
echo "[OK] Schema applied.\n";

// Idempotent upgrade for existing installations missing sandbox_scope
$hasPaymentScope = $pdo->query("SHOW COLUMNS FROM payments LIKE 'sandbox_scope'")->fetch();
if (!$hasPaymentScope) {
    $pdo->exec("ALTER TABLE payments ADD COLUMN sandbox_scope BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER id");
    $pdo->exec("ALTER TABLE payments DROP INDEX uniq_paid_provider_trx, ADD UNIQUE KEY uniq_paid_provider_trx (sandbox_scope, provider, trx_id)");
    echo "[OK] Upgraded payments table with sandbox_scope.\n";
}
$hasSmsScope = $pdo->query("SHOW COLUMNS FROM sms_transactions LIKE 'sandbox_scope'")->fetch();
if (!$hasSmsScope) {
    $pdo->exec("ALTER TABLE sms_transactions ADD COLUMN sandbox_scope BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER id");
    $pdo->exec("ALTER TABLE sms_transactions DROP INDEX uniq_provider_trx, ADD UNIQUE KEY uniq_provider_trx (sandbox_scope, provider, trx_id)");
    $pdo->exec("ALTER TABLE sms_transactions DROP INDEX idx_status_provider, ADD KEY idx_status_provider (sandbox_scope, status, provider, amount)");
    echo "[OK] Upgraded sms_transactions table with sandbox_scope.\n";
}

// Seed admin user if none exists
$adminUser = env_val('ADMIN_USERNAME', 'admin');
$adminPass = env_val('ADMIN_PASSWORD', 'changeme123');
$stmt = $pdo->prepare('SELECT id FROM admin_users WHERE username = ? LIMIT 1');
$stmt->execute([$adminUser]);
if (!$stmt->fetch()) {
    $insert = $pdo->prepare('INSERT INTO admin_users (username, password_hash) VALUES (?, ?)');
    $insert->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT)]);
    echo "[OK] Seeded admin user: {$adminUser}\n";
}

// Seed runtime settings from .env if missing
$defaults = [
    'merchant_api_key' => env_val('MERCHANT_API_KEY', 'mk_live_' . bin2hex(random_bytes(16))),
    'merchant_webhook_secret' => env_val('MERCHANT_WEBHOOK_SECRET', 'whsec_' . bin2hex(random_bytes(16))),
    'device_key' => env_val('DEVICE_KEY', 'dev_' . bin2hex(random_bytes(8))),
    'device_secret' => env_val('DEVICE_SECRET', 'ds_' . bin2hex(random_bytes(20))),
];

$seedSetting = $pdo->prepare('INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (?, ?)');
foreach ($defaults as $k => $v) {
    $seedSetting->execute([$k, $v]);
}
echo "[OK] Settings verified.\n";
