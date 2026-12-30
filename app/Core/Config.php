<?php

declare(strict_types=1);

namespace App\Core;

/** Checks the configuration. Messages only name the variable, never its value. */
final class Config
{
    /**
     * @param array<string, mixed> $config
     * @return list<string>
     */
    public static function errors(array $config): array
    {
        ['app' => $app, 'auth' => $auth, 's3' => $s3] = $config;
        $errors = [];

        if (! self::isHttpUrl($app['url'])) {
            $errors[] = 'APP_URL must be a full http:// or https:// URL without a query string.';
        }
        if (! self::isTimezone($app['timezone'])) {
            $errors[] = 'APP_TIMEZONE is not a known time zone, e.g. Asia/Jakarta.';
        }
        if (filter_var($app['upload_max_mb'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            $errors[] = 'UPLOAD_MAX_MB must be a whole number of 1 or more.';
        }

        if ($auth['username'] === '') {
            $errors[] = 'AUTH_USERNAME is required.';
        }
        if ($auth['password_hash'] === '') {
            $errors[] = 'AUTH_PASSWORD_HASH is required. See .env.example for how to create it.';
        } elseif (password_get_info($auth['password_hash'])['algo'] === null) {
            $errors[] = 'AUTH_PASSWORD_HASH is not a valid hash. Put the output of password_hash() in quotes, not the password.';
        }

        $required = [
            'access_key' => 'S3_ACCESS_KEY',
            'secret_key' => 'S3_SECRET_KEY',
            'region' => 'S3_REGION',
            'bucket' => 'S3_BUCKET',
        ];
        foreach ($required as $key => $variable) {
            if ($s3[$key] === '') {
                $errors[] = $variable . ' is required.';
            }
        }

        if (! self::isHttpUrl($s3['endpoint'])) {
            $errors[] = 'S3_ENDPOINT must be a full http:// or https:// URL.';
        }
        if ($s3['public_url'] !== '' && ! self::isHttpUrl($s3['public_url'])) {
            $errors[] = 'S3_PUBLIC_URL must be empty or a full http:// or https:// URL.';
        }
        if ($s3['prefix'] === null) {
            $errors[] = 'S3_PREFIX is missing. Set it to a folder, or to "" to manage the whole bucket.';
        } elseif (! self::isPrefix($s3['prefix'])) {
            $errors[] = 'S3_PREFIX cannot contain empty, "." or ".." segments.';
        }

        $booleans = [
            'APP_DEBUG' => $app['debug'],
            'S3_USE_PATH_STYLE_ENDPOINT' => $s3['path_style'],
            'S3_USE_ACL' => $s3['use_acl'],
        ];
        foreach ($booleans as $variable => $value) {
            if ($value === null) {
                $errors[] = $variable . ' must be true or false.';
            }
        }

        // Needed by the login throttle
        if (! is_writable($config['root'] . '/storage/cache')) {
            $errors[] = 'The storage/cache directory must be writable by PHP.';
        }

        return $errors;
    }

    public static function isTimezone(string $timezone): bool
    {
        return in_array($timezone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true);
    }

    private static function isHttpUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && preg_match('~^https?://[^?#]+$~i', $url) === 1;
    }

    private static function isPrefix(string $prefix): bool
    {
        // Empty means the whole bucket
        if ($prefix === '') {
            return true;
        }
        if (preg_match('/^[^\x00-\x1F\x7F]+$/u', $prefix) !== 1) {
            return false;
        }

        return array_intersect(explode('/', $prefix), ['', '.', '..']) === [];
    }
}
