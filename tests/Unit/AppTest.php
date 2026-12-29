<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

$send = static function (array $config, string $method, string $path, array $post = [], array $server = []): Response {
    return (new App($config, new Session(), fake_s3([[]])))
        ->handle(new Request($method, $path, [], $post, $server + ['REMOTE_ADDR' => '192.0.2.1']));
};
$credentials = static fn (string $password = 'test-password'): array => [
    '_token' => (new Session())->csrfToken(),
    'username' => 'admin',
    'password' => $password,
];

return [
    'app: pages need a login' => static function () use ($send): void {
        foreach (['/', '/connection', '/files/show', '/files/download', '/files/url'] as $path) {
            $response = $send(test_config(), 'GET', $path);
            same(303, $response->status);
            same('/s3rval/login', $response->headers['Location']);
        }
    },

    'app: JSON requests get 401 instead of a redirect' => static function () use ($send): void {
        same(401, $send(test_config(), 'GET', '/', [], ['HTTP_ACCEPT' => 'application/json'])->status);
    },

    'app: unknown pages and methods' => static function () use ($send): void {
        same(404, $send(test_config(), 'GET', '/nothing')->status);
        $response = $send(test_config(), 'DELETE', '/login');
        same(405, $response->status);
        same('GET, POST', $response->headers['Allow']);
    },

    'app: login page has a token and security headers' => static function () use ($send): void {
        $response = $send(test_config(), 'GET', '/login');
        same(200, $response->status);
        same(true, str_contains($response->body, 'value="' . $_SESSION['csrf'] . '"'));
        same('nosniff', $response->headers['X-Content-Type-Options']);
        same(true, str_contains($response->headers['Content-Security-Policy'], "default-src 'self'"));
    },

    'app: login without a valid token is refused' => static function () use ($send, $credentials): void {
        same(403, $send(test_config(), 'POST', '/login', ['_token' => 'wrong'] + $credentials())->status);
        same(false, isset($_SESSION['auth']));
    },

    'app: login, open a page and log out' => static function () use ($send, $credentials): void {
        $config = test_config();
        $before = $credentials();

        same('/s3rval/', $send($config, 'POST', '/login', $before)->headers['Location']);
        same(200, $send($config, 'GET', '/')->status);
        same(200, $send($config, 'GET', '/connection')->status);
        // The old token is no longer valid after login
        same(403, $send($config, 'POST', '/logout', $before)->status);

        same('/s3rval/login', $send($config, 'POST', '/logout', $credentials())->headers['Location']);
        same('/s3rval/login', $send($config, 'GET', '/')->headers['Location']);
    },

    'app: wrong password is refused, then throttled' => static function () use ($send, $credentials): void {
        $config = test_config();
        for ($i = 0; $i < 5; $i++) {
            same(422, $send($config, 'POST', '/login', $credentials('wrong'))->status);
        }
        // Even the correct password is refused while throttled
        $response = $send($config, 'POST', '/login', $credentials());
        same(429, $response->status);
        same(true, isset($response->headers['Retry-After']));
    },

    'app: changing the password ends the session' => static function () use ($send, $credentials): void {
        $config = test_config();
        $send($config, 'POST', '/login', $credentials());
        $config['auth']['password_hash'] = password_hash('new-password', PASSWORD_BCRYPT, ['cost' => 4]);
        same('/s3rval/login', $send($config, 'GET', '/')->headers['Location']);
    },

    'app: an idle session ends' => static function () use ($send, $credentials): void {
        $config = test_config();
        $send($config, 'POST', '/login', $credentials());
        $_SESSION['auth_seen'] = time() - Session::LIFETIME - 1;
        same('/s3rval/login', $send($config, 'GET', '/')->headers['Location']);
    },

    'app: configuration errors stop every page' => static function () use ($send): void {
        $config = ['errors' => ['S3_PREFIX is <required>.']] + test_config();
        $response = $send($config, 'GET', '/login');
        same(500, $response->status);
        same(true, str_contains($response->body, 'S3_PREFIX is &lt;required&gt;.'));
    },

    'app: submitted username is escaped' => static function () use ($send, $credentials): void {
        $post = ['username' => '"><script>x</script>'] + $credentials('wrong');
        same(false, str_contains($send(test_config(), 'POST', '/login', $post)->body, '<script>x'));
    },
];
