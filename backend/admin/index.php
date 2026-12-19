<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers/auth.php';
require_once __DIR__ . '/../includes/helpers/csrf.php';
require_once __DIR__ . '/../includes/helpers/sanitize.php';
require_once __DIR__ . '/../includes/models/payment.php';

require_admin();
expire_overdue_payments();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['create_demo']) && verify_csrf($_POST['csrf_token'] ?? null)) {
    $postedAmount = round((float)($_POST['demo_amount'] ?? 10), 2);
    $demoAmount = $postedAmount > 0 ? $postedAmount : 10.00;
    $demo = create_payment_session([
        'merchant_order_id' => 'DEMO-' . random_int(1000, 9999),
        'amount' => $demoAmount,
        'auto_deliver' => true,
    ]);
    $demoUrl = '/pay.php?token=' . $demo['payment_token'];
    set_flash('demo_notice', 'Demo created (' . number_format((float)$demo['amount'], 2) . ' BDT): <a href="' . e($demoUrl) . '" target="_blank">Open Checkout (' . e($demo['merchant_order_id']) . ')</a>');
    set_flash('demo_amount', number_format($demoAmount, 2, '.', ''));
    redirect('/admin/index.php');
}

$demoNotice = get_flash('demo_notice');
$demoAmountRaw = get_flash('demo_amount');
$demoAmount = $demoAmountRaw !== '' ? (float)$demoAmountRaw : 10.00;

$admin_title = 'Payments';
require_once __DIR__ . '/includes/header.php';

$counts = $pdo->query(
    "SELECT
        SUM(status = 'paid') AS paid_count,
        SUM(status = 'pending_verification') AS pending_count,
        SUM(status = 'manual_review') AS review_count,
        COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) AS total_volume
     FROM payments
     WHERE sandbox_scope = 0"
)->fetch();

$manualQueue = $pdo->query(
    "SELECT * FROM payments WHERE sandbox_scope = 0 AND status IN ('manual_review', 'pending_verification')
     ORDER BY created_at DESC LIMIT 30"
)->fetchAll();

$recentPayments = $pdo->query(
    'SELECT * FROM payments WHERE sandbox_scope = 0 ORDER BY created_at DESC LIMIT 40'
)->fetchAll();

$csrf = csrf_token();
$deviceStatus = get_device_connection_status();
?>
<div class="page-head">
    <div style="display:flex;align-items:center;flex-wrap:wrap;gap:10px;">
        <h1>Payments</h1>
        <span class="badge badge-<?= e($deviceStatus['badge_class']) ?>" title="Last seen: <?= e($deviceStatus['ago']) ?>">
            <?= e($deviceStatus['label']) ?> · <?= e($deviceStatus['ago']) ?>
        </span>
    </div>
    <form method="post" action="/admin/index.php" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="number" name="demo_amount" value="<?= e(number_format($demoAmount, 2, '.', '')) ?>"
               min="1" step="0.01" aria-label="Demo Amount (BDT)"
               class="form-input" style="width:96px;min-height:34px;padding:6px 10px;font-size:0.875rem;">
        <button type="submit" name="create_demo" value="1" class="btn btn-primary btn-sm">New Demo Payment</button>
    </form>
</div>

<?php if ($demoNotice !== ''): ?>
    <div class="alert alert-success"><?= $demoNotice ?></div>
<?php endif; ?>

<section class="stats-grid">
    <div class="card stat-card">
        <div class="stat-label">Paid Volume</div>
        <div class="stat-value"><?= number_format((float)($counts['total_volume'] ?? 0), 2) ?> BDT</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Paid Orders</div>
        <div class="stat-value"><?= (int)($counts['paid_count'] ?? 0) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Pending (30m)</div>
        <div class="stat-value"><?= (int)($counts['pending_count'] ?? 0) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Manual Review</div>
        <div class="stat-value"><?= (int)($counts['review_count'] ?? 0) ?></div>
    </div>
</section>

<?php if (!empty($manualQueue)): ?>
<section class="card section-card">
    <h2 class="section-title">Verification Queue</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>Order</th>
                <th class="hide-mobile">Method</th>
                <th class="hide-mobile">Sender / TrxID</th>
                <th>Amount</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($manualQueue as $p): ?>
            <tr>
                <td class="cell-primary">
                    <strong>#<?= e($p['merchant_order_id']) ?></strong>
                    <div class="mobile-sub">
                        <?= e(strtoupper((string)$p['provider'])) ?> · <?= e($p['trx_id'] ?? '-') ?>
                    </div>
                </td>
                <td class="hide-mobile"><?= e(strtoupper((string)$p['provider'])) ?> (<?= e($p['account_type'] ?? '-') ?>)</td>
                <td class="hide-mobile">
                    <div><?= e($p['trx_id'] ?? '-') ?></div>
                    <div class="muted-text" style="font-size:0.75rem;"><?= e($p['sender_number'] ?? '') ?></div>
                </td>
                <td data-label="Amount"><?= number_format((float)$p['amount'], 2) ?> BDT</td>
                <td data-label="Status"><span class="badge badge-<?= e($p['status']) ?>"><?= e(str_replace('_', ' ', $p['status'])) ?></span></td>
                <td class="cell-actions">
                    <div class="action-row">
                        <button type="button" class="btn btn-primary btn-sm"
                                data-admin-action="approve_payment"
                                data-payment-id="<?= (int)$p['id'] ?>"
                                data-csrf="<?= e($csrf) ?>">Approve</button>
                        <button type="button" class="btn btn-secondary btn-sm"
                                data-admin-action="reject_payment"
                                data-payment-id="<?= (int)$p['id'] ?>"
                                data-csrf="<?= e($csrf) ?>">Reject</button>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

<section class="card section-card">
    <h2 class="section-title">Recent Payments</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>Order</th>
                <th class="hide-mobile">Provider</th>
                <th class="hide-mobile">TrxID</th>
                <th>Amount</th>
                <th>Status</th>
                <th class="hide-mobile">Verified By</th>
                <th>Link</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($recentPayments as $p): ?>
            <tr>
                <td class="cell-primary">
                    <strong>#<?= e($p['merchant_order_id']) ?></strong>
                    <div class="mobile-sub"><?= e(strtoupper((string)($p['provider'] ?? '-'))) ?> · <?= e($p['trx_id'] ?? '-') ?></div>
                </td>
                <td class="hide-mobile"><?= e(strtoupper((string)($p['provider'] ?? '-'))) ?></td>
                <td class="hide-mobile"><?= e($p['trx_id'] ?? '-') ?></td>
                <td data-label="Amount"><?= number_format((float)$p['amount'], 2) ?> BDT</td>
                <td data-label="Status"><span class="badge badge-<?= e($p['status']) ?>"><?= e(str_replace('_', ' ', $p['status'])) ?></span></td>
                <td class="hide-mobile"><?= e($p['verified_by'] ?? '-') ?></td>
                <td data-label="Checkout"><a href="/pay.php?token=<?= e($p['payment_token']) ?>" target="_blank">View</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
