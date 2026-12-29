<?php

/**
 * Loads .env and the configuration. Configuration problems are collected in $config['errors'],
 * then displayed by App without including the values.
 */

declare(strict_types=1);

use App\Core\Config;

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';

// Error details only go to the log. Function arguments are not logged because they can contain credentials.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1');
if (is_writable($root . '/storage/logs')) {
    ini_set('error_log', $root . '/storage/logs/app.log');
}

$errors = [];
if (! is_readable($root . '/.env')) {
    $errors[] = 'The .env file is missing or cannot be read. Copy .env.example to .env and fill it in.';
} else {
    try {
        // Mutable: values in .env override the server environment, because .env is the primary source
        Dotenv\Dotenv::createMutable($root)->load();
    } catch (Dotenv\Exception\ExceptionInterface) {
        // The original message can contain parts of secret values, so it is neither displayed nor logged
        $errors[] = 'The .env file has a syntax error. Put values that contain spaces or # in quotes.';
    }
}

$timezone = ($_ENV['APP_TIMEZONE'] ?? '') ?: 'UTC';
date_default_timezone_set(Config::isTimezone($timezone) ? $timezone : 'UTC');

$config = [
    'root' => $root,
    'app' => require $root . '/config/app.php',
    'auth' => require $root . '/config/auth.php',
    's3' => require $root . '/config/s3.php',
];
$config['errors'] = $errors ?: Config::errors($config);

return $config;
