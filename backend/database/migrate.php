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
