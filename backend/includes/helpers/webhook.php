<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/auth.php';

/**
 * Dispatches an HMAC-SHA256 signed webhook to the merchant's callback_url.
 */
function dispatch_payment_webhook(array $payment, string $event): void
{
    $url = trim((string)($payment['callback_url'] ?? ''));
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return;
    }

    $payload = json_encode([
        'event' => $event,
        'payment_token' => $payment['payment_token'],
        'merchant_order_id' => $payment['merchant_order_id'],
        'amount' => (float)$payment['amount'],
        'currency' => $payment['currency'],
        'provider' => $payment['provider'],
        'account_type' => $payment['account_type'],
        'sender_number' => $payment['sender_number'],
        'trx_id' => $payment['trx_id'],
        'status' => $payment['status'],
        'auto_deliver' => (bool)$payment['auto_deliver'],
        'paid_at' => $payment['paid_at'],
        'metadata' => $payment['metadata'] ? json_decode((string)$payment['metadata'], true) : null,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if ($payload === false) {
        return;
    }

    $secret = get_setting('merchant_webhook_secret');
    $timestamp = (string)time();
    $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

    $ch = curl_init($url);
    if ($ch === false) {
        return;
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-Gateway-Event: ' . $event,
            'X-Gateway-Timestamp: ' . $timestamp,
            'X-Gateway-Signature: ' . $signature,
        ],
    ]);

    curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $pdo = get_db();
    $stmt = $pdo->prepare('UPDATE payments SET webhook_sent_at = NOW(), webhook_status = ? WHERE id = ?');
    $stmt->execute([$httpCode > 0 ? $httpCode : null, $payment['id']]);
}
