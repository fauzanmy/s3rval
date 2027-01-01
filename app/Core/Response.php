<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    /**
     * @param array<string, string|list<string>> $headers A list sends the header once per value, e.g. Set-Cookie.
     * @param string|null $imageOrigin Extra origin this page may load images from. App adds it to the CSP.
     */
    public function __construct(
        public readonly string $body = '',
        public readonly int $status = 200,
        public readonly array $headers = [],
        public readonly ?string $imageOrigin = null,
    ) {
    }

    /** @param array<string, string> $headers */
    public static function html(string $body, int $status = 200, array $headers = []): self
    {
        return new self($body, $status, $headers + ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public static function json(array $data, int $status = 200, array $headers = []): self
    {
        return new self(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            $status,
            $headers + ['Content-Type' => 'application/json'],
        );
    }

    /** 303 makes the browser always open the target with GET. */
    public static function redirect(string $location): self
    {
        return new self('', 303, ['Location' => $location]);
    }

    /** @param array<string, string|list<string>> $headers */
    public function withHeaders(array $headers): self
    {
        return new self($this->body, $this->status, $this->headers + $headers, $this->imageOrigin);
    }

    public function withImageOrigin(string $origin): self
    {
        return new self($this->body, $this->status, $this->headers, $origin);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header_remove('X-Powered-By');
        foreach ($this->headers as $name => $values) {
            foreach ((array) $values as $value) {
                // Set-Cookie is added, so that it does not replace the session cookie
                header($name . ': ' . $value, $name !== 'Set-Cookie');
            }
        }

        echo $this->body;
    }
}
