<?php

declare(strict_types=1);

namespace App\Core;

/** Paths are always fixed: object keys are sent in the query string or body, not as path segments. */
final class Router
{
    /** @var array<string, array<string, array{handler: \Closure, public: bool}>> */
    private array $routes = [];

    /** All routes require login unless marked as public. */
    public function get(string $path, \Closure $handler, bool $public = false): void
    {
        $this->routes[$path]['GET'] = ['handler' => $handler, 'public' => $public];
    }

    public function post(string $path, \Closure $handler, bool $public = false): void
    {
        $this->routes[$path]['POST'] = ['handler' => $handler, 'public' => $public];
    }

    /** @return array{handler: \Closure, public: bool} */
    public function match(Request $request): array
    {
        $methods = $this->routes[$request->path]
            ?? throw new HttpException(404, 'This page does not exist.');

        return $methods[$request->method]
            ?? throw new HttpException(405, 'This action is not allowed here.', ['Allow' => implode(', ', array_keys($methods))]);
    }
}
