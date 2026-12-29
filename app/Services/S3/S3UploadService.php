<?php

declare(strict_types=1);

namespace App\Services\S3;

use App\Core\HttpException;
use GuzzleHttp\Psr7\MimeType;

final class S3UploadService
{
    /** S3 rules: every part except the last is at least 5 MB, and there are at most 10,000 parts. */
    private const MIN_PART = 5 * 1024 * 1024;
    private const MAX_PARTS = 10000;
    private const PREFERRED_PART = 16 * 1024 * 1024;

    /** Room for form fields and multipart boundaries within post_max_size. */
    private const FORM_OVERHEAD = 16 * 1024;

    private readonly int $phpLimit;

    /** @param int|null $phpLimit Limit of one request in bytes. Only set by tests. */
    public function __construct(
        private readonly S3Service $s3,
        private readonly ObjectKey $keys,
        private readonly S3ObjectService $objects,
        private readonly int $maxMegabytes,
        ?int $phpLimit = null,
    ) {
        $this->phpLimit = $phpLimit ?? self::phpLimit();
    }

    /** Effective limit of one file in bytes. */
    public function limit(): int
    {
        $max = $this->maxMegabytes * 1024 * 1024;

        return $this->partSize() > 0 ? min($max, $this->partSize() * self::MAX_PARTS) : $this->requestLimit();
    }

    /** Size of one part. Larger files are sent in parts. 0 if the PHP limit is too small for that. */
    public function partSize(): int
    {
        $size = min(self::PREFERRED_PART, $this->requestLimit());

        return $size >= self::MIN_PART ? $size : 0;
    }

    /** File limit within one request: the smaller of UPLOAD_MAX_MB and the PHP limit. */
    private function requestLimit(): int
    {
        return min($this->maxMegabytes * 1024 * 1024, $this->phpLimit);
    }

    private static function phpLimit(): int
    {
        $limits = [ini_parse_quantity((string) ini_get('upload_max_filesize'))];

        // 0 means unlimited
        $post = ini_parse_quantity((string) ini_get('post_max_size'));
        if ($post > 0) {
            $limits[] = max(0, $post - self::FORM_OVERHEAD);
        }

        return min(array_filter($limits, static fn (int $limit): bool => $limit > 0) ?: [PHP_INT_MAX]);
    }

    /**
     * Sends one file to a folder. Existing files are not overwritten.
     *
     * @param array{name: string, tmp_name: string, size: int, error: int} $file
     */
    public function store(string $folder, array $file): void
    {
        $this->assertReceived($file);
        $key = $this->newKey($folder, $file['name']);

        // SourceFile is streamed from disk, not loaded into memory
        $this->s3->execute('PutObject', $this->objects->privateAcl() + [
            'Key' => $key,
            'SourceFile' => $file['tmp_name'],
            'ContentType' => $this->contentType($file['name']),
            '@http' => ['timeout' => 3600],
        ]);
    }

    /** @return string Upload ID from the provider, sent back by the browser in the next steps. */
    public function start(string $folder, string $name, int $size): string
    {
        $key = $this->newKey($folder, $name);
        if ($size < 1) {
            throw new HttpException(400, 'The size of this file is not valid.');
        }
        if ($this->partSize() === 0 || $size > $this->limit()) {
            throw new HttpException(413, 'This file is larger than ' . format_bytes($this->limit()) . '.');
        }

        $result = $this->s3->execute('CreateMultipartUpload', $this->objects->privateAcl() + [
            'Key' => $key,
            'ContentType' => $this->contentType($name),
        ]);

        return (string) $result['UploadId'];
    }

    /** @param array{name: string, tmp_name: string, size: int, error: int} $file */
    public function storePart(string $folder, string $name, string $upload, int $number, array $file): void
    {
        $id = $this->uploadId($folder, $name, $upload);
        if ($number < 1 || $number > self::MAX_PARTS) {
            throw new HttpException(400, 'This upload is not valid. Start again.');
        }
        $this->assertReceived($file);

        $this->s3->execute('UploadPart', $id + [
            'PartNumber' => $number,
            'SourceFile' => $file['tmp_name'],
            '@http' => ['timeout' => 3600],
        ]);
    }

    /** Joins the parts into one object. The list of parts is read from the provider, not from the browser. */
    public function finish(string $folder, string $name, string $upload, int $size): void
    {
        $id = $this->uploadId($folder, $name, $upload);
        $parts = $this->parts($id);

        if (array_sum(array_column($parts, 'Size')) !== $size || $size > $this->limit()) {
            throw new HttpException(409, 'The file did not arrive completely. Try again.');
        }
        // Checked again, because a large upload can take a long time
        $this->newKey($folder, $name);

        $this->s3->execute('CompleteMultipartUpload', $id + [
            'MultipartUpload' => ['Parts' => array_map(
                static fn (array $part): array => ['PartNumber' => (int) $part['PartNumber'], 'ETag' => $part['ETag']],
                $parts,
            )],
            '@http' => ['timeout' => 3600],
        ]);
    }

    /** Discards the parts already sent. */
    public function cancel(string $folder, string $name, string $upload): void
    {
        $this->s3->execute('AbortMultipartUpload', $this->uploadId($folder, $name, $upload));
    }

    /**
     * @param array{Key: string, UploadId: string} $id
     * @return list<array<string, mixed>>
     */
    private function parts(array $id): array
    {
        $parts = [];
        $marker = [];

        do {
            $result = $this->s3->execute('ListParts', $id + $marker);
            $page = $result['Parts'] ?? [];
            array_push($parts, ...$page);
            $marker = ['PartNumberMarker' => (int) ($result['NextPartNumberMarker'] ?? 0)];
        } while (($result['IsTruncated'] ?? false) && $page !== [] && count($parts) < self::MAX_PARTS);

        return $parts;
    }

    /** @return array{Key: string, UploadId: string} The key is always computed again, so it stays under S3_PREFIX. */
    private function uploadId(string $folder, string $name, string $upload): array
    {
        if (preg_match('/^[\x21-\x7E]{1,1024}$/D', $upload) !== 1) {
            throw new HttpException(400, 'This upload is not valid. Start again.');
        }

        return ['Key' => $this->keys->object($this->keys->child($folder, $name)), 'UploadId' => $upload];
    }

    /** Full key for a new file. Not atomic: two simultaneous uploads with the same name can still collide. */
    private function newKey(string $folder, string $name): string
    {
        $key = $this->keys->child($folder, $name);
        if ($this->objects->exists($key)) {
            throw new HttpException(409, 'A file with this name already exists in this folder.');
        }

        return $this->keys->object($key);
    }

    private function contentType(string $name): string
    {
        return MimeType::fromFilename($name) ?? 'application/octet-stream';
    }

    /** @param array{name: string, tmp_name: string, size: int, error: int} $file */
    private function assertReceived(array $file): void
    {
        $tooLarge = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || ($file['error'] === UPLOAD_ERR_OK && $file['size'] > $this->requestLimit());

        if ($tooLarge) {
            throw new HttpException(413, 'This file is larger than ' . format_bytes($this->requestLimit()) . '.');
        }
        if (in_array($file['error'], [UPLOAD_ERR_PARTIAL, UPLOAD_ERR_NO_FILE], true)) {
            throw new HttpException(400, 'The file did not arrive completely. Try again.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('PHP could not store the upload, error code ' . $file['error'] . '.');
        }
    }
}
