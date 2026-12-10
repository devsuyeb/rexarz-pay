<?php
declare(strict_types=1);

/**
 * Escapes output for safe HTML rendering.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Normalizes a Bangladeshi mobile number (e.g. +88017... -> 017...).
 */
function clean_phone(string $phone): string
{
    $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
    if (str_starts_with($digits, '880') && strlen($digits) >= 13) {
        $digits = '0' . substr($digits, 3);
    }
    return substr($digits, 0, 20);
}

/**
 * Normalizes a Transaction ID to uppercase alphanumeric.
 */
function clean_trx(string $trx): string
{
    return strtoupper(trim(preg_replace('/[^A-Za-z0-9_-]/', '', $trx) ?? ''));
}

/**
 * Validates supported MFS provider slug.
 */
function is_valid_provider(string $provider): bool
{
    return in_array($provider, ['bkash', 'nagad', 'rocket', 'upay'], true);
}
