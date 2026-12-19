<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/helpers/auth.php';
require_once __DIR__ . '/../../../includes/helpers/response.php';
require_once __DIR__ . '/../../../includes/models/sms_log.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'Method not allowed.', 405);
}

$rawBody = file_get_contents('php://input') ?: '';
$device = require_device_hmac_auth($rawBody);

$input = json_decode($rawBody, true);
if (!is_array($input)) {
    json_response(false, null, 'Invalid JSON body.', 400);
}

$result = ingest_sms_transaction($input, $device['sandbox_id']);
if (!$result['ok']) {
    json_response(false, null, $result['message'], 422);
}

json_response(true, $result, $result['matched'] ? 'SMS ingested and matched.' : 'SMS ingested.');
