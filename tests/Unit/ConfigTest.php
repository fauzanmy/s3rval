<?php

declare(strict_types=1);

use App\Core\Config;

$check = static function (string $section, string $key, mixed $value): int {
    $config = test_config();
    $config[$section][$key] = $value;

    return count(Config::errors($config));
};

return [
    'config: valid configuration has no errors' => static fn () => same([], Config::errors(test_config())),

    'config: required values cannot be empty' => static function () use ($check): void {
        foreach (['access_key', 'secret_key', 'region', 'bucket', 'endpoint'] as $key) {
            same(1, $check('s3', $key, ''));
        }
        same(1, $check('auth', 'username', ''));
        same(1, $check('auth', 'password_hash', ''));
    },

    'config: the prefix can be empty but not missing' => static function () use ($check): void {
        same(0, $check('s3', 'prefix', ''));
        same(1, $check('s3', 'prefix', null));
    },

    'config: unsafe prefixes are refused' => static function () use ($check): void {
        foreach (['..', 'a/../b', './a', 'a//b', "a\nb", "a\xFF"] as $prefix) {
            same(1, $check('s3', 'prefix', $prefix));
        }
        same(0, $check('s3', 'prefix', 'team/files'));
    },

    'config: wrong formats are refused' => static function () use ($check): void {
        same(1, $check('auth', 'password_hash', 'plain-password'));
        same(1, $check('app', 'url', 'localhost/s3rval'));
        same(1, $check('app', 'timezone', 'Asia/Nowhere'));
        same(1, $check('app', 'upload_max_mb', '0'));
        same(1, $check('s3', 'use_acl', null));
    },

    'config: messages never contain the value' => static function (): void {
        $config = test_config();
        $config['auth']['password_hash'] = 'plain-password';
        same(false, str_contains(implode(' ', Config::errors($config)), 'plain-password'));
    },
];
