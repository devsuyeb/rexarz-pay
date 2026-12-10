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
 */
function require_device_hmac_auth(string $rawBody): void
{
    $deviceKey = $_SERVER['HTTP_X_DEVICE_KEY'] ?? '';
    $timestamp = $_SERVER['HTTP_X_TIMESTAMP'] ?? '';
    $signature = $_SERVER['HTTP_X_SIGNATURE'] ?? '';

    $expectedKey = get_setting('device_key');
    $secret = get_setting('device_secret');

    if ($expectedKey === '' || $secret === '' || !hash_equals($expectedKey, $deviceKey)) {
        json_response(false, null, 'Unauthorized device key.', 401);
    }
    if (!ctype_digit($timestamp) || abs(time() - (int)$timestamp) > 300) {
        json_response(false, null, 'Request timestamp expired or invalid.', 401);
    }
    $computed = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
    if (!hash_equals($computed, strtolower($signature))) {
        json_response(false, null, 'Invalid HMAC signature.', 401);
    }

    touch_device_heartbeat();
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
