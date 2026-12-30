<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Integration\SystemInfo;

use Ibexa\Bundle\SystemInfo\SystemInfo\Collector\RepositorySystemInfoCollector;
use Ibexa\Contracts\Test\Core\IbexaKernelTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RepositorySystemInfoCollector::class)]
final class MongoDbTest extends IbexaKernelTestCase
{
    public function testTheDatabaseIsDescribed(): void
    {
        if (!self::createKernel() instanceof MongoDbTestKernel) {
            self::markTestSkipped('KERNEL_CLASS is not the kernel for MongoDB');
        }

        $info = self::getIbexaTestCore()->getServiceByClassName(RepositorySystemInfoCollector::class)->collect();

        self::assertSame('mongodb', $info->type);
        self::assertSame('integration', $info->name);
        self::assertGreaterThan(0, $info->repositoryMetrics->publishedCount);
        self::assertGreaterThan(0, $info->repositoryMetrics->usersCount);
        self::assertGreaterThan(0, $info->repositoryMetrics->contentTypesCount);
        self::assertGreaterThanOrEqual(
            $info->repositoryMetrics->publishedCount,
            $info->repositoryMetrics->versionsCount
        );
    }
}
