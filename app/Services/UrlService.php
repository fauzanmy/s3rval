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
}
