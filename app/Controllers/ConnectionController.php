<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\View;
use App\Services\S3\S3Service;

final class ConnectionController
{
    /** @param array<string, mixed> $config Contents of config/s3.php. */
    public function __construct(
        private readonly S3Service $s3,
        #[\SensitiveParameter] private readonly array $config,
        private readonly View $view,
    ) {
    }

    public function show(): Response
    {
        return Response::html($this->view->render('connection/show', [
            'title' => 'Connection',
            'nav' => 'connection',
            'error' => $this->s3->check(),
            // Only values that are safe to display; the access key and secret key are not passed to the view
            'settings' => [
                'Endpoint' => $this->config['endpoint'],
                'Region' => $this->config['region'],
                'Bucket' => $this->config['bucket'],
                'Prefix' => $this->config['prefix'] === '' ? 'None (whole bucket)' : $this->config['prefix'] . '/',
                'Public URL' => $this->config['public_url'] ?: 'Not set',
                'ACL' => $this->config['use_acl'] ? 'On' : 'Off',
            ],
        ]));
    }
}
