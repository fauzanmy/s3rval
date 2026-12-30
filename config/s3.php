<?php

declare(strict_types=1);

return [
    'access_key' => $_ENV['S3_ACCESS_KEY'] ?? '',
    'secret_key' => $_ENV['S3_SECRET_KEY'] ?? '',
    'region' => $_ENV['S3_REGION'] ?? 'us-east-1',
    'bucket' => $_ENV['S3_BUCKET'] ?? '',
    'endpoint' => $_ENV['S3_ENDPOINT'] ?? '',
    'path_style' => filter_var($_ENV['S3_USE_PATH_STYLE_ENDPOINT'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
    // Empty means the whole bucket. null (not set at all) is refused by Config, so a forgotten line never opens the bucket
    'prefix' => isset($_ENV['S3_PREFIX']) ? trim($_ENV['S3_PREFIX'], '/') : null,
    'use_acl' => filter_var($_ENV['S3_USE_ACL'] ?? false, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
    'public_url' => rtrim($_ENV['S3_PUBLIC_URL'] ?? '', '/'),
];
