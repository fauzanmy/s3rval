<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    public const LIFETIME = 7200;

    public function start(string $basePath, bool $secure): void
    {
        session_cache_limiter('');
        session_name('s3rval_session');
        session_start([
            'use_strict_mode' => true,
            'use_only_cookies' => true,
            'gc_maxlifetime' => self::LIFETIME,
            'cookie_lifetime' => 0,
            'cookie_path' => $basePath . '/',
            'cookie_secure' => $secure,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
        ]);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    /** Releases the session lock before long work, so that other pages can still be opened. Do not write after this. */
    public function release(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /** Empties the session and changes its ID, for login and logout. */
    public function reset(): void
    {
        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function flash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    /** @return array{type: string, message: string}|null */
    public function takeFlash(): ?array
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        return $flash;
    }

    public function csrfToken(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public function isValidCsrf(string $token): bool
    {
        $expected = $_SESSION['csrf'] ?? '';

        return $expected !== '' && hash_equals($expected, $token);
    }
}
