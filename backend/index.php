<?php
declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/helpers/sanitize.php';

$page_title = 'Home';
$page_css = ['pages/home.css'];

require_once __DIR__ . '/includes/partials/header.php';
?>
<main class="home-shell">
    <section class="card home-card">
        <img src="/assets/img/rexarz-pay-logo.jpg" alt="<?= e(APP_NAME) ?>" style="width:100%;max-height:110px;object-fit:cover;border-radius:10px;margin-bottom:14px;">
        <span class="badge badge-awaiting_payment">Self-Hosted Gateway</span>
        <h1 class="home-title"><?= e(APP_NAME) ?></h1>
        <p class="home-subtitle">
            Automated bKash, Nagad, Rocket, and Upay payment verification powered by your Android SMS listener.
        </p>

        <div class="home-actions">
            <a href="/admin/index.php" class="btn btn-primary">Admin Panel</a>
            <a href="/api/v1/cron/expire.php" class="btn btn-secondary">Run Expiry Check</a>
        </div>

        <div class="home-meta">
            <div><strong>Verification Window:</strong> <?= VERIFICATION_WINDOW_MINUTES ?> minutes</div>
            <div><strong>Providers:</strong> bKash, Nagad, Rocket, Upay</div>
        </div>
    </section>
</main>
<?php require_once __DIR__ . '/includes/partials/footer.php'; ?>
