<?php

declare(strict_types=1);

return [
    'username' => $_ENV['AUTH_USERNAME'] ?? 'admin',
    'password_hash' => $_ENV['AUTH_PASSWORD_HASH'] ?? '',
];
