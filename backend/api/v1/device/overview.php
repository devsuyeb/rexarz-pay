<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/helpers/auth.php';
require_once __DIR__ . '/../../../includes/helpers/response.php';
require_once __DIR__ . '/../../../includes/models/payment.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(false, null, 'Method not allowed.', 405);
}

$query = $_SERVER['QUERY_STRING'] ?? '';
$device = require_device_hmac_auth($query);

expire_overdue_payments();
$pdo = get_db();
$scope = $device['sandbox_id'];

$payStmt = $pdo->prepare(
    "SELECT id, payment_token, merchant_order_id, amount, currency, provider, account_type,
            sender_number, trx_id, status, verified_by, created_at, paid_at
     FROM payments
     WHERE sandbox_scope = ? AND status != 'awaiting_payment'
     ORDER BY id DESC
     LIMIT 60"
);
$payStmt->execute([$scope]);
$payments = $payStmt->fetchAll();

$smsStmt = $pdo->prepare(
    "SELECT provider, trx_id, status FROM sms_transactions WHERE sandbox_scope = ? ORDER BY id DESC LIMIT 100"
);
$smsStmt->execute([$scope]);
$matchedTrx = $smsStmt->fetchAll();

json_response(true, [
    'payments' => $payments,
    'sms_statuses' => $matchedTrx,
]);
