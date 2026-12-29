<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;

/** Sends a POST as a logged-in admin. */
$post = static function (string $path, array $data, array $responses, array &$calls = [], bool $useAcl = true): Response {
    $config = test_config();
    $config['s3']['use_acl'] = $useAcl;
    $session = new Session();
    (new AuthService($config['auth'], $session))->attempt('admin', 'test-password');
    $data += ['_token' => $session->csrfToken()];

    return (new App($config, $session, fake_s3($responses, $calls)))
        ->handle(new Request('POST', $path, [], $data, ['HTTP_ACCEPT' => 'text/html']));
};
$operations = static fn (array $calls): array => array_column($calls, 'operation');

$head = static fn (int $size = 2048): array => [
    'ContentLength' => $size,
    'LastModified' => new DateTimeImmutable('2026-12-29 10:30'),
    'ContentType' => 'image/jpeg',
    'ETag' => '"abc"',
];
$everyone = 'http://acs.amazonaws.com/groups/global/AllUsers';
$grant = static fn (string $uri): array => ['Grantee' => ['Type' => 'Group', 'URI' => $uri], 'Permission' => 'READ'];
$acl = static fn (array ...$grants): array => [
    'Owner' => ['ID' => 'me'],
    'Grants' => [['Grantee' => ['Type' => 'CanonicalUser', 'ID' => 'me'], 'Permission' => 'FULL_CONTROL'], ...$grants],
];
$private = $acl();
$public = $acl($grant($everyone));
$custom = $acl($grant('http://acs.amazonaws.com/groups/global/AuthenticatedUsers'));

$rename = ['key' => 'images/a.jpg', 'name' => 'b.jpg'];

return [
    'rename: copies, verifies, then deletes the original' => static function () use ($post, $operations, $head, $public, $rename): void {
        $calls = [];
        $response = $post('/files/rename', $rename, [$head(), 404, $public, [], $head(), $public, []], $calls);

        same(['HeadObject', 'HeadObject', 'GetObjectAcl', 'CopyObject', 'HeadObject', 'GetObjectAcl', 'DeleteObject'], $operations($calls));
        same('s3rval/images/b.jpg', $calls[3]['Key']);
        same('test-bucket/s3rval/images/a.jpg', $calls[3]['CopySource']);
        same('public-read', $calls[3]['ACL']);
        same('s3rval/images/a.jpg', $calls[6]['Key']);
        same('/s3rval/files/show?key=images%2Fb.jpg', $response->headers['Location']);
        same('success', $_SESSION['flash']['type']);
    },

    'rename: special characters in the source name are encoded' => static function () use ($post, $head, $private): void {
        $calls = [];
        $post('/files/rename', ['key' => 'a/50% +é?.txt', 'name' => 'b.txt'], [$head(), 404, $private, [], $head(), $private, []], $calls);
        same('test-bucket/s3rval/a/50%25%20%2B%C3%A9%3F.txt', $calls[3]['CopySource']);
        same('private', $calls[3]['ACL']);
    },

    'rename: sends no ACL when S3_USE_ACL is off' => static function () use ($post, $operations, $head, $rename): void {
        $calls = [];
        $post('/files/rename', $rename, [$head(), 404, [], $head(), []], $calls, false);
        same(['HeadObject', 'HeadObject', 'CopyObject', 'HeadObject', 'DeleteObject'], $operations($calls));
        same(false, isset($calls[2]['ACL']));
    },

    'rename: stops before copying when it is not safe' => static function () use ($post, $operations, $head, $custom, $rename): void {
        // Name taken, name check failed, custom ACL, unreadable ACL
        foreach ([[$head(), $head()], [$head(), 403], [$head(), 404, $custom], [$head(), 404, 403]] as $responses) {
            $calls = [];
            $post('/files/rename', $rename, $responses, $calls);
            same(count($responses), count($calls));
            same([], array_intersect(['CopyObject', 'DeleteObject'], $operations($calls)));
            same('danger', $_SESSION['flash']['type']);
        }
    },

    'rename: refuses invalid names' => static function () use ($post, $operations, $head): void {
        foreach (['', '..', 'x/b.jpg'] as $name) {
            $calls = [];
            $post('/files/rename', ['key' => 'images/a.jpg', 'name' => $name], [$head()], $calls);
            same(['HeadObject'], $operations($calls));
            same('danger', $_SESSION['flash']['type']);
        }
        $calls = [];
        $post('/files/rename', ['key' => '../a.jpg', 'name' => 'b.jpg'], [], $calls);
        same([], $calls);
    },

    'rename: keeps the original when the copy is not confirmed' => static function () use ($post, $operations, $head, $private, $public, $rename): void {
        $before = [$head(), 404, $private];
        // Copy failed, destination missing, different size, different ACL, unreadable destination ACL
        foreach ([[500], [[], 404], [[], $head(1)], [[], $head(), $public], [[], $head(), 403]] as $after) {
            $calls = [];
            $post('/files/rename', $rename, [...$before, ...$after], $calls);
            same(count($before) + count($after), count($calls));
            same(false, in_array('DeleteObject', $operations($calls), true));
            same('danger', $_SESSION['flash']['type']);
        }
    },

    'rename: says so when the original could not be deleted' => static function () use ($post, $head, $private, $rename): void {
        $post('/files/rename', $rename, [$head(), 404, $private, [], $head(), $private, 403]);
        same('danger', $_SESSION['flash']['type']);
        same(true, str_contains($_SESSION['flash']['message'], 'both may exist'));
    },

    'rename: large files are copied in parts' => static function () use ($post, $operations, $head, $private): void {
        $calls = [];
        $large = $head(700 * 1024 * 1024);
        $part = ['CopyPartResult' => ['ETag' => '"part"']];
        $post('/files/rename', ['key' => 'a%20b.zip', 'name' => 'c.zip'], [
            $large, 404, $private,
            $large, ['UploadId' => 'upload-1'], $part, $part, [],
            $large, $private, [],
        ], $calls);

        same(['HeadObject', 'CreateMultipartUpload', 'UploadPartCopy', 'UploadPartCopy', 'CompleteMultipartUpload'], array_slice($operations($calls), 3, 5));
        same('private', $calls[4]['ACL']);
        same('image/jpeg', $calls[4]['ContentType']);
        same('/test-bucket/s3rval/a%2520b.zip', $calls[5]['CopySource']);
        same('bytes=0-536870911', $calls[5]['CopySourceRange']);
        same('bytes=536870912-734003199', $calls[6]['CopySourceRange']);
        same('DeleteObject', $calls[10]['operation']);
        same('success', $_SESSION['flash']['type']);
    },

    'rename: a failed copy in parts is cleaned up' => static function () use ($post, $operations, $head, $private, $rename): void {
        $calls = [];
        $large = $head(700 * 1024 * 1024);
        $part = ['CopyPartResult' => ['ETag' => '"part"']];
        $post('/files/rename', $rename, [$large, 404, $private, $large, ['UploadId' => 'upload-1'], 500, $part, []], $calls);

        same('AbortMultipartUpload', end($calls)['operation']);
        same('upload-1', end($calls)['UploadId']);
        same(false, in_array('DeleteObject', $operations($calls), true));
        same('danger', $_SESSION['flash']['type']);
    },

    'rename: a source that disappears before a copy in parts is reported' => static function () use ($post, $operations, $head, $private, $rename): void {
        $calls = [];
        $post('/files/rename', $rename, [$head(700 * 1024 * 1024), 404, $private, 404], $calls);
        same(['HeadObject', 'HeadObject', 'GetObjectAcl', 'HeadObject'], $operations($calls));
        same('danger', $_SESSION['flash']['type']);
    },

    'access: success only after the provider confirms it' => static function () use ($post, $private, $public): void {
        // [provider responses, message type]
        $cases = [
            [[[], $public], 'success'],
            [[[], $private], 'danger'],
            [[[], 403], 'warning'],
            [[403], 'danger'],
        ];
        foreach ($cases as [$responses, $type]) {
            $calls = [];
            $response = $post('/files/visibility', ['key' => 'a.jpg', 'visibility' => 'public'], $responses, $calls);
            same('PutObjectAcl', $calls[0]['operation']);
            same('s3rval/a.jpg', $calls[0]['Key']);
            same('public-read', $calls[0]['ACL']);
            same($type, $_SESSION['flash']['type']);
            same('/s3rval/files/show?key=a.jpg', $response->headers['Location']);
        }

        $calls = [];
        $post('/files/visibility', ['key' => 'a.jpg', 'visibility' => 'private'], [[], $private], $calls);
        same('private', $calls[0]['ACL']);
        same('success', $_SESSION['flash']['type']);
    },

    'access: invalid requests never reach the provider' => static function () use ($post): void {
        $calls = [];
        $post('/files/visibility', ['key' => 'a.jpg', 'visibility' => 'public-read-write'], [], $calls);
        same('danger', $_SESSION['flash']['type']);
        $post('/files/visibility', ['key' => '../a.jpg', 'visibility' => 'public'], [], $calls);
        same('danger', $_SESSION['flash']['type']);
        $post('/files/visibility', ['key' => 'a.jpg', 'visibility' => 'public'], [], $calls, false);
        same('danger', $_SESSION['flash']['type']);
        foreach (['/files/rename', '/files/visibility'] as $path) {
            same(403, $post($path, ['_token' => '', 'key' => 'a.jpg'], [], $calls)->status);
        }
        same([], $calls);
    },
];
