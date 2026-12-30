<?php

declare(strict_types=1);

namespace App\Services\S3;

use App\Core\HttpException;

/**
 * The only place where full keys are built. Input from the browser is always relative to S3_PREFIX,
 * and every result of the methods here is guaranteed to be under that prefix. An empty prefix is the whole bucket.
 */
final class ObjectKey
{
    private const MAX_BYTES = 1024;

    private readonly string $root;

    public function __construct(string $prefix)
    {
        // The trailing slash keeps "s3rval/" from letting "s3rval-other/" through
        $this->root = $prefix === '' ? '' : $prefix . '/';
    }

    /** Full key of a file. */
    public function object(string $relative): string
    {
        return $this->valid($relative) ? $this->root . $relative : $this->refuse();
    }

    /** Full prefix of a folder, always ending with "/". An empty string means the main folder. */
    public function folder(string $relative): string
    {
        if ($relative === '') {
            return $this->root;
        }

        $name = str_ends_with($relative, '/') ? substr($relative, 0, -1) : $relative;

        return $this->valid($name, 1) ? $this->root . $name . '/' : $this->refuse();
    }

    /** Prefix for finding names that start with $query in a folder. */
    public function search(string $folder, string $query): string
    {
        $prefix = $this->folder($folder) . $query;

        if (str_contains($query, '/') || ! $this->isText($query) || strlen($prefix) > self::MAX_BYTES) {
            throw new HttpException(400, 'This search is not valid. Use the start of a name, without slashes.');
        }

        return $prefix;
    }

    /** Relative path of a name inside a folder. The name must not contain "/". */
    public function child(string $folder, string $name): string
    {
        if (str_contains($name, '/') || ! $this->valid($name)) {
            throw new HttpException(400, 'This name is not valid. It cannot be empty, "." or "..", or contain slashes.');
        }

        $relative = substr($this->folder($folder), strlen($this->root)) . $name;

        return $this->valid($relative) ? $relative : $this->refuse();
    }

    /** Last segment. basename() is not used because it depends on the locale. */
    public static function name(string $relative): string
    {
        $segments = explode('/', rtrim($relative, '/'));

        return end($segments);
    }

    /** The folder that contains this file or folder; an empty string means the main folder. */
    public static function parent(string $relative): string
    {
        $relative = rtrim($relative, '/');

        return substr($relative, 0, strlen($relative) - strlen(self::name($relative)));
    }

    /** Relative key of a full key, or null if the application cannot manage that key. */
    public function relative(string $key): ?string
    {
        if (! str_starts_with($key, $this->root)) {
            return null;
        }

        $relative = substr($key, strlen($this->root));
        $name = str_ends_with($relative, '/') ? substr($relative, 0, -1) : $relative;

        return $this->valid($name, strlen($relative) - strlen($name)) ? $relative : null;
    }

    private function valid(string $relative, int $extraBytes = 0): bool
    {
        return $this->isText($relative)
            && array_intersect(explode('/', $relative), ['', '.', '..']) === []
            && strlen($this->root . $relative) + $extraBytes <= self::MAX_BYTES;
    }

    /** Valid UTF-8 without control characters. */
    private function isText(string $value): bool
    {
        return preg_match('/^\P{Cc}*$/Du', $value) === 1;
    }

    private function refuse(): never
    {
        throw new HttpException(400, 'This file or folder path is not valid.');
    }
}
