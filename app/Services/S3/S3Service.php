<?php

declare(strict_types=1);

namespace App\Services\S3;

use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\ResultInterface;
use Aws\Exception\MultipartUploadException;
use Aws\S3\MultipartCopy;
use Aws\S3\S3Client;
use Psr\Http\Message\RequestInterface;

/** Connection to the provider and translation of its errors. */
final class S3Service
{
    /** Objects above this size are copied in parts of the same size. */
    private const COPY_PART_SIZE = 512 * 1024 * 1024;

    /**
     * @param array<string, mixed> $config Contents of config/s3.php.
     * @param S3Client|null $client Only set by tests.
     */
    public function __construct(
        #[\SensitiveParameter] private readonly array $config,
        private ?S3Client $client = null,
    ) {
    }

    /** The client is created on first use, so the login page does not load the SDK. */
    private function client(): S3Client
    {
        return $this->client ??= new S3Client([
            'version' => 'latest',
            'region' => $this->config['region'],
            'endpoint' => $this->config['endpoint'],
            'use_path_style_endpoint' => $this->config['path_style'],
            'credentials' => [
                'key' => $this->config['access_key'],
                'secret' => $this->config['secret_key'],
            ],
            // Configuration comes from .env only, not from the server's ~/.aws
            'use_aws_shared_config_files' => false,
            // Some S3-compatible providers reject the SDK's default checksums
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
            'retries' => 1,
            'http' => ['connect_timeout' => 5],
        ]);
    }

    /**
     * Runs one operation on the configured bucket.
     *
     * @param array<string, mixed> $args
     * @throws StorageException
     */
    public function execute(string $operation, array $args): ResultInterface
    {
        $client = $this->client();

        try {
            $command = $client->getCommand($operation, $args + [
                'Bucket' => $this->config['bucket'],
                '@http' => ['timeout' => 30],
            ]);
            if ($operation === 'DeleteObjects') {
                $command->getHandlerList()->appendBuild($this->contentMd5(...), 's3rval.content_md5');
            }

            return $client->execute($command);
        } catch (AwsException $e) {
            throw new StorageException($this->describe($e), $e->getStatusCode() ?? 0);
        }
    }

    /**
     * Copies an object within the bucket, including its metadata. Its contents do not pass through the application server.
     *
     * @param string|null $acl ACL of the destination, or null to send no ACL.
     * @throws StorageException
     */
    public function copy(string $from, string $to, int $size, ?string $acl): void
    {
        if ($size > self::COPY_PART_SIZE) {
            $this->copyInParts($from, $to, $acl);

            return;
        }

        $this->execute('CopyObject', ($acl === null ? [] : ['ACL' => $acl]) + [
            'Key' => $to,
            'CopySource' => $this->config['bucket'] . '/' . str_replace('%2F', '/', rawurlencode($from)),
            'MetadataDirective' => 'COPY',
            '@http' => ['timeout' => 3600],
        ]);
    }

    private function copyInParts(string $from, string $to, ?string $acl): void
    {
        try {
            // The source is an array, because the SDK misreads keys that contain "%" or "?" from a string
            $copy = new MultipartCopy($this->client(), ['source_bucket' => $this->config['bucket'], 'source_key' => $from], [
                'bucket' => $this->config['bucket'],
                'key' => $to,
                'acl' => $acl,
                'part_size' => self::COPY_PART_SIZE,
                'concurrency' => 3,
                'params' => ['@http' => ['timeout' => 3600]],
            ]);
            $copy->copy();
        } catch (AwsException $e) {
            // The MultipartCopy constructor already reads the source object
            throw new StorageException($this->describe($e), $e->getStatusCode() ?? 0);
        } catch (MultipartUploadException $e) {
            $this->abortUpload($e->getState()->getId());

            $cause = $e->getPrevious();
            if ($cause instanceof AwsException) {
                throw new StorageException($this->describe($cause), $cause->getStatusCode() ?? 0);
            }
            error_log('S3 error: operation=UploadPartCopy, some parts could not be copied');

            throw new StorageException('The storage provider could not copy all parts of this file.');
        }
    }

    /**
     * Parts that are not cleaned up keep using storage quota.
     *
     * @param array<string, string> $id
     */
    private function abortUpload(array $id): void
    {
        if (empty($id['UploadId'])) {
            return;
        }

        try {
            $this->execute('AbortMultipartUpload', $id);
        } catch (StorageException) {
            // Already logged. The failed copy is still what gets reported.
        }
    }

    /**
     * Temporary signed URL. Created locally, without contacting the provider.
     *
     * @param array<string, mixed> $args
     */
    public function signedUrl(string $operation, array $args, string $lifetime): string
    {
        $client = $this->client();
        $command = $client->getCommand($operation, $args + ['Bucket' => $this->config['bucket']]);

        return (string) $client->createPresignedRequest($command, $lifetime)->getUri();
    }

    /**
     * Reads at most one object under the prefix. Nothing is changed in the storage.
     *
     * @return string|null Error message, or null on success.
     */
    public function check(): ?string
    {
        try {
            $this->execute('ListObjectsV2', [
                'Prefix' => (new ObjectKey($this->config['prefix']))->folder(''),
                'MaxKeys' => 1,
                '@http' => ['timeout' => 15],
            ]);

            return null;
        } catch (StorageException $e) {
            return $e->getMessage();
        }
    }

    /** Newer SDK versions only send CRC32, but some providers require Content-MD5 for DeleteObjects. */
    private function contentMd5(callable $handler): \Closure
    {
        return static function (CommandInterface $command, RequestInterface $request) use ($handler) {
            $md5 = base64_encode(md5((string) $request->getBody(), true));
            $request->getBody()->rewind();

            return $handler($command, $request->withHeader('Content-MD5', $md5));
        };
    }

    /** Message for the user. Technical details are logged without the text of the provider's message. */
    private function describe(AwsException $e): string
    {
        $code = (string) $e->getAwsErrorCode();
        // A 404 from HeadObject is a normal answer when checking whether a name is already taken
        if ($e->getCommand()->getName() !== 'HeadObject' || $e->getStatusCode() !== 404) {
            error_log(sprintf(
                'S3 error: operation=%s code=%s status=%s request=%s',
                $e->getCommand()->getName(),
                $code ?: '-',
                $e->getStatusCode() ?? '-',
                $e->getAwsRequestId() ?? '-',
            ));
        }

        if ($e->isConnectionError()) {
            return 'The storage server could not be reached. Check S3_ENDPOINT and the server\'s network and TLS setup.';
        }

        // HEAD responses have no body, so their error code is not always available
        if ($e->getStatusCode() === 403 && ! in_array($code, ['InvalidAccessKeyId', 'SignatureDoesNotMatch', 'RequestTimeTooSkewed'], true)) {
            $code = 'AccessDenied';
        }

        return match ($code) {
            'InvalidAccessKeyId' => 'The provider does not recognise the access key. Check S3_ACCESS_KEY.',
            'SignatureDoesNotMatch' => 'The provider rejected the signature. Check S3_SECRET_KEY and S3_REGION.',
            'AccessDenied' => 'The provider denied access. Check the permissions of the access key for this bucket and prefix.',
            'NoSuchBucket' => 'The bucket does not exist. Check S3_BUCKET.',
            'PermanentRedirect', 'AuthorizationHeaderMalformed', 'IllegalLocationConstraintException'
                => 'The bucket is in another region or at another endpoint. Check S3_REGION and S3_ENDPOINT.',
            'AccessControlListNotSupported' => 'The provider does not support ACLs for this bucket. Set S3_USE_ACL to false.',
            'EntityTooLarge' => 'The provider does not accept a file this large.',
            'RequestTimeTooSkewed' => 'The clock of this server is wrong. Synchronise it and try again.',
            default => 'The storage provider returned an error' . ($code !== '' ? ' (' . $code . ').' : '.'),
        };
    }
}
