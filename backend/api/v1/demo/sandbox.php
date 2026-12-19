<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/helpers/auth.php';
require_once __DIR__ . '/../../../includes/helpers/csrf.php';
require_once __DIR__ . '/../../../includes/helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'Method not allowed.', 405);
}

$input = read_json_body();
if (empty($input)) {
    $input = $_POST;
}

if (!verify_csrf($input['csrf_token'] ?? null)) {
    json_response(false, null, 'Session expired. Refresh the page and try again.', 403);
}

$forceNew = !empty($input['force_new']);
$sandbox = get_or_create_sandbox_session($forceNew);

$pairingJson = json_encode([
    'server_url' => APP_URL,
    'device_key' => $sandbox['device_key'],
    'device_secret' => $sandbox['device_secret'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

$remaining = max(0, strtotime((string)$sandbox['expires_at']) - time());

json_response(true, [
    'device_key' => $sandbox['device_key'],
    'expires_at' => $sandbox['expires_at'],
    'remaining_seconds' => $remaining,
    'pairing_json' => $pairingJson,
], '1-hour sandbox pairing ready.');
