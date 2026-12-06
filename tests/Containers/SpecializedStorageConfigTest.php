<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;

use function Eznix86\PestPluginTestContainers\garage;
use function Eznix86\PestPluginTestContainers\rustfs;

it('should inject rustfs storage configuration', function (): void {
    $builder = rustfs()
        ->credentials('storage_user', 'storage_pass')
        ->asStorage();

    $container = $builder->start();
    $disk = $container->connectionName();
    $mappedPort = $container->mappedPort(9000);

    expect(config('filesystems.default'))->toBe($disk)
        ->and(config("filesystems.disks.{$disk}.driver"))->toBe('s3')
        ->and(config("filesystems.disks.{$disk}.key"))->toBe('storage_user')
        ->and(config("filesystems.disks.{$disk}.secret"))->toBe('storage_pass')
        ->and(config("filesystems.disks.{$disk}.bucket"))->toBe('test')
        ->and(config("filesystems.disks.{$disk}.visibility"))->toBe('private')
        ->and(config("filesystems.disks.{$disk}.endpoint"))->toBe(sprintf('http://%s:%d', $container->host(), $mappedPort))
        ->and(config("filesystems.disks.{$disk}.use_path_style_endpoint"))->toBeTrue()
        ->and(trimmedOutput($container, ['sh', '-lc', 'printenv RUSTFS_ACCESS_KEY']))->toBe('storage_user')
        ->and(trimmedOutput($container, ['sh', '-lc', 'printenv RUSTFS_SECRET_KEY']))->toBe('storage_pass');
});

it('should apply public mode for rustfs disk visibility and anonymous reads', function (): void {
    $container = rustfs()
        ->public()
        ->asStorage()
        ->start();
    $disk = $container->connectionName();

    Storage::disk($disk)->put('public.txt', 'hello');

    expect(config("filesystems.disks.{$disk}.visibility"))->toBe('public')
        ->and(anonymousStatus($container, 'test/public.txt'))->toBe(200);
});

it('should apply private mode for rustfs disk visibility and anonymous reads', function (): void {
    $container = rustfs()
        ->public()
        ->private()
        ->asStorage()
        ->start();
    $disk = $container->connectionName();

    Storage::disk($disk)->put('private.txt', 'hello');

    expect(config("filesystems.disks.{$disk}.visibility"))->toBe('private')
        ->and(anonymousStatus($container, 'test/private.txt'))->toBe(403);
});

it('should inject garage storage configuration with normalized credentials', function (): void {
    $builder = garage()
        ->credentials('garage-key', 'garage-secret')
        ->asStorage();

    $container = $builder->start();
    $disk = $container->connectionName();
    $mappedPort = $container->mappedPort(3900);

    expect(config('filesystems.default'))->toBe($disk)
        ->and(config("filesystems.disks.{$disk}.driver"))->toBe('s3')
        ->and(config("filesystems.disks.{$disk}.key"))->toBe($builder->accessKey())
        ->and(config("filesystems.disks.{$disk}.secret"))->toBe($builder->secretKey())
        ->and(config("filesystems.disks.{$disk}.region"))->toBe('garage')
        ->and(config("filesystems.disks.{$disk}.visibility"))->toBe('private')
        ->and(config("filesystems.disks.{$disk}.endpoint"))->toBe(sprintf('http://%s:%d', $container->host(), $mappedPort))
        ->and(config("filesystems.disks.{$disk}.use_path_style_endpoint"))->toBeTrue()
        ->and($builder->accessKey())->toStartWith('GK')
        ->and($builder->accessKey())->toMatch('/^GK[a-f0-9]{24}$/')
        ->and($builder->secretKey())->toMatch('/^[a-f0-9]{64}$/');
});

it('should apply public mode for garage disk visibility and website exposure', function (): void {
    $builder = garage()
        ->credentials('garage-key', 'garage-secret')
        ->public()
        ->asStorage();

    $container = $builder->start();
    $disk = $container->connectionName();

    expect(config("filesystems.disks.{$disk}.visibility"))->toBe('public');
});

it('should apply private mode for garage disk visibility and website exposure', function (): void {
    $builder = garage()
        ->credentials('garage-key', 'garage-secret')
        ->public()
        ->private()
        ->asStorage();

    $container = $builder->start();
    $disk = $container->connectionName();

    expect(config("filesystems.disks.{$disk}.visibility"))->toBe('private');
});

it('should provide storage expectations', function (): void {
    config(['filesystems.default' => 'testcontainer']);
    Storage::fake('testcontainer');

    Storage::disk('testcontainer')->put('present.txt', 'ok');

    expect('present.txt')->toBeInStorage()
        ->and('missing.txt')->toNotBeInStorage();
});
