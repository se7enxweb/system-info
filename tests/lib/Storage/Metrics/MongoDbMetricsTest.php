<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\SystemInfo\Storage\Metrics;

use Ibexa\Contracts\Core\Persistence\Content\ContentInfo;
use Ibexa\Core\Persistence\Legacy\Content\Gateway as ContentGateway;
use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Ibexa\Core\Persistence\Legacy\SharedDatabase\ExponentialNames;
use Ibexa\DoctrineSchema\MongoDb\CollectionDefinitions;
use Ibexa\DoctrineSchema\MongoDb\Connection;
use Ibexa\DoctrineSchema\MongoDb\ConnectionSettings;
use Ibexa\DoctrineSchema\MongoDb\IdGenerator;
use Ibexa\DoctrineSchema\MongoDb\SchemaInstaller;
use Ibexa\SystemInfo\Storage\Metrics\MongoDbCountMetrics;
use Ibexa\SystemInfo\Storage\Metrics\MongoDbDraftsCountMetrics;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MongoDbCountMetrics::class)]
#[CoversClass(MongoDbDraftsCountMetrics::class)]
final class MongoDbMetricsTest extends TestCase
{
    public function testDraftsOfTrashedContentAreNotCounted(): void
    {
        $url = getenv('MONGODB_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('The environment variable MONGODB_URL names no server');
        }
        $connection = new Connection(ConnectionSettings::fromUrl($url));
        $connection->runOutsideTransaction(['dropDatabase' => 1]);
        $definitions = new CollectionDefinitions();
        self::assertSame([], (new SchemaInstaller($connection, $definitions))->install());
        $storage = new Storage($connection, $definitions, new IdGenerator($connection), new ExponentialNames());

        $published = ContentInfo::STATUS_PUBLISHED;
        foreach ([1 => $published, 2 => ContentInfo::STATUS_TRASHED] as $id => $status) {
            $storage->insert(ContentGateway::CONTENT_ITEM_TABLE, [
                'id' => $id,
                'status' => $status,
                'remote_id' => 'content-' . $id,
            ]);
        }
        foreach ([[1, 1, 1], [1, 2, 0], [1, 3, 0], [2, 1, 0]] as [$contentId, $version, $status]) {
            $storage->insert(ContentGateway::CONTENT_VERSION_TABLE, [
                'contentobject_id' => $contentId,
                'version' => $version,
                'status' => $status,
            ]);
        }

        self::assertSame(2, (new MongoDbDraftsCountMetrics($storage))->getValue());
        self::assertSame(4, (new MongoDbCountMetrics($storage, ContentGateway::CONTENT_VERSION_TABLE))->getValue());
        self::assertSame(1, (new MongoDbCountMetrics(
            $storage,
            ContentGateway::CONTENT_ITEM_TABLE,
            ['status' => $published]
        ))->getValue());
    }
}
