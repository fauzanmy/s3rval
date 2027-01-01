<?php

declare(strict_types=1);

namespace App\Services\S3;

use App\Core\HttpException;

final class S3ObjectService
{
    private const ACLS = ['public' => 'public-read', 'private' => 'private'];
    /** Image types that browsers can display. */
    private const PREVIEW_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'];
    /** Previews load the original file, so larger images only get an icon. */
    private const PREVIEW_MAX_SIZE = 10 * 1024 * 1024;
    private const ALL_USERS = 'http://acs.amazonaws.com/groups/global/AllUsers';

    public function __construct(
        private readonly S3Service $s3,
        private readonly ObjectKey $keys,
        public readonly bool $aclEnabled,
    ) {
    }

    /** @return array{name: string, key: string, size: int, modified: \DateTimeImmutable, type: string} */
    public function find(string $key): array
    {
        $fullKey = $this->keys->object($key);

        try {
            $result = $this->s3->execute('HeadObject', ['Key' => $fullKey]);
        } catch (StorageException $e) {
            throw $e->status === 404 ? new HttpException(404, 'This file does not exist or was deleted.') : $e;
        }

        return [
            'name' => ObjectKey::name($key),
            'key' => $key,
            'size' => (int) $result['ContentLength'],
            'modified' => local_time($result['LastModified']),
            'type' => ($result['ContentType'] ?? '') ?: 'application/octet-stream',
        ];
    }

    public function exists(string $key): bool
    {
        try {
            $this->s3->execute('HeadObject', ['Key' => $this->keys->object($key)]);

            return true;
        } catch (StorageException $e) {
            return $e->status === 404 ? false : throw $e;
        }
    }

    /** S3 treats a deletion as successful even if the file no longer exists. */
    public function delete(string $key): void
    {
        $this->s3->execute('DeleteObject', ['Key' => $this->keys->object($key)]);
    }

    /**
     * Renames a file within the same folder: copy, check the result, and only then delete the source.
     *
     * @return string The new relative key.
     */
    public function rename(string $key, string $name): string
    {
        $size = $this->find($key)['size'];
        $target = $this->keys->child(ObjectKey::parent($key), $name);

        // Not atomic, the same as for uploads
        if ($this->exists($target)) {
            throw new HttpException(409, 'A file named "' . $name . '" already exists in this folder.');
        }

        // CopyObject does not copy the ACL
        $visibility = $this->aclEnabled ? $this->visibility($key) : null;
        if ($visibility === 'custom') {
            throw new HttpException(409, 'This file has custom access rules that a rename would lose, so it was not renamed.');
        }
        if ($visibility === 'unknown') {
            throw new HttpException(409, 'The access of this file could not be read, so it was not renamed. If the provider does not support ACLs, set S3_USE_ACL to false.');
        }

        try {
            $this->s3->copy($this->keys->object($key), $this->keys->object($target), $size, self::ACLS[$visibility] ?? null);
            $verified = $this->find($target)['size'] === $size
                && ($visibility === null || $this->visibility($target) === $visibility);
        } catch (HttpException | StorageException $e) {
            throw new HttpException(502, 'The file was not renamed and the original is unchanged. ' . $e->getMessage()
                . ' A copy named "' . $name . '" may exist.');
        }
        if (! $verified) {
            throw new HttpException(502, 'The copy named "' . $name . '" does not match the original, so the original was kept. Check both files.');
        }

        try {
            $this->delete($key);
        } catch (StorageException $e) {
            throw new HttpException(502, 'The file was copied to "' . $name . '", but the original could not be deleted, so both may exist. ' . $e->getMessage());
        }

        return $target;
    }

    /**
     * Changes the ACL, then reads it back from the provider.
     *
     * @return bool false if the provider accepted the change but the result cannot be read.
     */
    public function setVisibility(string $key, string $visibility): bool
    {
        $fullKey = $this->keys->object($key);
        $acl = self::ACLS[$visibility] ?? throw new HttpException(400, 'This access setting is not valid.');
        if (! $this->aclEnabled) {
            throw new HttpException(409, 'Access cannot be changed because S3_USE_ACL is off.');
        }

        $this->s3->execute('PutObjectAcl', ['Key' => $fullKey, 'ACL' => $acl]);

        $actual = $this->visibility($key);
        if ($actual !== $visibility && $actual !== 'unknown') {
            throw new HttpException(502, 'The provider accepted the change, but the file is still not ' . $visibility . '.');
        }

        return $actual === $visibility;
    }

    /**
     * ACL arguments for a new object. Empty if S3_USE_ACL=false, because no ACL may be sent then.
     *
     * @return array<string, string>
     */
    public function privateAcl(): array
    {
        return $this->aclEnabled ? ['ACL' => 'private'] : [];
    }

    /**
     * ACL status, not a guarantee of access: a bucket policy also has an effect.
     *
     * @return 'public'|'private'|'custom'|'unknown'
     */
    public function visibility(string $key): string
    {
        $fullKey = $this->keys->object($key);
        if (! $this->aclEnabled) {
            return 'unknown';
        }

        try {
            $acl = $this->s3->execute('GetObjectAcl', ['Key' => $fullKey]);
        } catch (StorageException) {
            return 'unknown';
        }

        $owner = $acl['Owner']['ID'] ?? null;
        $public = false;

        foreach ($acl['Grants'] ?? [] as $grant) {
            $grantee = $grant['Grantee'] ?? [];
            if ($owner !== null && ($grantee['ID'] ?? null) === $owner) {
                continue;
            }
            if (($grantee['URI'] ?? null) === self::ALL_USERS && ($grant['Permission'] ?? null) === 'READ') {
                $public = true;
                continue;
            }

            return 'custom';
        }

        return $public ? 'public' : 'private';
    }

    /** Download URL straight to the provider. Only the time to start the download is limited. */
    public function downloadUrl(string $key): string
    {
        $name = ObjectKey::name($key);
        $fallback = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);

        return $this->s3->signedUrl('GetObject', [
            'Key' => $this->keys->object($key),
            'ResponseContentDisposition' => 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($name),
        ], '+5 minutes');
    }

    /**
     * Signed URL for an <img> in the grid. It lasts longer than a download URL, because images load when scrolled to.
     *
     * @return string|null null if the file is not an image that can be shown, or is too large.
     */
    public function previewUrl(string $key, int $size): ?string
    {
        $type = strtolower(pathinfo(ObjectKey::name($key), PATHINFO_EXTENSION));
        if (! in_array($type, self::PREVIEW_TYPES, true) || $size < 1 || $size > self::PREVIEW_MAX_SIZE) {
            return null;
        }

        return $this->s3->signedUrl('GetObject', ['Key' => $this->keys->object($key)], '+1 hour');
    }
}
