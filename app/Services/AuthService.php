<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Session;

/** A single admin account from .env. */
final class AuthService
{
    /** @param array{username: string, password_hash: string} $config */
    public function __construct(
        #[\SensitiveParameter] private readonly array $config,
        private readonly Session $session,
    ) {
    }

    public function attempt(string $username, #[\SensitiveParameter] string $password): bool
    {
        // The password is always checked, so that the response time does not reveal a correct username
        $validPassword = $this->config['password_hash'] !== ''
            && password_verify($password, $this->config['password_hash']);

        if (! hash_equals($this->config['username'], $username) || ! $validPassword) {
            return false;
        }

        $this->session->reset();
        $this->session->set('auth', $this->fingerprint());
        $this->session->set('auth_seen', time());

        return true;
    }

    public function check(): bool
    {
        $fingerprint = $this->session->get('auth');
        $idle = time() - (int) $this->session->get('auth_seen', 0);

        if (! is_string($fingerprint) || $idle > Session::LIFETIME || ! hash_equals($this->fingerprint(), $fingerprint)) {
            return false;
        }

        $this->session->set('auth_seen', time());

        return true;
    }

    public function logout(): void
    {
        $this->session->reset();
    }

    /** Changing the username or password in .env automatically ends old sessions. */
    private function fingerprint(): string
    {
        return hash('sha256', $this->config['username'] . '|' . $this->config['password_hash']);
    }
}
