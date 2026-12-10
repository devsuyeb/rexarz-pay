<?php
declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/helpers/csrf.php';
require_once __DIR__ . '/includes/helpers/sanitize.php';
require_once __DIR__ . '/includes/models/payment.php';
require_once __DIR__ . '/includes/models/payment_method.php';

$token = trim((string)($_GET['token'] ?? ''));
$payment = $token !== '' ? get_payment_by_token($token) : null;
$methods = get_payment_methods(true);
$csrf = csrf_token();

$page_title = 'Checkout';
$page_css = ['pages/checkout.css'];
$page_js = ['pages/checkout.js'];

require_once __DIR__ . '/includes/partials/header.php';
?>
<main class="checkout-shell"
      data-token="<?= e($token) ?>"
      data-status="<?= e($payment['status'] ?? '') ?>"
      data-expires-at="<?= e($payment['verification_expires_at'] ?? '') ?>"
      data-return-url="<?= e($payment['return_url'] ?? '') ?>">

    <?php if (!$payment): ?>
        <section class="card checkout-card">
            <h1 class="checkout-title">Invalid Payment Link</h1>
            <p class="muted-text">This payment session was not found.</p>
            <a href="/" class="btn btn-secondary">Back</a>
        </section>
    <?php else: ?>
        <section class="card checkout-card">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">
                <img src="/assets/img/rexarz-pay-icon.svg" alt="<?= e(APP_NAME) ?>" width="24" height="24" style="border-radius:6px;">
                <span style="font-weight:700;font-size:0.9375rem;"><?= e(APP_NAME) ?></span>
            </div>
            <header class="checkout-header">
                <div>
                    <span class="order-ref">Order #<?= e($payment['merchant_order_id']) ?></span>
                    <h1 class="amount-display"><?= number_format((float)$payment['amount'], 2) ?> BDT</h1>
                </div>
                <span class="badge badge-<?= e($payment['status']) ?>" id="statusBadge">
                    <?= e(str_replace('_', ' ', $payment['status'])) ?>
                </span>
            </header>

            <?php if ($payment['status'] === 'paid'): ?>
                <div class="status-panel">
                    <h2>Payment Confirmed</h2>
                    <p class="muted-text">
                        TrxID <strong><?= e($payment['trx_id']) ?></strong> via <?= e(strtoupper((string)$payment['provider'])) ?>.
                    </p>
                    <?php if (!empty($payment['delivered_at'])): ?>
                        <span class="badge badge-paid">Delivered</span>
                    <?php endif; ?>
                    <?php if (!empty($payment['return_url'])): ?>
                        <div class="status-actions">
                            <a href="<?= e($payment['return_url']) ?>" class="btn btn-primary">Return to Store</a>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($payment['status'] === 'pending_verification'): ?>
                <div class="status-panel" id="pendingPanel">
                    <h2>Verifying Payment</h2>
                    <p class="muted-text">
                        Waiting for confirmation SMS for TrxID <strong><?= e($payment['trx_id']) ?></strong>.
                    </p>
                    <div class="countdown-box">
                        <span class="countdown-label">Time Remaining</span>
                        <strong class="countdown-timer" id="countdownTimer">--:--</strong>
                    </div>
                    <p class="muted-text small-note">
                        This page updates automatically once received.
                    </p>
                </div>

            <?php elseif ($payment['status'] === 'manual_review'): ?>
                <div class="status-panel">
                    <h2>Manual Review</h2>
                    <p class="muted-text">
                        The 30-minute automatic window expired for TrxID <strong><?= e($payment['trx_id']) ?></strong>.
                        An admin will verify your payment shortly.
                    </p>
                </div>

            <?php elseif ($payment['status'] === 'rejected' || $payment['status'] === 'expired'): ?>
                <div class="status-panel">
                    <h2>Payment <?= e(ucfirst($payment['status'])) ?></h2>
                    <p class="muted-text">Please contact support or create a new order.</p>
                </div>

            <?php else: ?>
                <?php if (empty($methods)): ?>
                    <p class="muted-text">No payment methods are currently enabled.</p>
                <?php else: ?>
                    <div class="provider-tabs" role="tablist" aria-label="Payment Methods">
                        <?php foreach ($methods as $idx => $m): ?>
                            <?php
                                $modeLabel = $m['account_type'] === 'payment' ? 'Payment' : 'Send Money';
                                $rawInstr = $m['account_type'] === 'payment'
                                    ? ($m['instructions_payment'] ?? '')
                                    : ($m['instructions_send_money'] ?? '');
                                $renderedInstr = str_replace(
                                    ['{number}', '{amount}'],
                                    [$m['account_number'], number_format((float)$payment['amount'], 2, '.', '')],
                                    (string)$rawInstr
                                );
                            ?>
                            <button type="button"
                                    class="provider-tab <?= $idx === 0 ? 'is-active' : '' ?>"
                                    data-provider="<?= e($m['provider']) ?>"
                                    data-display="<?= e($m['display_name']) ?>"
                                    data-number="<?= e($m['account_number']) ?>"
                                    data-mode="<?= e($modeLabel) ?>"
                                    data-instructions="<?= e($renderedInstr) ?>">
                                <img class="provider-icon" src="/assets/img/providers/<?= e($m['provider']) ?>.png" alt="<?= e($m['display_name']) ?>" width="28" height="28">
                                <span><?= e($m['display_name']) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <?php $first = $methods[0]; ?>
                    <?php
                        $firstMode = $first['account_type'] === 'payment' ? 'Payment' : 'Send Money';
                        $firstInstr = str_replace(
                            ['{number}', '{amount}'],
                            [$first['account_number'], number_format((float)$payment['amount'], 2, '.', '')],
                            (string)($first['account_type'] === 'payment' ? $first['instructions_payment'] : $first['instructions_send_money'])
                        );
                    ?>
                    <div class="merchant-box">
                        <div class="merchant-row">
                            <div>
                                <span class="mode-tag" id="modeTag"><?= e($firstMode) ?></span>
                                <div class="merchant-number" id="merchantNumber"><?= e($first['account_number']) ?></div>
                            </div>
                            <button type="button" class="btn btn-secondary" id="copyNumberBtn" data-copy="<?= e($first['account_number']) ?>">
                                Copy
                            </button>
                        </div>
                        <ol class="instruction-list" id="instructionList">
                            <?php foreach (array_filter(array_map('trim', explode("\n", $firstInstr))) as $line): ?>
                                <li><?= e($line) ?></li>
                            <?php endforeach; ?>
                        </ol>
                    </div>

                    <form id="verifyForm" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="payment_token" value="<?= e($payment['payment_token']) ?>">
                        <input type="hidden" name="provider" id="providerInput" value="<?= e($first['provider']) ?>">

                        <div class="form-group">
                            <label class="form-label" for="senderNumber">Sender Number</label>
                            <input class="form-input" id="senderNumber" name="sender_number" type="tel"
                                   placeholder="01XXXXXXXXX" autocomplete="tel" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="trxId">Transaction ID</label>
                            <input class="form-input" id="trxId" name="trx_id" type="text"
                                   placeholder="e.g. BL93K8X21P" autocomplete="off" required>
                        </div>

                        <div class="form-error" id="formError" role="alert" hidden></div>

                        <button type="submit" class="btn btn-primary btn-full" id="submitBtn">
                            Confirm Payment
                        </button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<?php require_once __DIR__ . '/includes/partials/footer.php'; ?>
