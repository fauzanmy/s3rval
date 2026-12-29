<?php

declare(strict_types=1);

namespace App\Services\S3;

/** An error from the provider, with a message that is safe to show to the user. */
final class StorageException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}
