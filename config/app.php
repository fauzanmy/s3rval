<?php

declare(strict_types=1);

$name = ($_ENV['SITE_NAME'] ?? '') ?: 's3rval';

return [
    // Unrecognised boolean values become null and are then rejected by Config
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
    'url' => $_ENV['APP_URL'] ?? '',
    'timezone' => ($_ENV['APP_TIMEZONE'] ?? '') ?: 'UTC',
    'upload_max_mb' => $_ENV['UPLOAD_MAX_MB'] ?? '100',

    // Available in all views as $site
    'site' => [
        'name' => $name,
        'tagline' => $_ENV['SITE_TAGLINE'] ?? '',
        'description' => $_ENV['SITE_DESCRIPTION'] ?? '',
        'logo' => ($_ENV['SITE_LOGO'] ?? '') ?: 'assets/images/logo.svg',
        'favicon' => ($_ENV['SITE_FAVICON'] ?? '') ?: 'assets/images/logo.svg',
        'footer_text' => $_ENV['SITE_FOOTER_TEXT'] ?? '',
        'copyright' => str_replace('{year}', date('Y'), $_ENV['SITE_COPYRIGHT'] ?? ''),
        'footer_credit' => $_ENV['SITE_FOOTER_CREDIT'] ?? '',
    ],
];
