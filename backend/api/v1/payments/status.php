<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/helpers/response.php';
require_once __DIR__ . '/../../../includes/models/payment.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(false, null, 'Method not allowed.', 405);
}

$token = trim((string)($_GET['token'] ?? ''));
if ($token === '') {
    json_response(false, null, 'Payment token is required.', 422);
}

$payment = get_payment_by_token($token);
if (!$payment) {
    json_response(false, null, 'Payment not found.', 404);
}

json_response(true, [
    'payment_token' => $payment['payment_token'],
    'merchant_order_id' => $payment['merchant_order_id'],
    'amount' => (float)$payment['amount'],
    'currency' => $payment['currency'],
    'provider' => $payment['provider'],
    'account_type' => $payment['account_type'],
    'status' => $payment['status'],
    'verification_expires_at' => $payment['verification_expires_at'],
    'paid_at' => $payment['paid_at'],
    'delivered_at' => $payment['delivered_at'],
    'return_url' => $payment['return_url'],
]);
