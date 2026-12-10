<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers/auth.php';
require_once __DIR__ . '/../includes/helpers/csrf.php';
require_once __DIR__ . '/../includes/helpers/sanitize.php';

if (is_admin_logged_in()) {
    redirect('/admin/index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid session token.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $pdo = get_db();
        $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            ensure_session();
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$user['id'];
            $_SESSION['admin_username'] = $user['username'];
            redirect('/admin/index.php');
        }
        $error = 'Invalid username or password.';
    }
}

$page_title = 'Admin Login';
$page_css = ['pages/checkout.css'];
require_once __DIR__ . '/../includes/partials/header.php';
?>
<main class="checkout-shell">
    <section class="card checkout-card">
        <img src="/assets/img/rexarz-pay-logo.jpg" alt="<?= e(APP_NAME) ?>" style="width:100%;max-height:96px;object-fit:cover;border-radius:10px;margin-bottom:16px;">
        <h1 class="checkout-title">Admin Login</h1>
        <?php if ($error !== ''): ?>
            <div class="form-error"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="form-group">
                <label class="form-label" for="username">Username</label>
                <input class="form-input" id="username" name="username" type="text" required autofocus>
            </div>
            <div class="form-group">
                <label class="form-label" for="password">Password</label>
                <input class="form-input" id="password" name="password" type="password" required>
            </div>
            <button type="submit" class="btn btn-primary btn-full">Sign In</button>
        </form>
    </section>
</main>
<?php require_once __DIR__ . '/../includes/partials/footer.php'; ?>
