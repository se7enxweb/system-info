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
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(RepositorySystemInfoCollector::class)]
final class MongoDbTest extends IbexaKernelTestCase
{
    protected function setUp(): void
    {
        if (!self::createKernel() instanceof MongoDbTestKernel) {
            self::markTestSkipped('KERNEL_CLASS is not the kernel for MongoDB');
        }
    }

    public function testTheDatabaseIsDescribed(): void
    {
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

    public function testTheCommandDescribesTheDatabase(): void
    {
        $command = new CommandTester((new Application(self::bootKernel()))->find('ibexa:system-info:dump'));

        self::assertSame(0, $command->execute(['info-collectors' => ['repository']]));
        $output = $command->getDisplay();
        $info = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($info);
        self::assertSame('mongodb', $info['repository']['type']);
        self::assertSame('integration', $info['repository']['name']);
        self::assertMatchesRegularExpression('/^\d+\.\d+/', $info['repository']['serverVersion']);
        self::assertSame('', $info['repository']['host']);
        self::assertSame('', $info['repository']['username']);
        self::assertStringNotContainsString('127.0.0.1', $output);
    }
}
