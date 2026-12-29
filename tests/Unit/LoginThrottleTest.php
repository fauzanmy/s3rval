<?php

declare(strict_types=1);

use App\Services\LoginThrottle;

$fill = static function (LoginThrottle $throttle, string $ip): void {
    for ($i = 0; $i < LoginThrottle::MAX_ATTEMPTS; $i++) {
        same(0, $throttle->hit($ip, 1000));
    }
};

return [
    'throttle: blocks after the limit until the window ends' => static function () use ($fill): void {
        $throttle = new LoginThrottle(temp_root() . '/storage/cache');
        $fill($throttle, '192.0.2.1');
        same(LoginThrottle::WINDOW, $throttle->hit('192.0.2.1', 1000));
        same(1, $throttle->hit('192.0.2.1', 1000 + LoginThrottle::WINDOW - 1));
        same(0, $throttle->hit('192.0.2.1', 1000 + LoginThrottle::WINDOW));
    },

    'throttle: counts each address separately' => static function () use ($fill): void {
        $throttle = new LoginThrottle(temp_root() . '/storage/cache');
        $fill($throttle, '192.0.2.1');
        same(0, $throttle->hit('192.0.2.2', 1000));
    },

    'throttle: counts an IPv6 /64 as one address' => static function () use ($fill): void {
        $throttle = new LoginThrottle(temp_root() . '/storage/cache');
        $fill($throttle, '2001:db8::1');
        same(LoginThrottle::WINDOW, $throttle->hit('2001:db8::2', 1000));
    },

    'throttle: clear resets the counter' => static function () use ($fill): void {
        $throttle = new LoginThrottle(temp_root() . '/storage/cache');
        $fill($throttle, '192.0.2.1');
        $throttle->clear('192.0.2.1');
        same(0, $throttle->hit('192.0.2.1', 1000));
    },
];
