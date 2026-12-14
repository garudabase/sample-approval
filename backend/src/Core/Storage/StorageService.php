<?php

declare(strict_types=1);

namespace App\Core\Storage;

use Aws\S3\S3Client;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class StorageService
{
    private ?FilesystemOperator $activeStorage = null;

    public function __construct(
        #[Autowire(service: 'local.storage')]
        private readonly FilesystemOperator $localStorage,
        #[Autowire(env: 'STORAGE_DRIVER')]
        private readonly string $driver,
        #[Autowire(env: 'S3_ENDPOINT')]
        private readonly string $s3Endpoint,
        #[Autowire(env: 'S3_REGION')]
        private readonly string $s3Region,
        #[Autowire(env: 'S3_BUCKET')]
        private readonly string $s3Bucket,
        #[Autowire(env: 'S3_KEY')]
        private readonly string $s3Key,
        #[Autowire(env: 'S3_SECRET')]
        private readonly string $s3Secret,
        #[Autowire(env: 'bool:S3_USE_PATH_STYLE')]
        private readonly bool $s3UsePathStyle,
    ) {
    }

    public function getDriver(): string
    {
        return 's3' === strtolower($this->driver) ? 's3' : 'local';
    }

    /**
     * @param resource $stream
     */
    public function writeStream(string $path, mixed $stream): void
    {
        $this->filesystem()->writeStream($path, $stream);
    }

    /**
     * @return resource
     */
    public function readStream(string $path): mixed
    {
        return $this->filesystem()->readStream($path);
    }

    public function mimeType(string $path): string
    {
        return $this->filesystem()->mimeType($path);
    }

    public function fileExists(string $path): bool
    {
        return $this->filesystem()->fileExists($path);
    }

    public function delete(string $path): void
    {
        if ($this->filesystem()->fileExists($path)) {
            $this->filesystem()->delete($path);
        }
    }

    private function filesystem(): FilesystemOperator
    {
        if (null !== $this->activeStorage) {
            return $this->activeStorage;
        }

        if ('s3' !== $this->getDriver()) {
            return $this->activeStorage = $this->localStorage;
        }

        $clientConfig = [
            'version' => 'latest',
            'region' => '' !== $this->s3Region ? $this->s3Region : 'us-east-1',
            'use_path_style_endpoint' => $this->s3UsePathStyle,
            'credentials' => [
                'key' => $this->s3Key,
                'secret' => $this->s3Secret,
            ],
        ];

        if ('' !== $this->s3Endpoint) {
            $clientConfig['endpoint'] = $this->s3Endpoint;
        }

        $client = new S3Client($clientConfig);

        return $this->activeStorage = new Filesystem(new AwsS3V3Adapter($client, $this->s3Bucket));
    }
}
