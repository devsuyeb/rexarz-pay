<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/sanitize.php';
require_once __DIR__ . '/../helpers/webhook.php';
require_once __DIR__ . '/payment.php';

/**
 * Ingests a parsed SMS from the Android app and attempts to match any pending_verification order.
 */
function ingest_sms_transaction(array $input, int $sandboxScope = 0): array
{
    $provider = strtolower(trim((string)($input['provider'] ?? '')));
    $trxId = clean_trx((string)($input['trx_id'] ?? ''));
    $amount = round((float)($input['amount'] ?? 0), 2);
    $senderNumber = isset($input['sender_number']) ? clean_phone((string)$input['sender_number']) : null;
    $txType = (string)($input['tx_type'] ?? 'unknown');
    if (!in_array($txType, ['send_money', 'payment', 'cash_in', 'unknown'], true)) {
        $txType = 'unknown';
    }
    $rawSender = substr(trim((string)($input['raw_sender'] ?? '')), 0, 32);
    $rawBody = trim((string)($input['raw_body'] ?? ''));
    $receivedAt = !empty($input['received_at'])
        ? date('Y-m-d H:i:s', strtotime((string)$input['received_at']) ?: time())
        : date('Y-m-d H:i:s');

    if (!is_valid_provider($provider) || $trxId === '' || $amount <= 0) {
        return ['ok' => false, 'message' => 'Invalid SMS payload: provider, trx_id, and positive amount required.'];
    }

    $pdo = get_db();
    $pdo->beginTransaction();
    try {
        // Idempotent insert: ignore duplicate (sandbox_scope, provider, trx_id)
        $ins = $pdo->prepare(
            'INSERT IGNORE INTO sms_transactions
             (sandbox_scope, provider, trx_id, amount, sender_number, tx_type, raw_sender, raw_body, received_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $sandboxScope,
            $provider,
            $trxId,
            $amount,
            $senderNumber ?: null,
            $txType,
            $rawSender,
            $rawBody,
            $receivedAt,
        ]);

        $smsStmt = $pdo->prepare(
            'SELECT * FROM sms_transactions WHERE sandbox_scope = ? AND provider = ? AND trx_id = ? LIMIT 1 FOR UPDATE'
        );
        $smsStmt->execute([$sandboxScope, $provider, $trxId]);
        $sms = $smsStmt->fetch();

        if (!$sms) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Failed to persist SMS.'];
        }
        if ($sms['status'] === 'matched') {
            $pdo->commit();
            return ['ok' => true, 'matched' => true, 'already_matched' => true, 'sms_id' => (int)$sms['id']];
        }

        // Never auto-verify if the SMS itself is older than the 30-minute window
        $isWithinWindow = strtotime($receivedAt) >= (time() - (VERIFICATION_WINDOW_MINUTES * 60));

        // Look for a waiting payment order within its 30-minute window in the same scope
        $payment = null;
        if ($isWithinWindow) {
            $payStmt = $pdo->prepare(
                "SELECT * FROM payments
                 WHERE sandbox_scope = ? AND provider = ? AND trx_id = ? AND status = 'pending_verification'
                   AND (verification_expires_at IS NULL OR verification_expires_at > NOW())
                 LIMIT 1 FOR UPDATE"
            );
            $payStmt->execute([$sandboxScope, $provider, $trxId]);
            $payment = $payStmt->fetch();
        }

        if ($payment && (float)$sms['amount'] >= (float)$payment['amount']) {
            $deliveredAt = (int)$payment['auto_deliver'] ? date('Y-m-d H:i:s') : null;
            $updPay = $pdo->prepare(
                "UPDATE payments
                 SET status = 'paid', paid_at = NOW(), delivered_at = ?, verified_by = 'auto_sms'
                 WHERE id = ?"
            );
            $updPay->execute([$deliveredAt, $payment['id']]);

            $updSms = $pdo->prepare(
                "UPDATE sms_transactions SET status = 'matched', matched_payment_id = ? WHERE id = ?"
            );
            $updSms->execute([$payment['id'], $sms['id']]);

            $pdo->commit();
            $updatedPayment = get_payment_by_id((int)$payment['id']);
            dispatch_payment_webhook($updatedPayment, 'payment.paid');

            return [
                'ok' => true,
                'matched' => true,
                'payment_token' => $updatedPayment['payment_token'],
                'sms_id' => (int)$sms['id'],
            ];
        }

        $pdo->commit();
        return ['ok' => true, 'matched' => false, 'sms_id' => (int)$sms['id']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => 'Database error during SMS ingest.'];
    }
}
