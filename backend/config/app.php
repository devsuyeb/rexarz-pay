<?php
declare(strict_types=1);

/**
 * Application configuration & .env loader.
 */
function load_env(string $path): void
{
    if (!file_exists($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $trimmed, 2);
        $name = trim($name);
        $value = trim($value);
        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }
        if (!array_key_exists($name, $_ENV)) {
            $_ENV[$name] = $value;
            putenv("$name=$value");
        }
    }
}

load_env(__DIR__ . '/../.env');

function env_val(string $key, string $default = ''): string
{
    return (string)($_ENV[$key] ?? getenv($key) ?: $default);
}

define('APP_NAME', env_val('APP_NAME', 'BD MFS Gateway'));
define('APP_URL', rtrim(env_val('APP_URL', 'http://localhost:8000'), '/'));
define('APP_ENV', env_val('APP_ENV', 'production'));
define('APP_TIMEZONE', env_val('APP_TIMEZONE', 'Asia/Dhaka'));
define('VERIFICATION_WINDOW_MINUTES', max(1, (int)env_val('VERIFICATION_WINDOW_MINUTES', '30')));

date_default_timezone_set(APP_TIMEZONE);
