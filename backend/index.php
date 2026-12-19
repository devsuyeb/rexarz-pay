<?php
declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/helpers/auth.php';
require_once __DIR__ . '/includes/helpers/csrf.php';
require_once __DIR__ . '/includes/helpers/sanitize.php';

$csrf = csrf_token();
$apkUrl = 'https://github.com/devsuyeb/rexarz-pay/releases/download/v1.1.1/rexarz-pay-v1.1.1.apk';
$repoUrl = 'https://github.com/devsuyeb/rexarz-pay';

$activeSandbox = null;
if (!empty($_SESSION['sandbox_id'])) {
    $stmt = get_db()->prepare('SELECT * FROM sandbox_sessions WHERE id = ? AND expires_at > NOW() LIMIT 1');
    $stmt->execute([(int)$_SESSION['sandbox_id']]);
    $activeSandbox = $stmt->fetch() ?: null;
}
$sandboxPairingJson = $activeSandbox ? json_encode([
    'server_url' => APP_URL,
    'device_key' => $activeSandbox['device_key'],
    'device_secret' => $activeSandbox['device_secret'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '';

$page_title = 'Automated bKash, Nagad, Rocket & Upay Gateway';
$page_css = ['pages/home.css'];
$page_js = ['pages/home.js'];

$snippetCreate = <<<'CODE'
$ch = curl_init("https://pay.rexarz.com/api/v1/payments/create.php");
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        "X-API-Key: " . $apiKey,
    ],
    CURLOPT_POSTFIELDS => json_encode([
        "merchant_order_id" => "ORD-1042",
        "amount" => 550.00,
        "auto_deliver" => true,
        "callback_url" => "https://yourstore.com/webhook.php",
        "return_url" => "https://yourstore.com/thank-you",
    ]),
]);
$res = json_decode(curl_exec($ch), true);
header("Location: " . $res["data"]["checkout_url"]);
CODE;

$snippetWebhook = <<<'CODE'
$rawBody = file_get_contents("php://input") ?: "";
$timestamp = $_SERVER["HTTP_X_GATEWAY_TIMESTAMP"] ?? "";
$signature = $_SERVER["HTTP_X_GATEWAY_SIGNATURE"] ?? "";

$expected = hash_hmac("sha256", "$timestamp.$rawBody", $webhookSecret);
if (!hash_equals($expected, strtolower($signature))) {
    http_response_code(401);
    exit("Invalid signature");
}

$data = json_decode($rawBody, true);
if (($data["status"] ?? "") === "paid") {
    // Deliver product for $data["merchant_order_id"]
}
CODE;

$snippetStatus = <<<'CODE'
curl -s "https://pay.rexarz.com/api/v1/payments/status.php?token=PAYMENT_TOKEN"
CODE;

require_once __DIR__ . '/includes/partials/header.php';
?>
<header class="site-nav">
    <div class="site-nav-inner">
        <a href="/" class="brand-link">
            <img src="/assets/img/rexarz-pay-icon.svg" alt="<?= e(APP_NAME) ?>" width="28" height="28" style="border-radius:7px;">
            <span><?= e(APP_NAME) ?></span>
        </a>
        <nav class="nav-links">
            <a href="#how-it-works">How It Works</a>
            <a href="#features">Features</a>
            <a href="#docs">Integration</a>
        </nav>
        <div class="nav-actions">
            <a href="#demo" class="btn btn-secondary btn-sm">Demo</a>
            <a href="/admin/index.php" class="btn btn-accent btn-sm">Admin</a>
        </div>
    </div>
</header>

<main class="landing-main">
    <section class="hero">
        <div>
            <span class="hero-badge">Open Source · v1.1.1</span>
            <h1 class="hero-title">Self-Hosted bKash, Nagad, Rocket &amp; Upay Gateway</h1>
            <p class="hero-sub">
                Automate personal <strong>Send Money</strong> and merchant <strong>Payment</strong> verification using an Android SMS listener, 30-minute matching window, and signed store webhooks.
            </p>
            <div class="hero-ctas">
                <a href="<?= e($apkUrl) ?>" class="btn btn-accent" target="_blank" rel="noopener">Download APK (v1.1.1)</a>
                <a href="#demo" class="btn btn-secondary">Try Live Demo</a>
                <a href="<?= e($repoUrl) ?>" class="btn btn-secondary" target="_blank" rel="noopener">GitHub</a>
            </div>
            <div class="provider-strip" aria-label="Supported MFS Providers">
                <span class="provider-pill"><img src="/assets/img/providers/bkash.png" alt="bKash">bKash</span>
                <span class="provider-pill"><img src="/assets/img/providers/nagad.png" alt="Nagad">Nagad</span>
                <span class="provider-pill"><img src="/assets/img/providers/rocket.png" alt="Rocket">Rocket</span>
                <span class="provider-pill"><img src="/assets/img/providers/upay.png" alt="Upay">Upay</span>
            </div>
        </div>

        <aside class="card sandbox-card" id="demo">
            <h2>Live Checkout Demo</h2>
            <p class="sandbox-sub">Create a test session to preview the customer checkout flow.</p>

            <form id="demoForm">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

                <div class="preset-row">
                    <button type="button" class="preset-btn is-active" data-amount="10">10 BDT</button>
                    <button type="button" class="preset-btn" data-amount="50">50 BDT</button>
                    <button type="button" class="preset-btn" data-amount="150">150 BDT</button>
                </div>

                <div class="form-group">
                    <label class="form-label" for="demoAmount">Amount (BDT)</label>
                    <input class="form-input" id="demoAmount" name="amount" type="number" min="1" max="10000" step="0.01" value="10" required>
                </div>

                <button type="submit" class="btn btn-accent" id="demoSubmitBtn" style="width:100%;">
                    Launch Demo Checkout
                </button>
                <div class="demo-error" id="demoError" hidden></div>
            </form>

            <div class="sandbox-divider"></div>

            <div class="sandbox-pairing">
                <div class="sandbox-pairing-head">
                    <strong>Test with Android App</strong>
                    <span class="sandbox-ttl" id="sandboxTtl">
                        <?= $activeSandbox ? '1h Active' : '1h Sandbox' ?>
                    </span>
                </div>
                <p class="sandbox-sub" style="margin-bottom:10px;">
                    Pair the APK with temporary credentials to verify your demo purchase from your phone.
                </p>

                <button type="button" class="btn btn-secondary btn-sm" id="genSandboxBtn" data-csrf="<?= e($csrf) ?>" style="width:100%;">
                    <?= $activeSandbox ? 'Regenerate 1h Pairing JSON' : 'Get 1h App Pairing JSON' ?>
                </button>

                <div id="sandboxBox" <?= $activeSandbox ? '' : 'hidden' ?> style="margin-top:10px;">
                    <pre class="code-pre sandbox-json" id="sandboxJson"><?= e($sandboxPairingJson) ?></pre>
                    <button type="button" class="btn btn-secondary btn-sm" id="copySandboxBtn" data-copy="<?= e($sandboxPairingJson) ?>" style="width:100%;margin-top:8px;">
                        Copy Pairing JSON
                    </button>
                </div>
            </div>
        </aside>
    </section>

    <section class="section-block" id="how-it-works">
        <div class="section-head">
            <h2>How It Works</h2>
            <p>Bidirectional matching handles both early and delayed SMS within a strict 30-minute window.</p>
        </div>
        <div class="grid-3">
            <article class="card info-card">
                <div class="step-num">1</div>
                <h3>Pair Android Phone</h3>
                <p>Install Rexarz Pay on the phone receiving payment SMS, paste your Pairing JSON, and enable the listener.</p>
            </article>
            <article class="card info-card">
                <div class="step-num">2</div>
                <h3>Customer Pays</h3>
                <p>Customer copies your number, sends the exact amount via Send Money or Payment, and submits their TrxID.</p>
            </article>
            <article class="card info-card">
                <div class="step-num">3</div>
                <h3>Auto Verify &amp; Deliver</h3>
                <p>Matches immediately if the SMS arrived (or within 30 minutes) and fires a signed webhook; older orders enter manual review.</p>
            </article>
        </div>
    </section>

    <section class="section-block" id="features">
        <div class="section-head">
            <h2>Built for Production Reliability</h2>
            <p>Designed around real-world Bangladesh MFS quirks, battery savers, and replay prevention.</p>
        </div>
        <div class="grid-2">
            <article class="card info-card">
                <h3>Switchable Send Money &amp; Payment</h3>
                <p>Toggle each provider independently between Personal Send Money and Merchant Payment in the Admin Panel with dynamic checkout instructions.</p>
            </article>
            <article class="card info-card">
                <h3>30-Minute Age &amp; Replay Guard</h3>
                <p>Unique `(provider, trx_id)` constraints block TrxID reuse, and SMS or orders older than 30 minutes always require manual admin approval.</p>
            </article>
            <article class="card info-card">
                <h3>Offline Queue &amp; Inbox Recovery</h3>
                <p>SQLite queue retries unsent SMS every 60 seconds, backed by an automatic inbox scanner and one-tap Reload recovery.</p>
            </article>
            <article class="card info-card">
                <h3>Heartbeat &amp; Order Alerts</h3>
                <p>Admin Dashboard displays live App Online/Offline status while the Android app notifies you of submitted payments and manual reviews.</p>
            </article>
        </div>
    </section>

    <section class="section-block" id="docs">
        <div class="section-head">
            <h2>Quick Integration</h2>
            <p>Connect any PHP, Laravel, WooCommerce, or Node.js store using standard REST and HMAC-SHA256 webhooks.</p>
        </div>
        <div class="card code-card">
            <div class="code-tabs">
                <div class="tab-group">
                    <button type="button" class="code-tab is-active" data-tab="create">Create Payment</button>
                    <button type="button" class="code-tab" data-tab="webhook">Verify Webhook</button>
                    <button type="button" class="code-tab" data-tab="status">Check Status</button>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" id="copySnippetBtn" data-copy="<?= e($snippetCreate) ?>">Copy</button>
            </div>
            <pre class="code-pre" data-code-panel="create"><?= e($snippetCreate) ?></pre>
            <pre class="code-pre" data-code-panel="webhook" hidden><?= e($snippetWebhook) ?></pre>
            <pre class="code-pre" data-code-panel="status" hidden><?= e($snippetStatus) ?></pre>
        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="site-footer-inner">
        <span><?= e(APP_NAME) ?> · Open-Source BD MFS Gateway</span>
        <div class="footer-links">
            <a href="<?= e($repoUrl) ?>" target="_blank" rel="noopener">GitHub</a>
            <a href="<?= e($repoUrl) ?>/releases" target="_blank" rel="noopener">Releases</a>
            <a href="<?= e($repoUrl) ?>/blob/main/docs/INTEGRATION.md" target="_blank" rel="noopener">API Docs</a>
            <a href="/admin/login.php">Admin Login</a>
        </div>
    </div>
</footer>
<?php require_once __DIR__ . '/includes/partials/footer.php'; ?>
