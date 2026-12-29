<?php

declare(strict_types=1);

namespace App\Core;

/** An error whose message is safe to show to the user. */
final class HttpException extends \RuntimeException
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}
