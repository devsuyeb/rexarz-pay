<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/response.php';

/**
 * Reads a setting from DB with .env fallback.
 */
function get_setting(string $key, string $default = ''): string
{
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    return $row ? (string)$row['setting_value'] : env_val(strtoupper($key), $default);
}

function set_setting(string $key, string $value): void
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value]);
}

function is_admin_logged_in(): bool
{
    ensure_session();
    return !empty($_SESSION['admin_id']);
}

function require_admin(): void
{
    if (!is_admin_logged_in()) {
        redirect('/admin/login.php');
    }
}

/**
 * Authenticates Merchant API requests via X-API-Key header or Bearer token.
 */
function require_merchant_api_auth(): void
{
    $headerKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
    if ($headerKey === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
        if (preg_match('/^Bearer\s+(.+)$/i', $_SERVER['HTTP_AUTHORIZATION'], $m)) {
            $headerKey = trim($m[1]);
        }
    }
    $expected = get_setting('merchant_api_key');
    if ($expected === '' || $headerKey === '' || !hash_equals($expected, $headerKey)) {
        json_response(false, null, 'Unauthorized: invalid API key.', 401);
    }
}

/**
 * Authenticates Android SMS collector requests using X-Device-Key, X-Timestamp, and HMAC-SHA256 X-Signature.
 * Supports both the primary merchant device key and temporary 1-hour sandbox device keys (sb_*).
 *
 * @return array{is_sandbox: bool, sandbox_id: int, expires_at: ?string}
 */
function require_device_hmac_auth(string $rawBody): array
{
    $deviceKey = $_SERVER['HTTP_X_DEVICE_KEY'] ?? '';
    $timestamp = $_SERVER['HTTP_X_TIMESTAMP'] ?? '';
    $signature = $_SERVER['HTTP_X_SIGNATURE'] ?? '';

    if (!ctype_digit($timestamp) || abs(time() - (int)$timestamp) > 300) {
        json_response(false, null, 'Request timestamp expired or invalid.', 401);
    }

    $expectedKey = get_setting('device_key');
    $secret = get_setting('device_secret');

    if ($expectedKey !== '' && $secret !== '' && hash_equals($expectedKey, $deviceKey)) {
        $computed = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        if (!hash_equals($computed, strtolower($signature))) {
            json_response(false, null, 'Invalid HMAC signature.', 401);
        }
        touch_device_heartbeat();
        return ['is_sandbox' => false, 'sandbox_id' => 0, 'expires_at' => null];
    }

    if (str_starts_with($deviceKey, 'sb_')) {
        $pdo = get_db();
        $stmt = $pdo->prepare(
            'SELECT id, device_secret, expires_at FROM sandbox_sessions WHERE device_key = ? AND expires_at > NOW() LIMIT 1'
        );
        $stmt->execute([$deviceKey]);
        $sandbox = $stmt->fetch();

        if ($sandbox) {
            $computed = hash_hmac('sha256', $timestamp . '.' . $rawBody, (string)$sandbox['device_secret']);
            if (hash_equals($computed, strtolower($signature))) {
                $upd = $pdo->prepare('UPDATE sandbox_sessions SET last_seen_at = NOW() WHERE id = ?');
                $upd->execute([$sandbox['id']]);
                return [
                    'is_sandbox' => true,
                    'sandbox_id' => (int)$sandbox['id'],
                    'expires_at' => (string)$sandbox['expires_at'],
                ];
            }
            json_response(false, null, 'Invalid HMAC signature.', 401);
        }
        json_response(false, null, 'Sandbox session expired. Generate a new temporary pairing.', 401);
    }

    json_response(false, null, 'Unauthorized device key.', 401);
}

/**
 * Deletes expired sandbox sessions and their temporary payments/SMS records.
 */
function cleanup_expired_sandboxes(): void
{
    $pdo = get_db();
    $expiredIds = $pdo->query('SELECT id FROM sandbox_sessions WHERE expires_at <= NOW()')->fetchAll(PDO::FETCH_COLUMN);
    if (empty($expiredIds)) {
        return;
    }
    $placeholders = implode(',', array_fill(0, count($expiredIds), '?'));
    $pdo->prepare("DELETE FROM payments WHERE sandbox_scope IN ($placeholders)")->execute($expiredIds);
    $pdo->prepare("DELETE FROM sms_transactions WHERE sandbox_scope IN ($placeholders)")->execute($expiredIds);
    $pdo->prepare("DELETE FROM sandbox_sessions WHERE id IN ($placeholders)")->execute($expiredIds);
}

/**
 * Creates or returns an active 1-hour sandbox session for the current browser session.
 */
function get_or_create_sandbox_session(bool $forceNew = false): array
{
    ensure_session();
    cleanup_expired_sandboxes();
    $pdo = get_db();

    $existingId = (int)($_SESSION['sandbox_id'] ?? 0);
    if (!$forceNew && $existingId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM sandbox_sessions WHERE id = ? AND expires_at > NOW() LIMIT 1');
        $stmt->execute([$existingId]);
        $row = $stmt->fetch();
        if ($row) {
            return $row;
        }
    }

    $deviceKey = 'sb_' . bin2hex(random_bytes(8));
    $deviceSecret = 'sbs_' . bin2hex(random_bytes(18));
    $expiresAt = date('Y-m-d H:i:s', time() + 3600);

    $ins = $pdo->prepare('INSERT INTO sandbox_sessions (device_key, device_secret, expires_at) VALUES (?, ?, ?)');
    $ins->execute([$deviceKey, $deviceSecret, $expiresAt]);
    $newId = (int)$pdo->lastInsertId();

    $_SESSION['sandbox_id'] = $newId;

    $stmt = $pdo->prepare('SELECT * FROM sandbox_sessions WHERE id = ? LIMIT 1');
    $stmt->execute([$newId]);
    return $stmt->fetch();
}

function touch_device_heartbeat(?array $meta = null): void
{
    set_setting('device_last_seen_at', (string)time());
    if ($meta !== null) {
        set_setting('device_status_meta', json_encode($meta, JSON_UNESCAPED_UNICODE) ?: '{}');
    }
}

function get_device_connection_status(): array
{
    $lastSeen = (int)get_setting('device_last_seen_at', '0');
    $metaRaw = get_setting('device_status_meta', '{}');
    $meta = json_decode($metaRaw, true);
    if (!is_array($meta)) {
        $meta = [];
    }

    if ($lastSeen <= 0) {
        return [
            'state' => 'offline',
            'label' => 'App Offline',
            'badge_class' => 'rejected',
            'ago' => 'Never connected',
            'meta' => $meta,
        ];
    }

    $diff = max(0, time() - $lastSeen);
    $ago = match (true) {
        $diff < 60 => 'just now',
        $diff < 3600 => floor($diff / 60) . 'm ago',
        $diff < 86400 => floor($diff / 3600) . 'h ago',
        default => floor($diff / 86400) . 'd ago',
    };

    $listenerOff = isset($meta['listener_active']) && $meta['listener_active'] === false;
    if ($listenerOff || $diff > 900) {
        return [
            'state' => 'offline',
            'label' => 'App Offline',
            'badge_class' => 'rejected',
            'ago' => $ago,
            'meta' => $meta,
        ];
    }
    if ($diff > 300) {
        return [
            'state' => 'delayed',
            'label' => 'App Delayed',
            'badge_class' => 'pending_verification',
            'ago' => $ago,
            'meta' => $meta,
        ];
    }

    return [
        'state' => 'online',
        'label' => 'App Online',
        'badge_class' => 'paid',
        'ago' => $ago,
        'meta' => $meta,
    ];
}
