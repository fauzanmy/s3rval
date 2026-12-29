<?php

declare(strict_types=1);

namespace App\Services;

/** Limits login attempts per IP address, with counters stored as files. */
final class LoginThrottle
{
    public const MAX_ATTEMPTS = 5;
    public const WINDOW = 900;

    public function __construct(private readonly string $directory)
    {
    }

    /**
     * Records an attempt before the password is checked, so that parallel requests cannot get past the limit.
     *
     * @return int Seconds to wait, or 0 if the attempt is allowed.
     */
    public function hit(string $ip, ?int $now = null): int
    {
        $now ??= time();
        $this->removeExpired($now);

        $file = $this->open($ip);
        try {
            [$start, $count] = array_map('intval', explode(' ', (string) stream_get_contents($file))) + [0, 0];

            if ($now - $start >= self::WINDOW) {
                [$start, $count] = [$now, 0];
            }
            if ($count >= self::MAX_ATTEMPTS) {
                return $start + self::WINDOW - $now;
            }

            ftruncate($file, 0);
            rewind($file);
            fwrite($file, $start . ' ' . ($count + 1));

            return 0;
        } finally {
            fclose($file);
        }
    }

    public function clear(string $ip): void
    {
        $file = $this->open($ip);
        ftruncate($file, 0);
        fclose($file);
    }

    /** @return resource The locked file; the lock is released when the file is closed. */
    private function open(string $ip)
    {
        $file = @fopen($this->directory . '/login-' . hash('sha256', $this->network($ip)), 'c+');

        if ($file === false || ! flock($file, LOCK_EX)) {
            throw new \RuntimeException('Login attempts cannot be recorded in storage/cache.');
        }

        return $file;
    }

    /** One IPv6 user usually holds a whole /64, so addresses are counted per network. */
    private function network(string $ip): string
    {
        $binary = @inet_pton($ip);

        return $binary !== false && strlen($binary) === 16 ? bin2hex(substr($binary, 0, 8)) : $ip;
    }

    private function removeExpired(int $now): void
    {
        if (random_int(1, 50) !== 1) {
            return;
        }

        foreach (glob($this->directory . '/login-*') ?: [] as $path) {
            if ($now - (int) @filemtime($path) > self::WINDOW) {
                @unlink($path);
            }
        }
    }
}
