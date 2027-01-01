<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    public readonly string $method;

    /**
     * @param string $path Path relative to APP_URL, always starting with "/".
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, array{name: string, tmp_name: string, size: int, error: int}> $files
     * @param array<string, mixed> $cookies
     */
    public function __construct(
        string $method,
        public readonly string $path,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $server = [],
        private readonly array $files = [],
        private readonly array $cookies = [],
    ) {
        $method = strtoupper($method);
        $this->method = $method === 'HEAD' ? 'GET' : $method;
    }

    public static function fromGlobals(string $basePath): self
    {
        $path = explode('?', (string) ($_SERVER['REQUEST_URI'] ?? '/'), 2)[0];

        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath));
        }

        // Only single files that PHP really received through an upload
        $files = array_filter($_FILES, static fn (array $file): bool => is_string($file['name'])
            && ($file['error'] !== UPLOAD_ERR_OK || is_uploaded_file($file['tmp_name'])));

        return new self(
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            '/' . ltrim($path, '/'),
            $_GET,
            $_POST,
            $_SERVER,
            $files,
            $_COOKIE,
        );
    }

    /** Array values, e.g. ?key[]=x, are treated as not sent. */
    public function query(string $key, string $default = ''): string
    {
        $value = $this->query[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    public function post(string $key, string $default = ''): string
    {
        $value = $this->post[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    public function cookie(string $key, string $default = ''): string
    {
        $value = $this->cookies[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    /** @return array{name: string, tmp_name: string, size: int, error: int}|null */
    public function file(string $key): ?array
    {
        return $this->files[$key] ?? null;
    }

    /** PHP empties the whole form, including the CSRF token, when the body exceeds post_max_size. */
    public function exceedsPostLimit(): bool
    {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));

        return $limit > 0 && $this->post === [] && (int) ($this->server['CONTENT_LENGTH'] ?? 0) > $limit;
    }

    /** REMOTE_ADDR only, on purpose: the sender can forge X-Forwarded-For. */
    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '');
    }

    public function wantsJson(): bool
    {
        return str_contains((string) ($this->server['HTTP_ACCEPT'] ?? ''), 'application/json');
    }
}
