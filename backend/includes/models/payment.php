<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../helpers/sanitize.php';
require_once __DIR__ . '/../helpers/webhook.php';
require_once __DIR__ . '/payment_method.php';

/**
 * Moves any pending_verification payments past their 30-minute window to manual_review.
 */
function expire_overdue_payments(): int
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        "UPDATE payments
         SET status = 'manual_review'
         WHERE status = 'pending_verification'
           AND verification_expires_at IS NOT NULL
           AND verification_expires_at <= NOW()"
    );
    $stmt->execute();
    return $stmt->rowCount();
}

function create_payment_session(array $input): array
{
    $pdo = get_db();
    $token = bin2hex(random_bytes(16));
    $orderId = trim((string)($input['merchant_order_id'] ?? ''));
    $amount = round((float)($input['amount'] ?? 0), 2);
    $autoDeliver = isset($input['auto_deliver']) ? ((bool)$input['auto_deliver'] ? 1 : 0) : 1;
    $sandboxScope = max(0, (int)($input['sandbox_scope'] ?? 0));

    $stmt = $pdo->prepare(
        'INSERT INTO payments
         (sandbox_scope, payment_token, merchant_order_id, amount, currency, auto_deliver, customer_name, customer_email, callback_url, return_url, metadata)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $sandboxScope,
        $token,
        $orderId,
        $amount,
        'BDT',
        $autoDeliver,
        isset($input['customer_name']) ? substr(trim((string)$input['customer_name']), 0, 120) : null,
        isset($input['customer_email']) ? substr(trim((string)$input['customer_email']), 0, 160) : null,
        isset($input['callback_url']) ? substr(trim((string)$input['callback_url']), 0, 512) : null,
        isset($input['return_url']) ? substr(trim((string)$input['return_url']), 0, 512) : null,
        isset($input['metadata']) ? json_encode($input['metadata'], JSON_UNESCAPED_UNICODE) : null,
    ]);

    return get_payment_by_token($token);
}

function get_payment_by_token(string $token): ?array
{
    expire_overdue_payments();
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT * FROM payments WHERE payment_token = ? LIMIT 1');
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_payment_by_id(int $id): ?array
{
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT * FROM payments WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Customer submits provider, sender_number, and trx_id on checkout.
 * Checks if matching SMS already exists; if yes, marks paid immediately.
 * Otherwise sets status = pending_verification for 30 minutes.
 */
function submit_customer_payment(string $token, string $provider, string $senderNumber, string $trxId): array
{
    $pdo = get_db();
    $provider = strtolower(trim($provider));
    $senderNumber = clean_phone($senderNumber);
    $trxId = clean_trx($trxId);

    if (!is_valid_provider($provider)) {
        return ['ok' => false, 'message' => 'Invalid payment provider.'];
    }
    if (strlen($senderNumber) < 10) {
        return ['ok' => false, 'message' => 'Enter a valid sender mobile number.'];
    }
    if (strlen($trxId) < 5) {
        return ['ok' => false, 'message' => 'Enter a valid Transaction ID.'];
    }

    $method = get_payment_method($provider);
    if (!$method || !(int)$method['is_enabled']) {
        return ['ok' => false, 'message' => 'Selected payment method is currently disabled.'];
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM payments WHERE payment_token = ? FOR UPDATE');
        $stmt->execute([$token]);
        $payment = $stmt->fetch();

        if (!$payment) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Payment session not found.'];
        }
        if ($payment['status'] === 'paid') {
            $pdo->commit();
            return ['ok' => true, 'payment' => $payment, 'matched' => true];
        }
        if (!in_array($payment['status'], ['awaiting_payment', 'pending_verification'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This order requires manual verification or is already closed.'];
        }

        $scope = (int)($payment['sandbox_scope'] ?? 0);

        // Prevent TrxID reuse across already-paid or pending orders in the same scope
        $dup = $pdo->prepare(
            "SELECT id FROM payments
             WHERE sandbox_scope = ? AND provider = ? AND trx_id = ? AND id != ? AND status IN ('paid', 'pending_verification')
             LIMIT 1"
        );
        $dup->execute([$scope, $provider, $trxId, $payment['id']]);
        if ($dup->fetch()) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This Transaction ID has already been used.'];
        }

        // Only auto-match an unmatched SMS received within the verification window (default 30 minutes) in the same scope
        $cutoff = date('Y-m-d H:i:s', time() - (VERIFICATION_WINDOW_MINUTES * 60));
        $smsStmt = $pdo->prepare(
            "SELECT * FROM sms_transactions
             WHERE sandbox_scope = ? AND provider = ? AND trx_id = ? AND status = 'unmatched'
               AND received_at >= ?
             LIMIT 1 FOR UPDATE"
        );
        $smsStmt->execute([$scope, $provider, $trxId, $cutoff]);
        $sms = $smsStmt->fetch();

        $accountType = $method['account_type'];

        if ($sms && (float)$sms['amount'] >= (float)$payment['amount']) {
            $deliveredAt = (int)$payment['auto_deliver'] ? date('Y-m-d H:i:s') : null;
            $upd = $pdo->prepare(
                "UPDATE payments
                 SET provider = ?, account_type = ?, sender_number = ?, trx_id = ?,
                     status = 'paid', submitted_at = COALESCE(submitted_at, NOW()),
                     paid_at = NOW(), delivered_at = ?, verified_by = 'auto_sms'
                 WHERE id = ?"
            );
            $upd->execute([$provider, $accountType, $senderNumber, $trxId, $deliveredAt, $payment['id']]);

            $updSms = $pdo->prepare(
                "UPDATE sms_transactions SET status = 'matched', matched_payment_id = ? WHERE id = ?"
            );
            $updSms->execute([$payment['id'], $sms['id']]);

            $pdo->commit();
            $updated = get_payment_by_id((int)$payment['id']);
            dispatch_payment_webhook($updated, 'payment.paid');
            return ['ok' => true, 'payment' => $updated, 'matched' => true];
        }

        // No SMS yet (or amount mismatch): enter 30-minute pending verification window
        $expiresAt = date('Y-m-d H:i:s', time() + (VERIFICATION_WINDOW_MINUTES * 60));
        $upd = $pdo->prepare(
            "UPDATE payments
             SET provider = ?, account_type = ?, sender_number = ?, trx_id = ?,
                 status = 'pending_verification', submitted_at = NOW(), verification_expires_at = ?
             WHERE id = ?"
        );
        $upd->execute([$provider, $accountType, $senderNumber, $trxId, $expiresAt, $payment['id']]);

        $pdo->commit();
        return ['ok' => true, 'payment' => get_payment_by_id((int)$payment['id']), 'matched' => false];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => 'Verification error. Please try again.'];
    }
}

/**
 * Admin manually approves or rejects an order (e.g., after 30-min expiry).
 */
function admin_verify_payment(int $paymentId, bool $approve, string $note = '', int $requiredSandboxScope = 0): array
{
    $pdo = get_db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM payments WHERE id = ? AND sandbox_scope = ? FOR UPDATE');
        $stmt->execute([$paymentId, $requiredSandboxScope]);
        $payment = $stmt->fetch();
        if (!$payment) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Payment not found.'];
        }
        if ($payment['status'] === 'paid') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Payment is already marked paid.'];
        }

        if ($approve) {
            $deliveredAt = (int)$payment['auto_deliver'] ? date('Y-m-d H:i:s') : null;
            $upd = $pdo->prepare(
                "UPDATE payments
                 SET status = 'paid', paid_at = NOW(), delivered_at = ?, verified_by = 'admin', admin_note = ?
                 WHERE id = ?"
            );
            $upd->execute([$deliveredAt, substr($note, 0, 255), $paymentId]);
            $pdo->commit();
            $updated = get_payment_by_id($paymentId);
            dispatch_payment_webhook($updated, 'payment.paid');
            return ['ok' => true, 'payment' => $updated];
        }

        $upd = $pdo->prepare(
            "UPDATE payments SET status = 'rejected', verified_by = 'admin', admin_note = ? WHERE id = ?"
        );
        $upd->execute([substr($note, 0, 255), $paymentId]);
        $pdo->commit();
        $updated = get_payment_by_id($paymentId);
        dispatch_payment_webhook($updated, 'payment.rejected');
        return ['ok' => true, 'payment' => $updated];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => 'Database error while updating payment.'];
    }
}
