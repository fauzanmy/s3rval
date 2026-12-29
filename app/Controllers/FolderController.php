<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\S3\ObjectKey;
use App\Services\S3\S3FolderService;
use App\Services\S3\StorageException;

final class FolderController
{
    public function __construct(
        private readonly S3FolderService $folders,
        private readonly Session $session,
    ) {
    }

    public function create(Request $request): Response
    {
        $path = $request->post('path');
        $name = $request->post('name');

        try {
            $this->folders->create($path, $name);
            $this->session->flash('success', 'Folder "' . $name . '" was created.');
        } catch (HttpException | StorageException $e) {
            $this->session->flash('danger', $e->getMessage());
        }

        return Response::redirect(folder_url($path));
    }

    /** One stage of the deletion. Repeated by resources/js/components/delete-folder.js until done. */
    public function delete(Request $request): Response
    {
        $path = $request->post('path');
        $result = $this->folders->deleteBatch($path);
        $data = [
            'deleted' => $result['deleted'],
            'failed' => count($result['failed']),
            'examples' => array_slice($result['failed'], 0, 3),
            'done' => $result['deleted'] === 0 && $result['failed'] === [],
        ];

        if ($data['done']) {
            $this->session->flash('success', 'Folder "' . ObjectKey::name($path) . '" was deleted.');
            $data['redirect'] = folder_url(ObjectKey::parent($path));
        }

        return Response::json($data);
    }
}
