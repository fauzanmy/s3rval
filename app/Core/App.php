<?php

declare(strict_types=1);

namespace App\Core;

use App\Controllers\AuthController;
use App\Controllers\ConnectionController;
use App\Controllers\FileController;
use App\Controllers\FolderController;
use App\Middleware\AuthMiddleware;
use App\Services\AuthService;
use App\Services\LoginThrottle;
use App\Services\S3\ObjectKey;
use App\Services\S3\S3BrowserService;
use App\Services\S3\S3FolderService;
use App\Services\S3\S3ObjectService;
use App\Services\S3\S3Service;
use App\Services\S3\S3UploadService;
use App\Services\S3\StorageException;
use App\Services\UrlService;

final class App
{
    private readonly View $view;

    /**
     * @param array<string, mixed> $config Result of bootstrap/app.php.
     * @param S3Service|null $s3 Only set by tests.
     */
    public function __construct(
        private readonly array $config,
        private readonly Session $session,
        private readonly ?S3Service $s3 = null,
    ) {
        $this->view = new View($config['root'] . '/views', fn (): array => [
            'site' => $config['app']['site'],
            'storage' => ['bucket' => $config['s3']['bucket'], 'prefix' => $config['s3']['prefix']],
            'username' => $config['auth']['username'],
            'csrfToken' => $session->csrfToken(),
            'flash' => $session->takeFlash(),
        ]);
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->dispatch($request);
        } catch (HttpException $e) {
            $response = $this->error($request, $e->status, $e->getMessage(), $e->headers);
        } catch (StorageException $e) {
            $response = $this->storageError($request, $e);
        } catch (\Throwable $e) {
            error_log(sprintf('%s: %s in %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));
            $detail = $this->config['app']['debug'] === true ? ' ' . $e::class . ': ' . $e->getMessage() : '';
            $response = $this->error($request, 500, 'Something went wrong. Details are in the application log.' . $detail);
        }

        return $response->withHeaders($this->securityHeaders($response->imageOrigin));
    }

    private function dispatch(Request $request): Response
    {
        if ($this->config['errors'] !== []) {
            return Response::html($this->view->render('errors/config', [
                'title' => 'Setup needed',
                'errors' => $this->config['errors'],
            ], 'auth'), 500);
        }

        $auth = new AuthService($this->config['auth'], $this->session);
        $route = $this->router($auth)->match($request);

        if (! $route['public']) {
            $denied = (new AuthMiddleware($auth))->guard($request);
            if ($denied !== null) {
                return $denied;
            }
        }

        if ($request->exceedsPostLimit()) {
            throw new HttpException(413, 'The upload is larger than this server accepts.');
        }
        if ($request->method !== 'GET' && ! $this->session->isValidCsrf($request->post('_token'))) {
            throw new HttpException(403, 'This form has expired. Go back, reload the page and try again.');
        }

        return ($route['handler'])($request);
    }

    private function router(AuthService $auth): Router
    {
        $throttle = new LoginThrottle($this->config['root'] . '/storage/cache');
        $config = $this->config['s3'];
        $s3 = $this->s3 ?? new S3Service($config);
        $keys = new ObjectKey($config['prefix']);
        $objects = new S3ObjectService($s3, $keys, $config['use_acl']);

        $router = new Router();
        $register = require $this->config['root'] . '/routes/web.php';
        $register(
            $router,
            new AuthController($auth, $throttle, $this->session, $this->view),
            new ConnectionController($s3, $config, $this->view),
            new FileController(
                new S3BrowserService($s3, $keys),
                $objects,
                new S3UploadService($s3, $keys, $objects, (int) $this->config['app']['upload_max_mb']),
                new UrlService($config['public_url'], $keys),
                $this->session,
                $this->view,
            ),
            new FolderController(new S3FolderService($s3, $keys, $objects), $this->session),
        );

        return $router;
    }

    /** Keeps the application layout, so that the Connection page is easy to open. */
    private function storageError(Request $request, StorageException $e): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['message' => $e->getMessage()], 502);
        }

        return Response::html($this->view->render('errors/storage', [
            'title' => 'Storage error',
            'message' => $e->getMessage(),
        ]), 502);
    }

    /** @param array<string, string> $headers */
    private function error(Request $request, int $status, string $message, array $headers = []): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['message' => $message], $status, $headers);
        }

        $title = [400 => 'Invalid request', 403 => 'Request refused', 404 => 'Page not found', 405 => 'Action not allowed', 413 => 'Too large'][$status] ?? 'Server error';

        try {
            $body = $this->view->render('errors/error', compact('title', 'message'), 'auth');
        } catch (\Throwable $e) {
            error_log('Error page failed: ' . $e->getMessage());
            $body = '<!doctype html><title>' . e($title) . '</title><p>' . e($message) . '</p>';
        }

        return Response::html($body, $status, $headers);
    }

    /** @return array<string, string> */
    private function securityHeaders(?string $imageOrigin): array
    {
        // The logo and favicon may be on another domain
        $images = ["'self'", 'data:'];
        foreach (['logo', 'favicon'] as $key) {
            if (preg_match('~^https?://[a-z0-9.-]+(:\d+)?(?=/|$)~i', $this->config['app']['site'][$key], $origin) === 1) {
                $images[] = $origin[0];
            }
        }
        // Image previews come straight from the storage provider, only on pages that show them
        if ($imageOrigin !== null) {
            $images[] = $imageOrigin;
        }

        return [
            'Content-Security-Policy' => "default-src 'self'; img-src " . implode(' ', array_unique($images))
                . "; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Cache-Control' => 'no-store',
        ];
    }
}
