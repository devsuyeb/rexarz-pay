<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/helpers/csrf.php';
require_once __DIR__ . '/../../../includes/helpers/response.php';
require_once __DIR__ . '/../../../includes/models/payment.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'Method not allowed.', 405);
}

$input = read_json_body();
if (empty($input)) {
    $input = $_POST;
}

if (!verify_csrf($input['csrf_token'] ?? null)) {
    json_response(false, null, 'Invalid CSRF token. Refresh the page and try again.', 403);
}

$token = trim((string)($input['payment_token'] ?? ''));
$provider = trim((string)($input['provider'] ?? ''));
$senderNumber = trim((string)($input['sender_number'] ?? ''));
$trxId = trim((string)($input['trx_id'] ?? ''));

$result = submit_customer_payment($token, $provider, $senderNumber, $trxId);
if (!$result['ok']) {
    json_response(false, null, $result['message'], 422);
}

$payment = $result['payment'];
json_response(true, [
    'payment_token' => $payment['payment_token'],
    'status' => $payment['status'],
    'matched' => $result['matched'],
    'verification_expires_at' => $payment['verification_expires_at'],
    'paid_at' => $payment['paid_at'],
    'delivered_at' => $payment['delivered_at'],
    'return_url' => $payment['return_url'],
]);
