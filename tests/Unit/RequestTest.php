<?php

declare(strict_types=1);

use App\Core\Request;

$path = static function (string $uri, string $base): string {
    $_SERVER['REQUEST_URI'] = $uri;

    return Request::fromGlobals($base)->path;
};

return [
    'request: path is relative to the subdirectory' => static function () use ($path): void {
        same('/login', $path('/s3rval/login?x=1', '/s3rval'));
        same('/', $path('/s3rval/', '/s3rval'));
        same('/', $path('/s3rval', '/s3rval'));
        same('/s3rval-other/login', $path('/s3rval-other/login', '/s3rval'));
        same('/login', $path('/login', ''));
    },

    'request: array input is ignored' => static function (): void {
        $request = new Request('POST', '/', ['key' => ['a']], ['key' => ['a']]);
        same('', $request->query('key'));
        same('', $request->post('key'));
    },

    'request: X-Forwarded-For is not trusted' => static function (): void {
        $request = new Request('GET', '/', [], [], ['REMOTE_ADDR' => '192.0.2.1', 'HTTP_X_FORWARDED_FOR' => '192.0.2.9']);
        same('192.0.2.1', $request->ip());
    },
];
