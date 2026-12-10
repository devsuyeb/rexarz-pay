<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers/auth.php';
require_once __DIR__ . '/../includes/helpers/csrf.php';
require_once __DIR__ . '/../includes/helpers/response.php';
require_once __DIR__ . '/../includes/models/payment.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'Method not allowed.', 405);
}

if (!is_admin_logged_in()) {
    json_response(false, null, 'Unauthorized.', 401);
}

$input = read_json_body();
if (!verify_csrf($input['csrf_token'] ?? null)) {
    json_response(false, null, 'Invalid CSRF token.', 403);
}

$action = (string)($input['action'] ?? '');
$paymentId = (int)($input['payment_id'] ?? 0);

if ($action === 'approve_payment' && $paymentId > 0) {
    $res = admin_verify_payment($paymentId, true, 'Manually approved by admin');
    if (!$res['ok']) {
        json_response(false, null, $res['message'], 422);
    }
    json_response(true, $res['payment'], 'Payment approved.');
}

if ($action === 'reject_payment' && $paymentId > 0) {
    $res = admin_verify_payment($paymentId, false, 'Rejected by admin');
    if (!$res['ok']) {
        json_response(false, null, $res['message'], 422);
    }
    json_response(true, $res['payment'], 'Payment rejected.');
}

json_response(false, null, 'Unsupported action.', 400);
