<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\S3\ObjectKey;

final class UrlService
{
    public function __construct(
        private readonly string $publicUrl,
        private readonly ObjectKey $keys,
    ) {
    }

    /** Public URL from S3_PUBLIC_URL, or null if it is not set. The caller checks the access status. */
    public function publicUrl(string $key): ?string
    {
        $segments = array_map('rawurlencode', explode('/', $this->keys->object($key)));

        return $this->publicUrl === '' ? null : $this->publicUrl . '/' . implode('/', $segments);
    }

    /** Scheme, host and port of a URL, as used in the Content-Security-Policy. */
    public function origin(string $url): string
    {
        $parts = parse_url($url);

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
