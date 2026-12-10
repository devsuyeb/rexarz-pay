<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/helpers/auth.php';
require_once __DIR__ . '/../../../includes/helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'Method not allowed.', 405);
}

$rawBody = file_get_contents('php://input') ?: '';
require_device_hmac_auth($rawBody);

$input = json_decode($rawBody, true);
if (!is_array($input)) {
    $input = [];
}

$meta = [
    'listener_active' => (bool)($input['listener_active'] ?? true),
    'unsent_count' => max(0, (int)($input['unsent_count'] ?? 0)),
    'battery_unrestricted' => (bool)($input['battery_unrestricted'] ?? false),
];

touch_device_heartbeat($meta);

json_response(true, ['server_time' => time()], 'Pong.');
