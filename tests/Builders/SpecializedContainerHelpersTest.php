<?php

declare(strict_types=1);

use Eznix86\PestPluginTestContainers\Builders\GarageContainerBuilder;
use Eznix86\PestPluginTestContainers\Builders\MariaDbContainerBuilder;
use Eznix86\PestPluginTestContainers\Builders\MeilisearchContainerBuilder;
use Eznix86\PestPluginTestContainers\Builders\MySqlContainerBuilder;
use Eznix86\PestPluginTestContainers\Builders\PostgresContainerBuilder;
use Eznix86\PestPluginTestContainers\Builders\RedisContainerBuilder;
use Eznix86\PestPluginTestContainers\Builders\RustfsContainerBuilder;
use Eznix86\PestPluginTestContainers\Builders\TypesenseContainerBuilder;

use function Eznix86\PestPluginTestContainers\garage;
use function Eznix86\PestPluginTestContainers\mariadb;
use function Eznix86\PestPluginTestContainers\meilisearch;
use function Eznix86\PestPluginTestContainers\mysql;
use function Eznix86\PestPluginTestContainers\postgres;
use function Eznix86\PestPluginTestContainers\redis;
use function Eznix86\PestPluginTestContainers\rustfs;
use function Eznix86\PestPluginTestContainers\typesense;

it('should provide specialized container helper functions', function (): void {
    expect(postgres())->toBeInstanceOf(PostgresContainerBuilder::class)
        ->and(mysql())->toBeInstanceOf(MySqlContainerBuilder::class)
        ->and(mariadb())->toBeInstanceOf(MariaDbContainerBuilder::class)
        ->and(redis())->toBeInstanceOf(RedisContainerBuilder::class)
        ->and(typesense())->toBeInstanceOf(TypesenseContainerBuilder::class)
        ->and(meilisearch())->toBeInstanceOf(MeilisearchContainerBuilder::class)
        ->and(rustfs())->toBeInstanceOf(RustfsContainerBuilder::class)
        ->and(garage())->toBeInstanceOf(GarageContainerBuilder::class);
});

it('should accept version tags in specialized helpers', function (): void {
    expect(postgres('19.0'))->toBeInstanceOf(PostgresContainerBuilder::class)
        ->and(mysql('26.10.0'))->toBeInstanceOf(MySqlContainerBuilder::class)
        ->and(mariadb('13.1.2'))->toBeInstanceOf(MariaDbContainerBuilder::class)
        ->and(redis('8.12.1-alpine'))->toBeInstanceOf(RedisContainerBuilder::class)
        ->and(typesense('30.2'))->toBeInstanceOf(TypesenseContainerBuilder::class)
        ->and(meilisearch('v1.59.0'))->toBeInstanceOf(MeilisearchContainerBuilder::class)
        ->and(rustfs('1.0.7'))->toBeInstanceOf(RustfsContainerBuilder::class)
        ->and(garage('v2.6.0'))->toBeInstanceOf(GarageContainerBuilder::class);
});
