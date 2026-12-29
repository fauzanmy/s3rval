<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AuthService;
use App\Services\LoginThrottle;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly LoginThrottle $throttle,
        private readonly Session $session,
        private readonly View $view,
    ) {
    }

    public function show(): Response
    {
        return $this->auth->check() ? Response::redirect(url()) : $this->form();
    }

    public function login(Request $request): Response
    {
        $username = $request->post('username');
        $wait = $this->throttle->hit($request->ip());

        if ($wait > 0) {
            $minutes = (int) ceil($wait / 60);

            return $this->form(
                $username,
                'Too many sign-in attempts. Try again in ' . $minutes . ($minutes === 1 ? ' minute.' : ' minutes.'),
                429,
                ['Retry-After' => (string) $wait],
            );
        }

        if (! $this->auth->attempt($username, $request->post('password'))) {
            return $this->form($username, 'Wrong username or password.', 422);
        }

        $this->throttle->clear($request->ip());

        return Response::redirect(url());
    }

    public function logout(): Response
    {
        $this->auth->logout();
        $this->session->flash('success', 'You are signed out.');

        return Response::redirect(url('login'));
    }

    /** @param array<string, string> $headers */
    private function form(string $username = '', ?string $error = null, int $status = 200, array $headers = []): Response
    {
        $data = ['title' => 'Sign in', 'username' => $username];
        if ($error !== null) {
            $data['flash'] = ['type' => 'danger', 'message' => $error];
        }

        return Response::html($this->view->render('auth/login', $data, 'auth'), $status, $headers);
    }
}
