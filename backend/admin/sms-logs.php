<?php
declare(strict_types=1);

$admin_title = 'SMS Logs';
require_once __DIR__ . '/includes/header.php';

$pdo = get_db();
$logs = $pdo->query('SELECT * FROM sms_transactions WHERE sandbox_scope = 0 ORDER BY id DESC LIMIT 100')->fetchAll();
?>
<div class="page-head">
    <h1>SMS Logs</h1>
</div>

<section class="card section-card">
    <table class="data-table">
        <thead>
            <tr>
                <th>Provider</th>
                <th>TrxID</th>
                <th>Amount</th>
                <th class="hide-mobile">Sender</th>
                <th class="hide-mobile">Type</th>
                <th>Status</th>
                <th class="hide-mobile">Received</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($logs)): ?>
            <tr><td colspan="7" class="muted-text">No SMS captured yet.</td></tr>
        <?php else: ?>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td class="cell-primary">
                        <strong><?= e(strtoupper($log['provider'])) ?></strong>
                        <div class="mobile-sub"><?= e($log['received_at']) ?></div>
                    </td>
                    <td data-label="TrxID"><?= e($log['trx_id']) ?></td>
                    <td data-label="Amount"><?= number_format((float)$log['amount'], 2) ?> BDT</td>
                    <td class="hide-mobile"><?= e($log['sender_number'] ?? $log['raw_sender']) ?></td>
                    <td class="hide-mobile"><?= e($log['tx_type']) ?></td>
                    <td data-label="Status">
                        <span class="badge badge-<?= $log['status'] === 'matched' ? 'paid' : ($log['status'] === 'unmatched' ? 'awaiting_payment' : 'expired') ?>">
                            <?= e($log['status']) ?>
                        </span>
                    </td>
                    <td class="hide-mobile"><?= e($log['received_at']) ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
