<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Storage;

use function Eznix86\PestPluginTestContainers\rustfs;

it('should store, read and check files on the rustfs disk', function (): void {
    $container = rustfs()->asStorage('rustfs')->start();
    $disk = Storage::disk('rustfs');

    $disk->put('docs/hello.txt', 'hello rustfs');

    expect(config('filesystems.default'))->toBe('rustfs')
        ->and($container->connectionName())->not->toBe('rustfs')
        ->and($disk->get('docs/hello.txt'))->toBe('hello rustfs')
        ->and($disk->exists('docs/hello.txt'))->toBeTrue()
        ->and($disk->exists('docs/missing.txt'))->toBeFalse()
        ->and('docs/hello.txt')->toBeInStorage()
        ->and('docs/missing.txt')->toNotBeInStorage();
});

it('should serve rustfs temporary urls to a plain http client', function (): void {
    rustfs()->asStorage()->start();
    $disk = Storage::disk();
    $http = new Client(['http_errors' => false]);

    $disk->put('download.txt', 'signed download');
    $download = $http->get($disk->temporaryUrl('download.txt', now()->addMinutes(5)));

    ['url' => $uploadUrl, 'headers' => $uploadHeaders] = $disk->temporaryUploadUrl('upload.txt', now()->addMinutes(5));
    $upload = $http->put($uploadUrl, ['headers' => $uploadHeaders, 'body' => 'signed upload']);

    expect($download->getStatusCode())->toBe(200)
        ->and((string) $download->getBody())->toBe('signed download')
        ->and($upload->getStatusCode())->toBe(200)
        ->and($disk->get('upload.txt'))->toBe('signed upload');
});

it('should reuse a named rustfs container and keep its bucket', function (): void {
    $reuseName = 'pest-plugin-rustfs-'.str_replace('.', '-', uniqid('', true));

    $first = rustfs()->reuse($reuseName)->asStorage()->start();

    try {
        Storage::disk()->put('kept.txt', 'still here');

        $second = rustfs()->reuse($reuseName)->asStorage()->start();

        expect($second->raw()->getId())->toBe($first->raw()->getId())
            ->and($second->connectionName())->toBe($reuseName)
            ->and(Storage::disk($reuseName)->get('kept.txt'))->toBe('still here');
    } finally {
        $first->stop();
    }
});

it('should start rustfs from an overridden image', function (): void {
    $container = rustfs()->image('rustfs/rustfs:1.0.7-glibc')->asStorage()->start();

    Storage::disk()->put('glibc.txt', 'ok');

    $container->expect('rustfs --version')->toRunSuccessfully()->toContain('1.0.7');

    expect(Storage::disk()->get('glibc.txt'))->toBe('ok');
});
