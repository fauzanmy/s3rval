<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;

/** Sends a request as a logged-in admin. $calls contains the S3 operations that were sent. */
$open = static function (string $path, array $query, array $responses, array &$calls = [], array $s3 = [], array $server = [], array $cookies = []): Response {
    $config = test_config();
    $config['s3'] = $s3 + $config['s3'];
    // The hash is regenerated in every config, so the login is repeated without clearing the session
    $listings = $_SESSION['listings'] ?? [];
    (new AuthService($config['auth'], new Session()))->attempt('admin', 'test-password');
    $_SESSION['listings'] = $listings;

    return (new App($config, new Session(), fake_s3($responses, $calls)))
        ->handle(new Request('GET', $path, $query, [], $server, [], $cookies));
};

$modified = new DateTimeImmutable('2026-12-29 03:30', new DateTimeZone('UTC'));
$object = static fn (string $key, int $size = 10): array => ['Key' => $key, 'Size' => $size, 'LastModified' => $modified];
$head = ['ContentLength' => 2048, 'LastModified' => $modified, 'ContentType' => 'image/jpeg'];
$owner = ['Grantee' => ['Type' => 'CanonicalUser', 'ID' => 'me'], 'Permission' => 'FULL_CONTROL'];
$everyone = ['Grantee' => ['Type' => 'Group', 'URI' => 'http://acs.amazonaws.com/groups/global/AllUsers'], 'Permission' => 'READ'];
$acl = static fn (array ...$grants): array => ['Owner' => ['ID' => 'me'], 'Grants' => $grants];
$public = ['public_url' => 'https://files.example.com'];
$json = ['HTTP_ACCEPT' => 'application/json'];

return [
    'files: list shows folders and files under the prefix' => static function () use ($open, $object): void {
        $calls = [];
        $response = $open('/', ['path' => 'images/'], [[
            'CommonPrefixes' => [['Prefix' => 's3rval/images/2026/']],
            'Contents' => [$object('s3rval/images/', 0), $object('s3rval/images/<b>.jpg', 1536)],
            'IsTruncated' => false,
        ]], $calls);

        same(200, $response->status);
        same('ListObjectsV2', $calls[0]['operation']);
        same('test-bucket', $calls[0]['Bucket']);
        same('s3rval/images/', $calls[0]['Prefix']);
        same('/', $calls[0]['Delimiter']);
        same(true, str_contains($response->body, 'path=images%2F2026%2F'));
        same(true, str_contains($response->body, '&lt;b&gt;.jpg'));
        same(false, str_contains($response->body, '<b>.jpg'));
        same(true, str_contains($response->body, '1.5 KB'));
        same(true, str_contains($response->body, '29 Dec 2026, 10:30'));
        // This folder's marker object is not counted as a file
        same(true, str_contains($response->body, '2 items on this page'));
    },

    'files: an empty prefix lists the whole bucket' => static function () use ($open, $object): void {
        $calls = [];
        $response = $open('/', [], [[
            'CommonPrefixes' => [['Prefix' => '2022/'], ['Prefix' => 'arsip/']],
            'Contents' => [$object('index.html')],
        ]], $calls, ['prefix' => '']);

        same(200, $response->status);
        same('', $calls[0]['Prefix']);
        same(true, str_contains($response->body, 'path=2022%2F'));
        same(true, str_contains($response->body, 'path=arsip%2F'));
        same(true, str_contains($response->body, 'key=index.html'));
        same(true, str_contains($response->body, 'None (whole bucket)'));
    },

    'files: unsupported names are counted, not shown' => static function () use ($open, $object): void {
        $response = $open('/', [], [['Contents' => [$object('s3rval/a//b.txt')]]]);
        same(true, str_contains($response->body, '1 item is hidden'));
    },

    'files: search uses the start of the name' => static function () use ($open): void {
        $calls = [];
        $open('/', ['path' => 'images/', 'q' => 'ph', 'size' => '50'], [[]], $calls);
        same('s3rval/images/ph', $calls[0]['Prefix']);
        same(50, $calls[0]['MaxKeys']);
    },

    'files: the chosen page size is remembered' => static function () use ($open): void {
        $calls = [];
        $cookie = $open('/', ['size' => '50'], [[]], $calls)->headers['Set-Cookie'];
        same(['s3rval_page_size=50; Path=/s3rval/; Max-Age=31536000; HttpOnly; SameSite=Lax'], $cookie);

        $remembered = ['s3rval_page_size' => '50'];
        $response = $open('/', ['path' => 'images/'], [[]], $calls, cookies: $remembered);
        same(50, $calls[1]['MaxKeys']);
        same(false, isset($response->headers['Set-Cookie']));
        same(true, str_contains($response->body, '<option value="50" selected>'));

        // A new choice wins, including the default size
        $open('/', ['size' => '25'], [[]], $calls, cookies: $remembered);
        same(25, $calls[2]['MaxKeys']);
        // Sizes that are not offered are ignored
        $response = $open('/', ['size' => '999'], [[]], $calls, cookies: ['s3rval_page_size' => '5000']);
        same(25, $calls[3]['MaxKeys']);
        same(false, isset($response->headers['Set-Cookie']));
    },

    'files: the grid shows small images from signed URLs and icons for the rest' => static function () use ($open, $object): void {
        $calls = [];
        $response = $open('/', ['view' => 'grid'], [['Contents' => [
            $object('s3rval/a b.JPG'),
            $object('s3rval/empty.png', 0),
            $object('s3rval/huge.png', 10 * 1024 * 1024 + 1),
            $object('s3rval/report.pdf'),
        ]]], $calls);

        same(200, $response->status);
        // Signed locally: the listing is the only request
        same(1, count($calls));
        same(1, preg_match_all('/<img src="([^"]+)"[^>]* data-preview>/', $response->body, $images));
        $url = html_entity_decode($images[1][0]);
        same(true, str_starts_with($url, 'https://s3.example.com/test-bucket/s3rval/a%20b.JPG?'));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        same('3600', $query['X-Amz-Expires']);
        same(false, str_contains($response->body, 'test-secret'));
        same(true, str_contains($response->body, '#file-earmark-pdf'));
        same(true, str_contains($response->headers['Content-Security-Policy'], "img-src 'self' data: https://s3.example.com;"));
    },

    'files: the list has no previews and a strict image policy' => static function () use ($open, $object): void {
        $response = $open('/', [], [['Contents' => [$object('s3rval/a.jpg')]]]);
        same(false, str_contains($response->body, 'data-preview'));
        same(true, str_contains($response->headers['Content-Security-Policy'], "img-src 'self' data:;"));
    },

    'files: the chosen view is remembered' => static function () use ($open, $object): void {
        $calls = [];
        $listing = [['Contents' => [$object('s3rval/a.jpg')]]];
        $response = $open('/', ['size' => '50', 'view' => 'grid'], $listing, $calls);
        same([
            's3rval_page_size=50; Path=/s3rval/; Max-Age=31536000; HttpOnly; SameSite=Lax',
            's3rval_view=grid; Path=/s3rval/; Max-Age=31536000; HttpOnly; SameSite=Lax',
        ], $response->headers['Set-Cookie']);

        $remembered = ['s3rval_view' => 'grid'];
        $response = $open('/', [], $listing, $calls, cookies: $remembered);
        same(true, str_contains($response->body, 'data-preview'));
        same(false, isset($response->headers['Set-Cookie']));

        same(false, str_contains($open('/', ['view' => 'list'], $listing, $calls, cookies: $remembered)->body, 'data-preview'));
        // Unknown views are ignored
        $response = $open('/', ['view' => 'other'], $listing, $calls, cookies: ['s3rval_view' => 'other']);
        same(false, str_contains($response->body, 'data-preview'));
        same(false, isset($response->headers['Set-Cookie']));
    },

    'files: paging uses the tokens of the provider' => static function () use ($open): void {
        $calls = [];
        $first = $open('/', [], [['IsTruncated' => true, 'NextContinuationToken' => 'token-2']], $calls);
        same(true, str_contains($first->body, 'href="/s3rval/?size=25&amp;page=2"'));
        same(false, isset($calls[0]['ContinuationToken']));

        $second = $open('/', ['page' => '2'], [['IsTruncated' => false]], $calls);
        same('token-2', $calls[1]['ContinuationToken']);
        same(true, str_contains($second->body, '<a class="page-link" href="/s3rval/?size=25">Previous</a>'));

        // Tokens of another listing are not used
        same('/s3rval/?path=images%2F&size=25', $open('/', ['path' => 'images/', 'page' => '2'], [], $calls)->headers['Location']);
        // A token rejected by the provider leads back to the first page
        same('/s3rval/?size=25', $open('/', ['page' => '2'], [400], $calls)->headers['Location']);
    },

    'files: paths outside the prefix never reach the provider' => static function () use ($open): void {
        $calls = [];
        same(400, $open('/', ['path' => '../other/'], [], $calls)->status);
        foreach (['/files/show', '/files/download', '/files/url'] as $path) {
            same(400, $open($path, ['key' => '../secret.txt'], [], $calls)->status);
            same(400, $open($path, [], [], $calls)->status);
        }
        same([], $calls);
    },

    'files: storage errors show a readable message' => static function () use ($open, $json): void {
        $response = $open('/', [], [403]);
        same(502, $response->status);
        same(true, str_contains($response->body, 'The provider denied access.'));
        same(502, $open('/files/url', ['key' => 'a.txt'], [403], server: $json)->status);
    },

    'files: details show the ACL and the public URL only when public' => static function () use ($open, $head, $acl, $owner, $everyone, $public): void {
        $url = 'https://files.example.com/s3rval/my%20photos/a%23b.jpg';
        $key = ['key' => 'my photos/a#b.jpg'];

        $response = $open('/files/show', $key, [$head, $acl($owner, $everyone)], s3: $public);
        same(200, $response->status);
        same(true, str_contains($response->body, $url));

        same(false, str_contains($open('/files/show', $key, [$head, $acl($owner)], s3: $public)->body, $url));
        // An ACL that could not be read is not treated as private or public
        $unknown = $open('/files/show', $key, [$head, 403], s3: $public)->body;
        same(true, str_contains($unknown, 'Unknown'));
        same(false, str_contains($unknown, $url));
    },

    'files: a missing file gives 404' => static function () use ($open): void {
        foreach (['/files/show', '/files/download', '/files/url'] as $path) {
            same(404, $open($path, ['key' => 'gone.txt'], [404])->status);
        }
    },

    'files: download redirects to a signed URL for an attachment' => static function () use ($open, $head): void {
        $response = $open('/files/download', ['key' => "docs/résumé \"1\".pdf"], [$head]);
        same(303, $response->status);

        $location = $response->headers['Location'];
        same(true, str_starts_with($location, 'https://s3.example.com/test-bucket/s3rval/docs/'));
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        same('300', $query['X-Amz-Expires']);
        same(true, isset($query['X-Amz-Signature']));
        same("attachment; filename=\"r__sum__ _1_.pdf\"; filename*=UTF-8''r%C3%A9sum%C3%A9%20%221%22.pdf", $query['response-content-disposition']);
        same(false, str_contains($location, 'test-secret'));
    },

    'files: copy URL only answers for public files' => static function () use ($open, $head, $acl, $owner, $everyone, $public, $json): void {
        $ask = static fn (array $responses, array $s3): Response => $open('/files/url', ['key' => 'a.jpg'], $responses, s3: $s3, server: $json);

        $response = $ask([$head, $acl($owner, $everyone)], $public);
        same(200, $response->status);
        same('https://files.example.com/s3rval/a.jpg', json_decode($response->body, true)['url']);

        $write = ['Permission' => 'WRITE'] + $everyone;
        foreach ([$acl($owner), $acl($owner, $everyone, $write), 403] as $answer) {
            $response = $ask([$head, $answer], $public);
            same(409, $response->status);
            same(false, isset(json_decode($response->body, true)['url']));
        }

        same(409, $ask([$head], ['public_url' => ''])->status);
        // ACL disabled: no ACL operations, and the message says that access has not been checked
        $response = $ask([$head], ['use_acl' => false] + $public);
        same(200, $response->status);
        same(true, str_contains($response->body, 'has not checked'));
    },
];
