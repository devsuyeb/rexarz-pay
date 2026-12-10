<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/helpers/auth.php';
require_once __DIR__ . '/../../../includes/helpers/response.php';
require_once __DIR__ . '/../../../includes/models/payment.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'Method not allowed.', 405);
}

require_merchant_api_auth();

$input = read_json_body();
$orderId = trim((string)($input['merchant_order_id'] ?? ''));
$amount = (float)($input['amount'] ?? 0);

if ($orderId === '' || $amount <= 0) {
    json_response(false, null, 'merchant_order_id and positive amount are required.', 422);
}

$payment = create_payment_session($input);

json_response(true, [
    'payment_token' => $payment['payment_token'],
    'merchant_order_id' => $payment['merchant_order_id'],
    'amount' => (float)$payment['amount'],
    'currency' => $payment['currency'],
    'status' => $payment['status'],
    'checkout_url' => APP_URL . '/pay.php?token=' . $payment['payment_token'],
], 'Payment session created.', 201);
