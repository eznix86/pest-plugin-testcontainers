<?php

declare(strict_types=1);

namespace Eznix86\PestPluginTestContainers\Builders;

use Eznix86\PestPluginTestContainers\Concerns\ConfiguresStorage;
use Eznix86\PestPluginTestContainers\Concerns\HasS3Keys;
use Eznix86\PestPluginTestContainers\Container\ContainerBuilder;
use Eznix86\PestPluginTestContainers\Container\StartedContainer;
use Eznix86\PestPluginTestContainers\Values\StorageAccessMode;
use RuntimeException;

final class RustfsContainerBuilder extends SpecializedContainerBuilder
{
    use ConfiguresStorage;
    use HasS3Keys;

    private const int DEFAULT_PORT = 9000;

    private const int CONSOLE_PORT = 9001;

    private const int STORAGE_READY_TIMEOUT_SECONDS = 60;

    private const int STORAGE_READY_RETRY_MICROSECONDS = 500_000;

    public function __construct(ContainerBuilder $builder)
    {
        parent::__construct($builder, 'rustfs');

        $this->accessKey = 'rustfsadmin';
        $this->secretKey = 'rustfsadmin';
        $this->ports([self::DEFAULT_PORT, self::CONSOLE_PORT]);
        $this->waitForHttp('/health', self::DEFAULT_PORT, timeoutSeconds: 60);
    }

    protected function prepareContainer(): void
    {
        $this->builder->env([
            'RUSTFS_ACCESS_KEY' => $this->accessKey(),
            'RUSTFS_SECRET_KEY' => $this->secretKey(),
        ]);
    }

    protected function getDefaultPort(): int
    {
        return self::DEFAULT_PORT;
    }

    protected function configureStorageBackend(StartedContainer $container, string $bucket, StorageAccessMode $mode): void
    {
        $this->s3RequestOrFail($container, ['-X', 'PUT'], $bucket);

        if ($mode === StorageAccessMode::Public) {
            $this->s3RequestOrFail($container, ['-X', 'PUT', '--data-binary', $this->anonymousReadPolicy($bucket)], $bucket.'?policy');

            return;
        }

        $this->s3RequestOrFail($container, ['-X', 'DELETE'], $bucket.'?policy');
    }

    private function anonymousReadPolicy(string $bucket): string
    {
        return json_encode([
            'Version' => '2012-10-17',
            'Statement' => [[
                'Effect' => 'Allow',
                'Principal' => ['AWS' => ['*']],
                'Action' => ['s3:GetObject'],
                'Resource' => [sprintf('arn:aws:s3:::%s/*', $bucket)],
            ]],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  list<string>  $options
     */
    private function s3RequestOrFail(StartedContainer $container, array $options, string $path): void
    {
        $command = array_merge(
            [
                'curl', '--silent', '--show-error', '--fail-with-body',
                '--aws-sigv4', sprintf('aws:amz:%s:s3', $this->storageRegion()),
                '--user', sprintf('%s:%s', $this->accessKey(), $this->secretKey()),
            ],
            $options,
            [sprintf('http://127.0.0.1:%d/%s', self::DEFAULT_PORT, $path)],
        );

        $deadline = microtime(true) + self::STORAGE_READY_TIMEOUT_SECONDS;

        do {
            $result = $container->exec($command);

            if ($result->successful() || ! str_contains($result->output, '503')) {
                break;
            }

            usleep(self::STORAGE_READY_RETRY_MICROSECONDS);
        } while (microtime(true) < $deadline);

        if ($result->successful()) {
            return;
        }

        throw new RuntimeException(sprintf(
            'RustFS bootstrap request failed (%s %s): %s',
            implode(' ', $options),
            $path,
            trim($result->output),
        ));
    }
}
