<?php

declare(strict_types=1);

namespace App\Services\S3;

use App\Core\HttpException;

/** A folder is a virtual prefix. An empty folder is represented by a marker object whose key ends with "/". */
final class S3FolderService
{
    private const BATCH = 1000;

    public function __construct(
        private readonly S3Service $s3,
        private readonly ObjectKey $keys,
        private readonly S3ObjectService $objects,
    ) {
    }

    public function create(string $parent, string $name): void
    {
        $folder = $this->keys->folder($this->keys->child($parent, $name));

        if ($this->contents($folder, 1) !== []) {
            throw new HttpException(409, 'A folder named "' . $name . '" already exists here.');
        }

        $this->s3->execute('PutObject', $this->objects->privateAcl() + [
            'Key' => $folder,
            'Body' => '',
            'ContentType' => 'application/x-directory',
        ]);
    }

    /**
     * Deletes at most 1000 objects under a folder. Called repeatedly until deleted and failed are empty:
     * only then has the listing proved that no objects remain.
     *
     * @return array{deleted: int, failed: list<string>} failed: names relative to the folder.
     */
    public function deleteBatch(string $path): array
    {
        if ($path === '') {
            throw new HttpException(400, 'The main folder cannot be deleted.');
        }

        $folder = $this->keys->folder($path);
        $keys = $this->contents($folder, self::BATCH);
        if ($keys === []) {
            return ['deleted' => 0, 'failed' => []];
        }

        $result = $this->s3->execute('DeleteObjects', [
            'Delete' => [
                'Objects' => array_map(static fn (string $key): array => ['Key' => $key], $keys),
                'Quiet' => true,
            ],
            '@http' => ['timeout' => 120],
        ]);

        $failed = [];
        foreach ($result['Errors'] ?? [] as $error) {
            $failed[] = substr((string) ($error['Key'] ?? ''), strlen($folder));
        }
        if ($failed !== []) {
            error_log(sprintf('S3 error: operation=DeleteObjects failed=%d code=%s', count($failed), $result['Errors'][0]['Code'] ?? '-'));
        }

        return ['deleted' => count($keys) - count($failed), 'failed' => $failed];
    }

    /** @return list<string> Full keys, including those whose names the application does not support. */
    private function contents(string $folder, int $limit): array
    {
        $result = $this->s3->execute('ListObjectsV2', ['Prefix' => $folder, 'MaxKeys' => $limit]);
        $keys = array_column($result['Contents'] ?? [], 'Key');

        // Last safeguard: never delete keys outside the folder, whatever the provider answers
        return array_values(array_filter($keys, static fn (string $key): bool => str_starts_with($key, $folder)));
    }
}
