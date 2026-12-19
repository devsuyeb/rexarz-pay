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
    json_response(false, null, 'Invalid JSON body.', 400);
}

$paymentId = (int)($input['payment_id'] ?? 0);
$action = (string)($input['action'] ?? '');

if ($paymentId <= 0 || !in_array($action, ['approve', 'reject'], true)) {
    json_response(false, null, 'Valid payment_id and action (approve|reject) required.', 422);
}

$approve = $action === 'approve';
$note = $approve ? 'Manually verified from Rexarz Pay app' : 'Rejected from Rexarz Pay app';
$res = admin_verify_payment($paymentId, $approve, $note, $device['sandbox_id']);

if (!$res['ok']) {
    json_response(false, null, $res['message'], 422);
}

json_response(true, $res['payment'], $approve ? 'Payment approved.' : 'Payment rejected.');
