<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;

/** Sends a POST as a logged-in admin. */
$post = static function (string $path, array $data, array $responses, array &$calls = [], array $files = [], array $s3 = [], array $server = []): Response {
    $config = test_config();
    $config['s3'] = $s3 + $config['s3'];
    $session = new Session();
    (new AuthService($config['auth'], $session))->attempt('admin', 'test-password');
    $data += ['_token' => $session->csrfToken()];

    return (new App($config, $session, fake_s3($responses, $calls)))
        ->handle(new Request('POST', $path, [], $data, $server + ['HTTP_ACCEPT' => 'text/html'], $files));
};
$json = ['HTTP_ACCEPT' => 'application/json'];

$file = static function (string $name = 'photo.jpg', string $content = 'content', int $error = UPLOAD_ERR_OK): array {
    $path = (string) tempnam(sys_get_temp_dir(), 's3rval-test-');
    file_put_contents($path, $content);
    register_shutdown_function(static fn (): bool => unlink($path));

    return ['file' => ['name' => $name, 'tmp_name' => $path, 'size' => strlen($content), 'error' => $error]];
};
$listed = static fn (string ...$keys): array => ['Contents' => array_map(static fn (string $key): array => ['Key' => $key], $keys)];

return [
    'upload: stores a new private object in the folder' => static function () use ($post, $file, $json): void {
        $calls = [];
        $response = $post('/files/upload', ['path' => 'images/'], [404, []], $calls, $file(), server: $json);

        same(201, $response->status);
        same(['HeadObject', 'PutObject'], array_column($calls, 'operation'));
        same('s3rval/images/photo.jpg', $calls[1]['Key']);
        same('private', $calls[1]['ACL']);
        same('image/jpeg', $calls[1]['ContentType']);
        same('content', $calls[1]['sent_body']);
    },

    'upload: sends no ACL when S3_USE_ACL is off' => static function () use ($post, $file, $json): void {
        $calls = [];
        $post('/files/upload', ['path' => ''], [404, []], $calls, $file(), ['use_acl' => false], $json);
        same('s3rval/photo.jpg', $calls[1]['Key']);
        same(false, isset($calls[1]['ACL']));
    },

    'upload: never replaces an existing file' => static function () use ($post, $file, $json): void {
        $calls = [];
        same(409, $post('/files/upload', ['path' => ''], [[]], $calls, $file(), server: $json)->status);
        // A failed check must not continue to a write either
        same(502, $post('/files/upload', ['path' => ''], [403], $calls, $file(), server: $json)->status);
        same(['HeadObject', 'HeadObject'], array_column($calls, 'operation'));
    },

    'upload: bad files and names never reach the provider' => static function () use ($post, $file, $json): void {
        $calls = [];
        $status = static function (array $files, string $path = '') use ($post, $json, &$calls): int {
            return $post('/files/upload', ['path' => $path], [], $calls, $files, server: $json)->status;
        };

        same(400, $status([]));
        same(400, $status($file('..')));
        same(400, $status($file('a/b.txt')));
        same(400, $status($file(), '../other/'));
        same(400, $status($file(error: UPLOAD_ERR_PARTIAL)));
        same(413, $status($file(error: UPLOAD_ERR_INI_SIZE)));
        $large = $file();
        $large['file']['size'] = PHP_INT_MAX;
        same(413, $status($large));
        same(500, $status($file(error: UPLOAD_ERR_CANT_WRITE)));
        same([], $calls);
    },

    'upload: a body over post_max_size gets a clear answer' => static function () use ($json): void {
        $config = test_config();
        $session = new Session();
        (new AuthService($config['auth'], $session))->attempt('admin', 'test-password');
        // PHP empties $_POST, so the CSRF token is missing too
        $server = $json + ['CONTENT_LENGTH' => (string) (1 << 50)];
        $response = (new App($config, $session, fake_s3([])))->handle(new Request('POST', '/files/upload', [], [], $server));
        same(ini_parse_quantity((string) ini_get('post_max_size')) > 0 ? 413 : 403, $response->status);
    },

    'folder: create writes a marker object' => static function () use ($post): void {
        $calls = [];
        $response = $post('/folders/create', ['path' => 'images/', 'name' => '2026'], [[], []], $calls);
        same('/s3rval/?path=images%2F', $response->headers['Location']);
        same('s3rval/images/2026/', $calls[1]['Key']);
        same('', $calls[1]['sent_body']);
        same('success', $_SESSION['flash']['type']);
    },

    'folder: create refuses existing and invalid names' => static function () use ($post, $listed): void {
        $calls = [];
        $post('/folders/create', ['path' => '', 'name' => 'images'], [$listed('s3rval/images/a.jpg')], $calls);
        same('danger', $_SESSION['flash']['type']);
        foreach (['', '..', 'a/b'] as $name) {
            $post('/folders/create', ['path' => '', 'name' => $name], [], $calls);
            same('danger', $_SESSION['flash']['type']);
        }
        same(['ListObjectsV2'], array_column($calls, 'operation'));
    },

    'folder: delete repeats until nothing is listed' => static function () use ($post, $listed, $json): void {
        $calls = [];
        // Keys outside the folder in the provider's answer must be ignored
        $first = $listed('s3rval/images/', 's3rval/images/a//b.jpg', 's3rval/images-other/c.jpg');
        $response = json_decode($post('/folders/delete', ['path' => 'images/'], [$first, []], $calls, server: $json)->body, true);
        same(2, $response['deleted']);
        same(false, $response['done']);
        same('s3rval/images/', $calls[0]['Prefix']);
        same(1000, $calls[0]['MaxKeys']);
        same(['s3rval/images/', 's3rval/images/a//b.jpg'], array_column($calls[1]['Delete']['Objects'], 'Key'));
        same(base64_encode(md5($calls[1]['sent_body'], true)), $calls[1]['sent_md5']);

        $response = json_decode($post('/folders/delete', ['path' => 'images/'], [[]], $calls, server: $json)->body, true);
        same(true, $response['done']);
        same('/s3rval/', $response['redirect']);
    },

    'folder: delete reports objects the provider refused' => static function () use ($post, $listed, $json): void {
        $errors = ['Errors' => [['Key' => 's3rval/images/locked.jpg', 'Code' => 'AccessDenied']]];
        $responses = [$listed('s3rval/images/a.jpg', 's3rval/images/locked.jpg'), $errors];
        $response = json_decode($post('/folders/delete', ['path' => 'images/'], $responses, server: $json)->body, true);
        same(1, $response['deleted']);
        same(1, $response['failed']);
        same(['locked.jpg'], $response['examples']);
        same(false, $response['done']);
    },

    'folder: the main folder and other prefixes cannot be deleted' => static function () use ($post, $json): void {
        $calls = [];
        foreach (['', '/', '../', 'a/../../b/'] as $path) {
            same(400, $post('/folders/delete', ['path' => $path], [], $calls, server: $json)->status);
            // With an empty prefix this would be the whole bucket
            same(400, $post('/folders/delete', ['path' => $path], [], $calls, s3: ['prefix' => ''], server: $json)->status);
        }
        same([], $calls);
    },

    'file: delete removes one object and returns to its folder' => static function () use ($post): void {
        $calls = [];
        $response = $post('/files/delete', ['key' => 'images/a.jpg'], [[]], $calls);
        same('/s3rval/?path=images%2F', $response->headers['Location']);
        same('DeleteObject', $calls[0]['operation']);
        same('s3rval/images/a.jpg', $calls[0]['Key']);
        same('success', $_SESSION['flash']['type']);
    },

    'file: a failed delete is not reported as success' => static function () use ($post): void {
        $post('/files/delete', ['key' => 'images/a.jpg'], [403]);
        same('danger', $_SESSION['flash']['type']);
        same(400, $post('/files/delete', ['key' => '../a.jpg'], [])->status);
    },

    'changes: a missing token is refused' => static function () use ($post): void {
        $calls = [];
        foreach (['/files/upload', '/files/delete', '/folders/create', '/folders/delete'] as $path) {
            same(403, $post($path, ['_token' => '', 'key' => 'a.jpg', 'path' => 'a/'], [], $calls)->status);
        }
        same([], $calls);
    },
];
