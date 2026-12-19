<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/helpers/auth.php';
require_once __DIR__ . '/../../../includes/helpers/response.php';
require_once __DIR__ . '/../../../includes/models/payment.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'Method not allowed.', 405);
}

$rawBody = file_get_contents('php://input') ?: '';
$device = require_device_hmac_auth($rawBody);

$input = json_decode($rawBody, true);
if (!is_array($input)) {
    $input = [];
}

if (!$device['is_sandbox']) {
    $meta = [
        'listener_active' => (bool)($input['listener_active'] ?? true),
        'unsent_count' => max(0, (int)($input['unsent_count'] ?? 0)),
        'battery_unrestricted' => (bool)($input['battery_unrestricted'] ?? false),
    ];
    touch_device_heartbeat($meta);
}

expire_overdue_payments();

$pdo = get_db();
$stmt = $pdo->prepare(
    "SELECT id, merchant_order_id, amount, provider, trx_id, status, verified_by
     FROM payments
     WHERE sandbox_scope = ? AND status IN ('pending_verification', 'manual_review', 'paid')
     ORDER BY id DESC
     LIMIT 15"
);
$stmt->execute([$device['sandbox_id']]);
$recentOrders = $stmt->fetchAll();

json_response(true, [
    'server_time' => time(),
    'recent_orders' => $recentOrders,
], 'Pong.');
