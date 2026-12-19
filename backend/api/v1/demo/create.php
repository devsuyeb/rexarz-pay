<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/helpers/auth.php';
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
    json_response(false, null, 'Session expired. Refresh the page and try again.', 403);
}

ensure_session();
$now = time();
$lastDemoAt = (int)($_SESSION['last_demo_created_at'] ?? 0);
if (($now - $lastDemoAt) < 4) {
    json_response(false, null, 'Please wait a moment before creating another demo.', 429);
}

$amount = round((float)($input['amount'] ?? 10), 2);
if ($amount < 1 || $amount > 10000) {
    $amount = 10.00;
}

$sandbox = get_or_create_sandbox_session(false);

$payment = create_payment_session([
    'sandbox_scope' => (int)$sandbox['id'],
    'merchant_order_id' => 'SANDBOX-' . random_int(1000, 9999),
    'amount' => $amount,
    'auto_deliver' => true,
    'return_url' => APP_URL . '/#demo',
]);

$_SESSION['last_demo_created_at'] = $now;

json_response(true, [
    'payment_token' => $payment['payment_token'],
    'merchant_order_id' => $payment['merchant_order_id'],
    'amount' => (float)$payment['amount'],
    'checkout_url' => '/pay.php?token=' . $payment['payment_token'],
], 'Demo session created.', 201);
