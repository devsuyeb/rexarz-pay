<?php
/**
 * Example: Verify incoming webhook from BD MFS Gateway and trigger auto-delivery.
 */
$webhookSecret = 'whsec_your_webhook_secret';

$rawBody = file_get_contents('php://input') ?: '';
$timestamp = $_SERVER['HTTP_X_GATEWAY_TIMESTAMP'] ?? '';
$signature = $_SERVER['HTTP_X_GATEWAY_SIGNATURE'] ?? '';
$event = $_SERVER['HTTP_X_GATEWAY_EVENT'] ?? '';

if (!ctype_digit($timestamp) || abs(time() - (int)$timestamp) > 300) {
    http_response_code(401);
    exit('Timestamp expired');
}

$expectedSig = hash_hmac('sha256', $timestamp . '.' . $rawBody, $webhookSecret);
if (!hash_equals($expectedSig, strtolower($signature))) {
    http_response_code(401);
    exit('Invalid signature');
}

$data = json_decode($rawBody, true);
if (!is_array($data)) {
    http_response_code(400);
    exit('Invalid JSON');
}

if ($event === 'payment.paid' && ($data['status'] ?? '') === 'paid') {
    $orderId = $data['merchant_order_id'];
    // TODO: Mark $orderId as paid in your store database and deliver product if $data['auto_deliver'] is true.
}

http_response_code(200);
echo 'OK';
