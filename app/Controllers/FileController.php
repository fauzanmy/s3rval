<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\S3\ObjectKey;
use App\Services\S3\S3BrowserService;
use App\Services\S3\S3ObjectService;
use App\Services\S3\S3UploadService;
use App\Services\S3\StorageException;
use App\Services\UrlService;

final class FileController
{
    private const PAGE_SIZES = [25, 50, 100];
    private const PAGE_SIZE_COOKIE = 's3rval_page_size';
    private const VIEWS = ['list', 'grid'];
    private const VIEW_COOKIE = 's3rval_view';
    private const REMEMBERED_LISTINGS = 10;

    public function __construct(
        private readonly S3BrowserService $browser,
        private readonly S3ObjectService $objects,
        private readonly S3UploadService $uploads,
        private readonly UrlService $urls,
        private readonly Session $session,
        private readonly View $view,
    ) {
    }

    public function index(Request $request): Response
    {
        $path = $request->query('path');
        $query = $request->query('q');
        $chosenSize = $this->pageSize($request->query('size'));
        $size = $chosenSize ?? $this->pageSize($request->cookie(self::PAGE_SIZE_COOKIE)) ?? self::PAGE_SIZES[0];
        $chosenView = $this->viewMode($request->query('view'));
        $viewMode = $chosenView ?? $this->viewMode($request->cookie(self::VIEW_COOKIE)) ?? self::VIEWS[0];
        $page = max(1, (int) $request->query('page'));

        // S3 only provides the token of the next page, so the token of each page is kept in the session
        $listing = hash('sha256', implode("\0", [$path, $query, $size]));
        $history = $this->session->get('listings', []);
        $tokens = $history[$listing] ?? [];
        $firstPage = Response::redirect($this->listUrl($path, $query, $size));

        if ($page > 1 && ! isset($tokens[$page])) {
            return $firstPage;
        }

        try {
            $result = $this->browser->list($path, $query, $size, $page > 1 ? $tokens[$page] : null);
        } catch (StorageException $e) {
            // Tokens can expire at some providers
            if ($page > 1 && $e->status === 400) {
                return $firstPage;
            }

            throw $e;
        }

        if ($result['next'] !== null) {
            $tokens[$page + 1] = $result['next'];
        } else {
            unset($tokens[$page + 1]);
        }
        unset($history[$listing]);
        $history[$listing] = $tokens;
        $this->session->set('listings', array_slice($history, -self::REMEMBERED_LISTINGS, null, true));

        $files = $result['files'];
        $imageOrigin = null;
        if ($viewMode === 'grid') {
            foreach ($files as $i => $file) {
                $preview = $this->objects->previewUrl($file['key'], $file['size']);
                $files[$i]['preview'] = $preview;
                $imageOrigin ??= $preview === null ? null : $this->urls->origin($preview);
            }
        }

        $viewUrls = [];
        foreach (self::VIEWS as $mode) {
            $viewUrls[$mode] = $this->listUrl($path, $query, $size, $page, $mode);
        }

        $breadcrumbs = $this->breadcrumbs($path);

        $response = Response::html($this->view->render('files/index', [
            'title' => $breadcrumbs === [] ? 'All files' : end($breadcrumbs)['name'],
            'path' => $path,
            'breadcrumbs' => $breadcrumbs,
            'folders' => $result['folders'],
            'files' => $files,
            'skipped' => $result['skipped'],
            'query' => $query,
            'pageSize' => $size,
            'viewMode' => $viewMode,
            'viewUrls' => $viewUrls,
            'uploadLimit' => $this->uploads->limit(),
            'uploadPartSize' => $this->uploads->partSize(),
            'previousUrl' => $page > 1 ? $this->listUrl($path, $query, $size, $page - 1) : null,
            'nextUrl' => $result['next'] !== null ? $this->listUrl($path, $query, $size, $page + 1) : null,
        ]));

        if ($imageOrigin !== null) {
            $response = $response->withImageOrigin($imageOrigin);
        }

        $cookies = [];
        if ($chosenSize !== null) {
            $cookies[] = $this->cookie(self::PAGE_SIZE_COOKIE, (string) $chosenSize);
        }
        if ($chosenView !== null) {
            $cookies[] = $this->cookie(self::VIEW_COOKIE, $chosenView);
        }

        return $cookies === [] ? $response : $response->withHeaders(['Set-Cookie' => $cookies]);
    }

    public function show(Request $request): Response
    {
        $file = $this->objects->find($request->query('key'));
        $visibility = $this->objects->visibility($file['key']);

        return Response::html($this->view->render('files/show', [
            'title' => 'File details',
            'file' => $file,
            'breadcrumbs' => $this->breadcrumbs(ObjectKey::parent($file['key'])),
            'aclEnabled' => $this->objects->aclEnabled,
            'visibility' => $visibility,
            'publicUrl' => $visibility === 'public' ? $this->urls->publicUrl($file['key']) : null,
        ]));
    }

    public function download(Request $request): Response
    {
        // Checked first, so that a missing file does not end on the provider's XML error page
        $file = $this->objects->find($request->query('key'));

        return Response::redirect($this->objects->downloadUrl($file['key']));
    }

    /** Used by the Copy URL button (resources/js/components/copy-url.js). */
    public function url(Request $request): Response
    {
        $file = $this->objects->find($request->query('key'));
        $url = $this->urls->publicUrl($file['key'])
            ?? throw new HttpException(409, 'There is no public URL because S3_PUBLIC_URL is not set.');

        if (! $this->objects->aclEnabled) {
            return Response::json(['url' => $url, 'message' => 'URL copied. s3rval has not checked whether it is public.']);
        }

        return match ($this->objects->visibility($file['key'])) {
            'public' => Response::json(['url' => $url, 'message' => 'URL copied.']),
            'private' => throw new HttpException(409, 'This file is private, so its URL would not open for others.'),
            'custom' => throw new HttpException(409, 'This file has custom access rules, so its URL was not copied.'),
            default => throw new HttpException(409, 'The access of this file could not be checked, so its URL was not copied.'),
        };
    }

    /** Receives one small file per request (resources/js/components/upload.js). */
    public function upload(Request $request): Response
    {
        $file = $request->file('file') ?? throw new HttpException(400, 'No file was received.');

        $this->session->release();
        $this->allowLongRequest();
        $this->uploads->store($request->post('path'), $file);

        return Response::json(['name' => $file['name']], 201);
    }

    /** Large files: startUpload, repeated uploadPart, then finishUpload or cancelUpload. */
    public function startUpload(Request $request): Response
    {
        $upload = $this->uploads->start($request->post('path'), $request->post('name'), (int) $request->post('size'));

        return Response::json(['upload' => $upload], 201);
    }

    public function uploadPart(Request $request): Response
    {
        $file = $request->file('file') ?? throw new HttpException(400, 'No file was received.');

        $this->session->release();
        $this->allowLongRequest();
        $this->uploads->storePart(
            $request->post('path'),
            $request->post('name'),
            $request->post('upload'),
            (int) $request->post('part'),
            $file,
        );

        return Response::json(['part' => (int) $request->post('part')], 201);
    }

    public function finishUpload(Request $request): Response
    {
        $this->session->release();
        $this->allowLongRequest();
        $this->uploads->finish(
            $request->post('path'),
            $request->post('name'),
            $request->post('upload'),
            (int) $request->post('size'),
        );

        return Response::json(['name' => $request->post('name')], 201);
    }

    public function cancelUpload(Request $request): Response
    {
        $this->uploads->cancel($request->post('path'), $request->post('name'), $request->post('upload'));

        return Response::json(['cancelled' => true]);
    }

    public function delete(Request $request): Response
    {
        $key = $request->post('key');

        try {
            $this->objects->delete($key);
            $this->session->flash('success', ObjectKey::name($key) . ' was deleted.');
        } catch (StorageException $e) {
            $this->session->flash('danger', ObjectKey::name($key) . ' was not deleted. ' . $e->getMessage());
        }

        return Response::redirect(folder_url(ObjectKey::parent($key)));
    }

    public function rename(Request $request): Response
    {
        $key = $request->post('key');
        $this->allowLongRequest();

        try {
            $target = $this->objects->rename($key, $request->post('name'));
            $this->session->flash('success', ObjectKey::name($key) . ' was renamed to ' . ObjectKey::name($target) . '.');
            $key = $target;
        } catch (HttpException | StorageException $e) {
            $this->session->flash('danger', $e->getMessage());
        }

        return Response::redirect(url('files/show', ['key' => $key]));
    }

    public function visibility(Request $request): Response
    {
        $key = $request->post('key');
        $visibility = $request->post('visibility');

        try {
            if ($this->objects->setVisibility($key, $visibility)) {
                $this->session->flash('success', ObjectKey::name($key) . ' now has a ' . $visibility . ' ACL.');
            } else {
                $this->session->flash('warning', 'The provider accepted the change, but s3rval could not read the access back to confirm it.');
            }
        } catch (HttpException | StorageException $e) {
            $this->session->flash('danger', 'The access change is not confirmed. ' . $e->getMessage());
        }

        return Response::redirect(url('files/show', ['key' => $key]));
    }

    private function allowLongRequest(): void
    {
        if (function_exists('set_time_limit')) {
            set_time_limit(0);
        }
    }

    private function pageSize(string $value): ?int
    {
        return in_array((int) $value, self::PAGE_SIZES, true) ? (int) $value : null;
    }

    private function viewMode(string $value): ?string
    {
        return in_array($value, self::VIEWS, true) ? $value : null;
    }

    /** Remembers a display choice for a year, also after logout. */
    private function cookie(string $name, string $value): string
    {
        $secure = str_starts_with(strtolower($_ENV['APP_URL'] ?? ''), 'https://') ? '; Secure' : '';

        return $name . '=' . $value . '; Path=' . url() . '; Max-Age=31536000; HttpOnly; SameSite=Lax' . $secure;
    }

    private function listUrl(string $path, string $query, int $size, int $page = 1, ?string $viewMode = null): string
    {
        return url('', array_filter([
            'path' => $path,
            'q' => $query,
            'size' => $size,
            'page' => $page === 1 ? null : $page,
            'view' => $viewMode,
        ], static fn (string|int|null $value): bool => $value !== null && $value !== ''));
    }

    /** @return list<array{name: string, path: string}> */
    private function breadcrumbs(string $folder): array
    {
        $breadcrumbs = [];
        $path = '';

        foreach (array_filter(explode('/', $folder), static fn (string $name): bool => $name !== '') as $name) {
            $path .= $name . '/';
            $breadcrumbs[] = ['name' => $name, 'path' => $path];
        }

        return $breadcrumbs;
    }
}
