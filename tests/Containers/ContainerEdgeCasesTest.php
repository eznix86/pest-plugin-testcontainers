<?php

declare(strict_types=1);

use Docker\API\Exception\ExecInspectNotFoundException;
use Docker\API\Model\ContainersIdExecPostBody;
use Docker\API\Model\ErrorResponse;
use Docker\API\Model\ExecIdJsonGetResponse200;
use Docker\API\Model\IdResponse;
use Docker\API\Runtime\Client\Endpoint;
use Docker\Docker;
use Eznix86\PestPluginTestContainers\Container\ContainerBuilder;
use Eznix86\PestPluginTestContainers\Container\ExecResult;
use Eznix86\PestPluginTestContainers\Container\StartedContainer;
use Eznix86\PestPluginTestContainers\Container\StartedGenericContainer;
use Eznix86\PestPluginTestContainers\Container\WaitForPort;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Testcontainers\Container\StartedTestContainer;
use Testcontainers\Container\StoppedTestContainer;
use Testcontainers\ContainerClient\DockerContainerClient;

final class ManualStartedTestContainer implements StartedTestContainer
{
    public int $calls = 0;

    public function __construct(
        private readonly string $host,
        private readonly int $openPort,
        private readonly int $transientFailures = 0,
        private readonly ?Throwable $fatal = null,
        private readonly string $id = 'manual-container',
    ) {}

    public function exec(array $command): string
    {
        throw new RuntimeException('Not used in this test.');
    }

    public function getBoundPorts(): iterable
    {
        return [];
    }

    public function getClient(): Docker
    {
        return DockerContainerClient::getDockerClient();
    }

    public function getFirstMappedPort(): int
    {
        return $this->getMappedPort(0);
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getIpAddress(string $networkName): string
    {
        throw new RuntimeException('Not used in this test.');
    }

    public function getLabels(): array
    {
        return [];
    }

    public function logs(): string
    {
        return '';
    }

    public function getLastExecId(): ?string
    {
        return null;
    }

    public function getMappedPort(int $port): int
    {
        $this->calls++;

        if ($this->fatal instanceof Throwable) {
            throw $this->fatal;
        }

        if ($this->calls <= $this->transientFailures) {
            throw new Exception('foreach() argument must be of type array|object, null given');
        }

        return $this->openPort;
    }

    public function getName(): string
    {
        return 'manual';
    }

    public function getNetworkId(string $networkName): string
    {
        throw new RuntimeException('Not used in this test.');
    }

    public function getNetworkNames(): array
    {
        return [];
    }

    public function restart(): StartedTestContainer
    {
        return $this;
    }

    public function stop(): StoppedTestContainer
    {
        throw new RuntimeException('Not used in this test.');
    }
}

it('should tolerate transient docker inspect race errors while waiting for a port', function (): void {
    $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    expect($server)->not->toBeFalse();

    $openPort = portFromSocketAddress((string) stream_socket_get_name($server, false));

    $container = new ManualStartedTestContainer('127.0.0.1', $openPort, transientFailures: 2);

    new WaitForPort(port: 8080, timeout: 600, pollInterval: 10)->wait($container);

    expect($container->calls)->toBeGreaterThan(2);

    fclose($server);
});

it('should rethrow non-transient throwables while waiting for a port', function (): void {
    $container = new ManualStartedTestContainer(
        '127.0.0.1',
        65535,
        fatal: new Exception('fatal wait failure')
    );

    expect(fn () => new WaitForPort(port: 80, timeout: 100, pollInterval: 10)->wait($container))
        ->toThrow(Exception::class, 'fatal wait failure');
});

it('should wrap container start failures for invalid images', function (): void {
    $builder = new ContainerBuilder(
        'nonexistent-image-for-coverage:latest',
        fn ($container) => $container,
        function (string $message): never {
            throw new RuntimeException($message);
        },
    );

    expect(fn (): StartedContainer => $builder->start())
        ->toThrow(RuntimeException::class, 'Container startup issue:');
});

it('should expose configured reuse names with and without worker tokens', function (): void {
    $builder = new ContainerBuilder(
        'alpine:3.25.0',
        fn ($container) => $container,
        function (string $message): never {
            throw new RuntimeException($message);
        },
    );

    expect($builder->configuredReuseName())->toBeNull();

    $builder->reuse('plain-reuse-name', perWorker: false);
    expect($builder->configuredReuseName())->toBe('plain-reuse-name');

    withTemporaryEnvironment(['TEST_TOKEN' => null], function () use ($builder): void {
        $builder->reuse('worker-reuse-name', perWorker: true);
        expect($builder->configuredReuseName())->toBe('worker-reuse-name');
    });
});

it('should swallow stop failures during teardown when containers are externally deleted', function (): void {
    $container = startIdleContainer($this);

    $containerId = $container->raw()->getId();
    DockerContainerClient::getDockerClient()->containerDelete($containerId, ['force' => true]);

    expect(true)->toBeTrue();
});

it('should support ipv6 host formatting while waiting for a port', function (): void {
    $server = @stream_socket_server('tcp://[::1]:0', $errorCode, $errorMessage);

    if ($server === false) {
        $this->markTestSkipped('IPv6 loopback is unavailable in this environment.');
    }

    $openPort = portFromSocketAddress((string) stream_socket_get_name($server, false));
    $container = new ManualStartedTestContainer('::1', $openPort);

    new WaitForPort(port: 8080, timeout: 400, pollInterval: 10)->wait($container);

    fclose($server);

    expect($container->calls)->toBeGreaterThanOrEqual(1);
});

final class FlakyExecInspectDocker extends Docker
{
    public int $inspectCalls = 0;

    public function __construct(private readonly int $notFoundBeforeSuccess) {}

    public function containerExec(string $id, ?ContainersIdExecPostBody $requestBody = null, string $fetch = self::FETCH_OBJECT)
    {
        return (new IdResponse)->setId('exec-1');
    }

    public function executeRawEndpoint(Endpoint $endpoint): ResponseInterface
    {
        return new Response(200, [], 'out');
    }

    public function execInspect(string $id, string $fetch = self::FETCH_OBJECT)
    {
        $this->inspectCalls++;

        if ($this->inspectCalls <= $this->notFoundBeforeSuccess) {
            throw new ExecInspectNotFoundException(new ErrorResponse, new Response(404));
        }

        return (new ExecIdJsonGetResponse200)->setExitCode(0);
    }
}

it('retries exec inspect while docker reports the exec as not found', function (): void {
    $docker = new FlakyExecInspectDocker(notFoundBeforeSuccess: 2);

    $result = new StartedContainer(new StartedGenericContainer('abc', $docker))->exec(['true']);

    expect($result->exitCode)->toBe(0)
        ->and($docker->inspectCalls)->toBe(3);
});

it('gives up when exec inspect keeps reporting the exec as not found', function (): void {
    $docker = new FlakyExecInspectDocker(notFoundBeforeSuccess: 100);

    expect(fn (): ExecResult => new StartedContainer(new StartedGenericContainer('abc', $docker))->exec(['true']))
        ->toThrow(ExecInspectNotFoundException::class);
});
