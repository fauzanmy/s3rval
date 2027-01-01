<?php

/**
 * Preview of the interface with sample data, without S3 or a login. For development only:
 *
 *   php -S localhost:8080 -t public tests/preview.php
 *
 * Pages: /  /?view=grid  /?path=empty/  /files/show?key=public  /files/show?key=private  /login  /connection  /connection?fail=1
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    exit(1);
}

$route = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($route, '/assets/')) {
    return false;
}

$root = dirname(__DIR__);
require $root . '/app/Helpers/helpers.php';
require $root . '/app/Core/View.php';

$_ENV = [
    'APP_URL' => '',
    'SITE_TAGLINE' => 'Manage your S3 files, effortlessly',
    'SITE_FOOTER_TEXT' => 'Manage your S3 files, effortlessly',
    'SITE_COPYRIGHT' => 'Copyright © {year} s3rval. All rights reserved.',
];

$view = new App\Core\View($root . '/views', [
    'site' => (require $root . '/config/app.php')['site'],
    'storage' => ['bucket' => 'example-bucket', 'prefix' => 's3rval'],
    'csrfToken' => 'preview',
    'username' => 'admin',
    'flash' => null,
]);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        http_response_code(str_starts_with($route, '/files/upload') ? 201 : 200);
        header('Content-Type: application/json');
        echo json_encode(['upload' => 'preview', 'deleted' => 0, 'failed' => 0, 'examples' => [], 'done' => true, 'redirect' => '/']);
        exit;
    }
    header('Location: /', true, 303);
    exit;
}

$modified = new DateTimeImmutable('2026-12-29 10:30');

if ($route === '/login') {
    echo $view->render('auth/login', [
        'title' => 'Sign in',
        'username' => '',
        'flash' => ['type' => 'danger', 'message' => 'Wrong username or password.'],
    ], 'auth');
} elseif ($route === '/connection') {
    echo $view->render('connection/show', [
        'title' => 'Connection',
        'nav' => 'connection',
        'error' => isset($_GET['fail']) ? 'The bucket does not exist. Check S3_BUCKET.' : null,
        'settings' => ['Endpoint' => 'https://s3.example.com', 'Bucket' => 'example-bucket', 'Prefix' => 's3rval/', 'ACL' => 'On'],
    ]);
} elseif ($route === '/files/url') {
    // Example: photo.jpg is public, other files are private
    $key = is_string($_GET['key'] ?? null) ? $_GET['key'] : '';
    $public = basename($key) === 'photo.jpg';
    http_response_code($public ? 200 : 409);
    header('Content-Type: application/json');
    echo json_encode($public
        ? ['url' => 'https://files.example.com/s3rval/' . $key, 'message' => 'URL copied.']
        : ['message' => 'This file is private. Make it public to share its URL.']);
} elseif ($route === '/files/show') {
    $public = ($_GET['key'] ?? '') === 'public';
    echo $view->render('files/show', [
        'title' => 'File details',
        'breadcrumbs' => [['name' => 'images', 'path' => 'images/']],
        'file' => ['name' => $public ? 'photo.jpg' : 'private.jpg', 'key' => $public ? 'images/photo.jpg' : 'images/private.jpg', 'size' => 2_480_133, 'modified' => $modified, 'type' => 'image/jpeg'],
        'aclEnabled' => true,
        'visibility' => $public ? 'public' : 'private',
        'publicUrl' => $public ? 'https://files.example.com/s3rval/images/photo.jpg' : null,
    ]);
} elseif ($route === '/') {
    $path = is_string($_GET['path'] ?? null) ? $_GET['path'] : '';
    $folders = $files = [];

    if ($path === '') {
        foreach (['documents', 'empty', 'images'] as $name) {
            $folders[] = ['name' => $name, 'path' => $name . '/'];
        }
        foreach (['annual-report-2026.pdf' => 4_812_000, 'backup.zip' => 734_003_200, 'broken.png' => 5_120, 'budget.xlsx' => 24_000, 'index.html' => 900, 'intro.mp4' => 58_720_256, 'letter.docx' => 18_000, 'notes.txt' => 812, 'photo.jpg' => 2_480_133, 'slides.pptx' => 90_000, 'song.mp3' => 4_000_000, '<b>"quoted" & \'odd\'</b>.txt' => 0] as $name => $size) {
            // broken.png shows what happens when an image cannot be loaded
            $preview = ['photo.jpg' => '/assets/images/logo.svg', 'broken.png' => '/missing.png'][$name] ?? null;
            $files[] = ['name' => $name, 'key' => $name, 'size' => $size, 'modified' => $modified, 'preview' => $preview];
        }
    }

    echo $view->render('files/index', [
        'title' => $path === '' ? 'All files' : basename($path),
        'path' => $path,
        'breadcrumbs' => $path === '' ? [] : [['name' => basename($path), 'path' => $path]],
        'folders' => $folders,
        'files' => $files,
        'skipped' => 0,
        'query' => '',
        'pageSize' => 25,
        'viewMode' => ($_GET['view'] ?? '') === 'grid' ? 'grid' : 'list',
        'viewUrls' => ['list' => url('', ['path' => $path]), 'grid' => url('', ['path' => $path, 'view' => 'grid'])],
        'previousUrl' => null,
        'nextUrl' => $path === '' ? url('', ['page' => 2]) : null,
        'uploadLimit' => 2 * 1024 ** 3,
        'uploadPartSize' => 16 * 1024 * 1024,
        'flash' => $path === '' ? ['type' => 'success', 'message' => 'notes.txt was uploaded.'] : null,
    ]);
} else {
    http_response_code(404);
    echo 'Not found';
}
