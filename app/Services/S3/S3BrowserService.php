<?php

declare(strict_types=1);

namespace App\Services\S3;

final class S3BrowserService
{
    public function __construct(
        private readonly S3Service $s3,
        private readonly ObjectKey $keys,
    ) {
    }

    /**
     * One page of a folder's contents. All paths in the result are relative to S3_PREFIX.
     *
     * @return array{
     *     folders: list<array{name: string, path: string}>,
     *     files: list<array{name: string, key: string, size: int, modified: \DateTimeImmutable}>,
     *     skipped: int,
     *     next: string|null
     * } skipped: number of keys with an unsupported name; next: token of the next page.
     */
    public function list(string $folder, string $query, int $limit, ?string $token): array
    {
        $current = $this->keys->folder($folder);
        $args = [
            'Prefix' => $this->keys->search($folder, $query),
            'Delimiter' => '/',
            'MaxKeys' => $limit,
        ];
        if ($token !== null) {
            $args['ContinuationToken'] = $token;
        }

        $result = $this->s3->execute('ListObjectsV2', $args);
        $folders = $files = [];
        $skipped = 0;

        foreach ($result['CommonPrefixes'] ?? [] as $item) {
            $path = $this->keys->relative($item['Prefix']);
            if ($path === null) {
                $skipped++;
                continue;
            }
            $folders[] = ['name' => ObjectKey::name($path), 'path' => $path];
        }

        foreach ($result['Contents'] ?? [] as $item) {
            // The marker object of this folder itself, not a file
            if ($item['Key'] === $current) {
                continue;
            }

            $key = $this->keys->relative($item['Key']);
            if ($key === null) {
                $skipped++;
                continue;
            }
            $files[] = [
                'name' => ObjectKey::name($key),
                'key' => $key,
                'size' => (int) $item['Size'],
                'modified' => local_time($item['LastModified']),
            ];
        }

        $next = ($result['IsTruncated'] ?? false) ? ($result['NextContinuationToken'] ?? null) : null;

        return ['folders' => $folders, 'files' => $files, 'skipped' => $skipped, 'next' => $next];
    }
}
