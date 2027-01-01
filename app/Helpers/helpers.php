<?php

declare(strict_types=1);

if (! function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (! function_exists('url')) {
    /**
     * Application path, following the subdirectory in APP_URL. Full http(s) URLs are returned unchanged.
     *
     * @param array<string, scalar> $query
     */
    function url(string $path = '', array $query = []): string
    {
        if (preg_match('~^https?://~i', $path) === 1) {
            return $path;
        }

        $base = rtrim((string) parse_url($_ENV['APP_URL'] ?? '', PHP_URL_PATH), '/');

        return $base . '/' . ltrim($path, '/')
            . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    }
}

if (! function_exists('folder_url')) {
    /** File list page of a folder; an empty string means the main folder. */
    function folder_url(string $path): string
    {
        return url('', $path === '' ? [] : ['path' => $path]);
    }
}

if (! function_exists('asset')) {
    function asset(string $path): string
    {
        return url('assets/' . ltrim($path, '/'));
    }
}

if (! function_exists('icon')) {
    /** Icon from the SVG sprite. It is decorative, so give its button or link an accessible name. */
    function icon(string $name, string $class = ''): string
    {
        return '<svg class="' . e(trim('icon ' . $class)) . '" aria-hidden="true" focusable="false">'
            . '<use href="' . e(asset('icons/icons.svg') . '#' . $name) . '"></use></svg>';
    }
}

if (! function_exists('file_icon')) {
    function file_icon(string $name): string
    {
        return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'heic', 'bmp', 'ico', 'tif', 'tiff' => 'image',
            'mp4', 'webm', 'mov', 'mkv', 'avi', 'm4v' => 'file-earmark-play',
            'mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac' => 'file-earmark-music',
            'zip', 'rar', '7z', 'tar', 'gz' => 'archive',
            'pdf' => 'file-earmark-pdf',
            'doc', 'docx', 'odt', 'rtf' => 'file-earmark-word',
            'xls', 'xlsx', 'ods', 'csv' => 'file-earmark-spreadsheet',
            'ppt', 'pptx', 'odp' => 'file-earmark-slides',
            'html', 'css', 'js', 'ts', 'json', 'xml', 'php', 'py', 'sh', 'sql', 'yml', 'yaml' => 'file-earmark-code',
            default => 'file-earmark-text',
        };
    }
}

if (! function_exists('format_bytes')) {
    function format_bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = (float) $bytes;
        $unit = 0;

        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return number_format($size, $unit === 0 || $size >= 10 ? 0 : 1) . ' ' . $units[$unit];
    }
}

if (! function_exists('local_time')) {
    /** Time from the provider (UTC) in the APP_TIMEZONE time zone. */
    function local_time(DateTimeInterface $time): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($time)
            ->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }
}

if (! function_exists('json_attr')) {
    /** JSON that is safe to use as an HTML attribute value. */
    function json_attr(array $data): string
    {
        return e(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
