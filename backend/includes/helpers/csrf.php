<?php
declare(strict_types=1);

/**
 * Starts session safely and provides CSRF token helpers.
 */
function ensure_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'use_strict_mode' => true,
        ]);
    }
}

function csrf_token(): string
{
    ensure_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    ensure_session();
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function set_flash(string $key, string $message): void
{
    ensure_session();
    $_SESSION['_flash'][$key] = $message;
}

function get_flash(string $key): string
{
    ensure_session();
    $msg = (string)($_SESSION['_flash'][$key] ?? '');
    unset($_SESSION['_flash'][$key]);
    return $msg;
}
