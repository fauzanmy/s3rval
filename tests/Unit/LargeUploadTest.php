<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;
use App\Services\S3\ObjectKey;
use App\Services\S3\S3ObjectService;
use App\Services\S3\S3UploadService;
use App\Services\S3\StorageException;

$mb = 1024 * 1024;

/** The PHP limit is passed in directly, because upload_max_filesize cannot be changed while the tests run. */
$service = static function (array $responses = [], array &$calls = [], int $maxMb = 2048, ?int $phpLimit = null, bool $useAcl = true) use ($mb): S3UploadService {
    $s3 = fake_s3($responses, $calls);
    $keys = new ObjectKey('s3rval');

    return new S3UploadService($s3, $keys, new S3ObjectService($s3, $keys, $useAcl), $maxMb, $phpLimit ?? 20 * $mb);
};

/**
 * HTTP status of the refusal, or null if it was not refused.
 * The service is created outside arrow functions, because an arrow function copies $calls and the calls would not be recorded.
 */
$status = static function (Closure $action, mixed ...$args): ?int {
    try {
        $action(...$args);

        return null;
    } catch (HttpException | StorageException $e) {
        return $e->status;
    }
};

$file = static function (string $content = 'part'): array {
    $path = (string) tempnam(sys_get_temp_dir(), 's3rval-test-');
    file_put_contents($path, $content);
    register_shutdown_function(static fn (): bool => unlink($path));

    return ['name' => 'blob', 'tmp_name' => $path, 'size' => strlen($content), 'error' => UPLOAD_ERR_OK];
};
$part = static fn (int $number, int $size): array => ['PartNumber' => $number, 'ETag' => '"etag-' . $number . '"', 'Size' => $size];

$post = static function (string $path, array $data, array $responses, array &$calls = []): Response {
    $config = test_config();
    $session = new Session();
    (new AuthService($config['auth'], $session))->attempt('admin', 'test-password');
    $data += ['_token' => $session->csrfToken()];

    return (new App($config, $session, fake_s3($responses, $calls)))
        ->handle(new Request('POST', $path, [], $data, ['HTTP_ACCEPT' => 'application/json']));
};

return [
    'large upload: limits follow PHP and UPLOAD_MAX_MB' => static function () use ($service, $mb): void {
        $calls = [];
        // [UPLOAD_MAX_MB, PHP limit, part size, file limit]
        $cases = [
            [2048, 20 * $mb, 16 * $mb, 2048 * $mb],
            [2048, 8 * $mb, 8 * $mb, 2048 * $mb],
            [100000, 5 * $mb, 5 * $mb, 50000 * $mb],
            [2048, 2 * $mb, 0, 2 * $mb],
            [3, 20 * $mb, 0, 3 * $mb],
        ];
        foreach ($cases as [$maxMb, $phpLimit, $partSize, $limit]) {
            $uploads = $service([], $calls, $maxMb, $phpLimit);
            same($partSize, $uploads->partSize());
            same($limit, $uploads->limit());
        }
    },

    'large upload: starts a private upload under the prefix' => static function () use ($service, $mb): void {
        $calls = [];
        same('upload-1', $service([404, ['UploadId' => 'upload-1']], $calls)->start('videos/', 'a.mp4', 700 * $mb));
        same(['HeadObject', 'CreateMultipartUpload'], array_column($calls, 'operation'));
        same('s3rval/videos/a.mp4', $calls[1]['Key']);
        same('private', $calls[1]['ACL']);
        same('video/mp4', $calls[1]['ContentType']);

        $calls = [];
        $service([404, ['UploadId' => 'upload-1']], $calls, useAcl: false)->start('', 'a.mp4', 700 * $mb);
        same(false, isset($calls[1]['ACL']));
    },

    'large upload: refuses existing names and sizes over the limit' => static function () use ($service, $status, $mb): void {
        $calls = [];
        same(409, $status($service([[]], $calls)->start(...), '', 'a.mp4', 700 * $mb));
        same(413, $status($service([404], $calls)->start(...), '', 'a.mp4', 2048 * $mb + 1));
        same(413, $status($service([404], $calls, 2048, 2 * $mb)->start(...), '', 'a.mp4', 700 * $mb));
        same(400, $status($service([404], $calls)->start(...), '', 'a.mp4', 0));
        same(400, $status($service([], $calls)->start(...), '../', 'a.mp4', 700 * $mb));
        same(['HeadObject'], array_values(array_unique(array_column($calls, 'operation'))));
    },

    'large upload: sends one part' => static function () use ($service, $file): void {
        $calls = [];
        $service([[]], $calls)->storePart('videos/', 'a.mp4', '2~abc', 3, $file());
        same('UploadPart', $calls[0]['operation']);
        same('s3rval/videos/a.mp4', $calls[0]['Key']);
        same('2~abc', $calls[0]['UploadId']);
        same(3, $calls[0]['PartNumber']);
        same('part', $calls[0]['sent_body']);
    },

    'large upload: invalid parts never reach the provider' => static function () use ($service, $status, $file): void {
        $calls = [];
        $uploads = $service([], $calls);
        same(400, $status(static fn () => $uploads->storePart('', 'a.mp4', '', 1, $file())));
        same(400, $status(static fn () => $uploads->storePart('', 'a.mp4', "a\nb", 1, $file())));
        same(400, $status(static fn () => $uploads->storePart('', 'a.mp4', 'id', 0, $file())));
        same(400, $status(static fn () => $uploads->storePart('', 'a.mp4', 'id', 10001, $file())));
        same(400, $status(static fn () => $uploads->storePart('', '../a.mp4', 'id', 1, $file())));
        same(413, $status(static fn () => $uploads->storePart('', 'a.mp4', 'id', 1, ['size' => PHP_INT_MAX] + $file())));
        same([], $calls);
    },

    'large upload: joins the parts the provider lists' => static function () use ($service, $part, $mb): void {
        $calls = [];
        $service([
            ['Parts' => [$part(1, 16 * $mb)], 'IsTruncated' => true, 'NextPartNumberMarker' => 1],
            ['Parts' => [$part(2, 100)], 'IsTruncated' => false],
            404,
            [],
        ], $calls)->finish('', 'a.mp4', 'id', 16 * $mb + 100);

        same(['ListParts', 'ListParts', 'HeadObject', 'CompleteMultipartUpload'], array_column($calls, 'operation'));
        same(1, $calls[1]['PartNumberMarker']);
        same([
            ['PartNumber' => 1, 'ETag' => '"etag-1"'],
            ['PartNumber' => 2, 'ETag' => '"etag-2"'],
        ], $calls[3]['MultipartUpload']['Parts']);
    },

    'large upload: is not completed when incomplete or the name was taken' => static function () use ($service, $status, $part): void {
        $calls = [];
        same(409, $status($service([['Parts' => [$part(1, 100)]]], $calls)->finish(...), '', 'a.mp4', 'id', 200));
        same(409, $status($service([[]], $calls)->finish(...), '', 'a.mp4', 'id', 200));
        same(409, $status($service([['Parts' => [$part(1, 200)]], []], $calls)->finish(...), '', 'a.mp4', 'id', 200));
        same(['ListParts', 'ListParts', 'ListParts', 'HeadObject'], array_column($calls, 'operation'));
    },

    'large upload: cancel removes the parts' => static function () use ($post): void {
        $calls = [];
        same(200, $post('/files/upload/cancel', ['path' => 'videos/', 'name' => 'a.mp4', 'upload' => 'id'], [[]], $calls)->status);
        same('AbortMultipartUpload', $calls[0]['operation']);
        same('s3rval/videos/a.mp4', $calls[0]['Key']);
        same('id', $calls[0]['UploadId']);
    },

    'large upload: every step needs a valid token' => static function () use ($post): void {
        $calls = [];
        foreach (['start', 'part', 'finish', 'cancel'] as $step) {
            same(403, $post('/files/upload/' . $step, ['_token' => '', 'name' => 'a.mp4', 'upload' => 'id'], [], $calls)->status);
        }
        same([], $calls);
    },
];
