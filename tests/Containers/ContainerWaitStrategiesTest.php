<?php

declare(strict_types=1);

use Eznix86\PestPluginTestContainers\Container\StartedContainer;
use Eznix86\PestPluginTestContainers\Tests\TestCase;

it('should wait for command success before continuing', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    $container = $testCase->container('alpine:3.25.0')
        ->command(idleContainerCommand())
        ->waitForCommand(['sh', '-lc', 'test -d /bin'])
        ->start();

    $container
        ->expect('echo ready')
        ->toRunSuccessfully()
        ->toContain('ready');
});

it('should wait for log output before continuing', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    $container = $testCase->container('alpine:3.25.0')
        ->command(['sh', '-lc', 'echo plugin-ready && while true; do sleep 1; done'])
        ->waitForLog('plugin-ready')
        ->start();

    $container->expect('plugin-ready')->toBeInLogs();
});

it('should wait for mapped port before continuing', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    $container = $testCase->container('nginx:1.30.8-alpine')
        ->ports([80])
        ->waitForPort(80)
        ->start();

    expect($container)->toBeInstanceOf(StartedContainer::class)
        ->and($container->getGeneratedPortFor(80))->toBeInt();
});

it('should wait for http endpoint before continuing', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    $container = $testCase->container('nginx:1.30.8-alpine')
        ->ports([80])
        ->waitForHttp(path: '/', port: 80, timeoutSeconds: 20)
        ->start();

    expect($container)->toBeInstanceOf(StartedContainer::class)
        ->and($container->getGeneratedPortFor(80))->toBeInt();
});
