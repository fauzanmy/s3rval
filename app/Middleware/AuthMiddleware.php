<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

final class AuthMiddleware
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    /** Null means the request may continue. */
    public function guard(Request $request): ?Response
    {
        if ($this->auth->check()) {
            return null;
        }
        if ($request->wantsJson()) {
            throw new HttpException(401, 'Your session has ended. Sign in again.');
        }

        return Response::redirect(url('login'));
    }
}
