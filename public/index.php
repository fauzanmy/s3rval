<?php

declare(strict_types=1);

$root = dirname(__DIR__);

if (! is_file($root . '/vendor/autoload.php')) {
    http_response_code(500);
    exit('Dependencies are missing. Run "composer install" in the application directory.');
}

$config = require $root . '/bootstrap/app.php';
$basePath = rtrim(url(), '/');

// PHP's built-in server always serves the application at the root, so assets in a subdirectory would not be found
if (PHP_SAPI === 'cli-server' && $basePath !== '') {
    $config['errors'][] = 'APP_URL contains the path ' . $basePath . ', but the PHP development server has no subdirectory. '
        . 'Use the address you started it with, e.g. APP_URL=http://localhost:8080.';
    $_ENV['APP_URL'] = $basePath = '';
}

$session = new App\Core\Session();
if ($config['errors'] === []) {
    $session->start($basePath, str_starts_with(strtolower($config['app']['url']), 'https://'));
}

(new App\Core\App($config, $session))
    ->handle(App\Core\Request::fromGlobals($basePath))
    ->send();
