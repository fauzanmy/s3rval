<?php

/**
 * Runs all tests: php tests/run.php
 * Each tests/Unit/*Test.php file returns an array ['test name' => Closure].
 * There is no connection to S3, and the application's own storage/ is not touched.
 */

declare(strict_types=1);

use App\Services\S3\S3Service;
use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Psr\Http\Message\RequestInterface;

require dirname(__DIR__) . '/vendor/autoload.php';

$_ENV['APP_URL'] = 'http://localhost/s3rval';
ini_set('error_log', '/dev/null');
date_default_timezone_set('Asia/Jakarta');

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

/** Temporary root with its own storage/cache. */
function temp_root(): string
{
    $root = sys_get_temp_dir() . '/s3rval-test-' . bin2hex(random_bytes(6));
    mkdir($root . '/storage/cache', 0700, true);
    symlink(dirname(__DIR__) . '/views', $root . '/views');
    symlink(dirname(__DIR__) . '/routes', $root . '/routes');

    register_shutdown_function(static function () use ($root): void {
        array_map('unlink', glob($root . '/storage/cache/*') ?: []);
        unlink($root . '/views');
        unlink($root . '/routes');
        rmdir($root . '/storage/cache');
        rmdir($root . '/storage');
        rmdir($root);
    });

    return $root;
}

/** @return array<string, mixed> A valid configuration. */
function test_config(): array
{
    return [
        'root' => temp_root(),
        'app' => [
            'debug' => false,
            'url' => 'http://localhost/s3rval',
            'timezone' => 'Asia/Jakarta',
            'upload_max_mb' => '100',
            'site' => array_fill_keys(['tagline', 'description', 'logo', 'favicon', 'footer_text', 'copyright', 'footer_credit'], '') + ['name' => 's3rval'],
        ],
        'auth' => ['username' => 'admin', 'password_hash' => password_hash('test-password', PASSWORD_BCRYPT, ['cost' => 4])],
        's3' => [
            'access_key' => 'test-key',
            'secret_key' => 'test-secret',
            'region' => 'us-east-1',
            'bucket' => 'test-bucket',
            'endpoint' => 'https://s3.example.com',
            'path_style' => true,
            'prefix' => 's3rval',
            'use_acl' => true,
            'public_url' => '',
        ],
        'errors' => [],
    ];
}

/**
 * An S3Service that answers from the $responses queue, without a network.
 *
 * @param list<array<string, mixed>|int> $responses Result data, or an HTTP status for an error.
 * @param list<array<string, mixed>> $calls Filled with every operation that is sent.
 */
function fake_s3(array $responses, array &$calls = []): S3Service
{
    $queue = [];
    foreach ($responses as $response) {
        // Not an arrow function, because $calls must stay a reference
        $queue[] = static function (CommandInterface $command, RequestInterface $request) use ($response, &$calls) {
            $calls[] = [
                'operation' => $command->getName(),
                'sent_body' => (string) $request->getBody(),
                'sent_md5' => $request->getHeaderLine('Content-MD5'),
            ] + $command->toArray();

            return is_array($response)
                ? new Result($response)
                : new AwsException('test error', $command, ['response' => new GuzzleResponse($response)]);
        };
    }

    $client = new S3Client([
        'version' => 'latest',
        'region' => 'us-east-1',
        'endpoint' => 'https://s3.example.com',
        'use_path_style_endpoint' => true,
        'credentials' => ['key' => 'test-key', 'secret' => 'test-secret'],
        'use_aws_shared_config_files' => false,
        'retries' => 0,
        'handler' => new MockHandler($queue),
    ]);

    return new S3Service(test_config()['s3'], $client);
}

$failed = 0;
$total = 0;

foreach (glob(__DIR__ . '/Unit/*Test.php') ?: [] as $file) {
    foreach (require $file as $name => $test) {
        $total++;
        $_SESSION = [];
        try {
            $test();
            echo '  ok    ' . $name . PHP_EOL;
        } catch (Throwable $e) {
            $failed++;
            echo '  FAIL  ' . $name . ': ' . $e->getMessage() . PHP_EOL;
        }
    }
}

echo PHP_EOL . ($total - $failed) . ' of ' . $total . ' tests passed.' . PHP_EOL;
exit($failed === 0 && $total > 0 ? 0 : 1);
