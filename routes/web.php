<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\ConnectionController;
use App\Controllers\FileController;
use App\Controllers\FolderController;
use App\Core\Router;

return static function (
    Router $router,
    AuthController $auth,
    ConnectionController $connection,
    FileController $files,
    FolderController $folders,
): void {
    $router->get('/login', $auth->show(...), public: true);
    $router->post('/login', $auth->login(...), public: true);
    $router->post('/logout', $auth->logout(...));

    $router->get('/', $files->index(...));
    $router->get('/files/show', $files->show(...));
    $router->get('/files/download', $files->download(...));
    $router->get('/files/url', $files->url(...));
    $router->post('/files/upload', $files->upload(...));
    $router->post('/files/upload/start', $files->startUpload(...));
    $router->post('/files/upload/part', $files->uploadPart(...));
    $router->post('/files/upload/finish', $files->finishUpload(...));
    $router->post('/files/upload/cancel', $files->cancelUpload(...));
    $router->post('/files/rename', $files->rename(...));
    $router->post('/files/visibility', $files->visibility(...));
    $router->post('/files/delete', $files->delete(...));

    $router->post('/folders/create', $folders->create(...));
    $router->post('/folders/delete', $folders->delete(...));

    $router->get('/connection', $connection->show(...));
};
