<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Bundle\SystemInfo\SystemInfo\Collector;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Ibexa\Bundle\SystemInfo\SystemInfo\Collector\RepositorySystemInfoCollector;
use Ibexa\Bundle\SystemInfo\SystemInfo\Value\RepositoryMetrics;
use Ibexa\Bundle\SystemInfo\SystemInfo\Value\RepositorySystemInfo;
use Ibexa\DoctrineSchema\Database\MongoDb\MongoDbDriver;
use Ibexa\DoctrineSchema\MongoDb\ConnectionSettings;
use Ibexa\SystemInfo\Storage\Metrics;
use Ibexa\SystemInfo\Storage\MetricsProvider;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

#[CoversMethod(RepositorySystemInfoCollector::class, 'collect')]
#[CoversMethod(RepositorySystemInfoCollector::class, 'splitMongoDbUrl')]
final class RepositorySystemInfoCollectorTest extends TestCase
{
    private Connection & MockObject $dbalConnectionMock;

    private AbstractMySQLPlatform & Stub $dbalPlatformMock;

    private MetricsProvider & MockObject $metricsProviderMock;

    private Metrics & MockObject $metricsMock;

    private RepositorySystemInfoCollector $repositoryCollector;

    protected function setUp(): void
    {
        $this->dbalConnectionMock = $this->createMock(Connection::class);
        $this->dbalPlatformMock = self::createStub(AbstractMySQLPlatform::class);
        $this->metricsProviderMock = $this->createMock(MetricsProvider::class);
        $this->metricsMock = $this->createMock(Metrics::class);

        $this->repositoryCollector = new RepositorySystemInfoCollector(
            $this->dbalConnectionMock,
            $this->metricsProviderMock
        );
    }

    public function testCollect(): void
    {
        $expected = new RepositorySystemInfo([
            'type' => 'mysql',
            'name' => 'ibexa_db',
            'host' => 'localhost',
            'username' => 'ibexa_user',
            'repositoryMetrics' => new RepositoryMetrics([
                'publishedCount' => 10,
                'usersCount' => 5,
                'draftsCount' => 20,
                'versionsCount' => 32,
                'contentTypesCount' => 8,
            ]),
        ]);

        $this->dbalConnectionMock
            ->expects($this->once())
            ->method('getDatabasePlatform')
            ->willReturn($this->dbalPlatformMock);

        $this->dbalConnectionMock
            ->expects($this->once())
            ->method('getDatabase')
            ->willReturn($expected->name);

        $this->dbalConnectionMock
            ->expects($this->once())
            ->method('getParams')
            ->willReturn([
                'host' => $expected->host,
                'user' => $expected->username,
            ]);
        $matcher = $this->exactly(5);

        $this->metricsProviderMock
            ->expects($matcher)
            ->method('provideMetrics')->willReturnCallback(function (...$parameters) use ($matcher): Metrics {
                if ($matcher->numberOfInvocations() === 1) {
                    self::assertSame('published', $parameters[0]);

                    return $this->metricsMock;
                }
                if ($matcher->numberOfInvocations() === 2) {
                    self::assertSame('users', $parameters[0]);

                    return $this->metricsMock;
                }
                if ($matcher->numberOfInvocations() === 3) {
                    self::assertSame('drafts', $parameters[0]);

                    return $this->metricsMock;
                }
                if ($matcher->numberOfInvocations() === 4) {
                    self::assertSame('versions', $parameters[0]);

                    return $this->metricsMock;
                }
                self::assertSame('content_types', $parameters[0]);

                return $this->metricsMock;
            });

        $this->metricsMock
            ->expects($this->exactly(5))
            ->method('getValue')
            ->willReturnOnConsecutiveCalls(
                $expected->repositoryMetrics->publishedCount,
                $expected->repositoryMetrics->usersCount,
                $expected->repositoryMetrics->draftsCount,
                $expected->repositoryMetrics->versionsCount,
                $expected->repositoryMetrics->contentTypesCount,
            );

        $value = $this->repositoryCollector->collect();

        self::assertEquals($expected, $value);
    }

    public function testCollectOnMongoDb(): void
    {
        $url = getenv('MONGODB_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('The environment variable MONGODB_URL names no server');
        }
        $this->dbalConnectionMock
            ->expects($this->once())
            ->method('getParams')
            ->willReturn([MongoDbDriver::URL_PARAMETER => $url]);
        $this->metricsProviderMock
            ->expects($this->exactly(5))
            ->method('provideMetrics')
            ->willReturn($this->metricsMock);
        $this->metricsMock
            ->expects($this->exactly(5))
            ->method('getValue')
            ->willReturn(1);

        $value = $this->repositoryCollector->collect();

        self::assertSame('mongodb', $value->type);
        self::assertSame(ConnectionSettings::fromUrl($url)->getDatabase(), $value->name);
        self::assertGreaterThan(0, $value->transactionTimeLimit);
        self::assertTrue(version_compare($value->serverVersion, $value->lowestServerVersion, '>='));
    }

    #[DataProvider('provideMongoDbUrls')]
    public function testServersAndUserOfMongoDbUrl(
        string $url,
        string $host,
        string $username
    ): void {
        self::assertSame(
            ['host' => $host, 'username' => $username],
            RepositorySystemInfoCollector::splitMongoDbUrl($url)
        );
    }

    /**
     * Every password contains "secret" and "word", so that an expected value with a part of it would stand out.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideMongoDbUrls(): iterable
    {
        yield 'no user' => ['mongodb://db1:27017/site', 'db1:27017', ''];
        yield 'no user, no database' => ['mongodb://db1', 'db1', ''];
        yield 'user without a password' => ['mongodb://editor@db1/site', 'db1', 'editor'];
        yield 'user and password' => ['mongodb://editor:secretword@db1:27017/site', 'db1:27017', 'editor'];
        yield 'several servers' => [
            'mongodb://editor:secretword@db1:27017,db2:27018,db3/site?replicaSet=rs0',
            'db1:27017,db2:27018,db3',
            'editor',
        ];
        yield 'several servers, no user' => ['mongodb://db1,db2/site?replicaSet=rs0', 'db1,db2', ''];
        yield 'DNS list' => ['mongodb+srv://editor:secretword@cluster.example/site', 'cluster.example', 'editor'];
        yield 'DNS list, no user' => ['mongodb+srv://cluster.example/site', 'cluster.example', ''];
        yield 'encoded user' => ['mongodb://site%40home%3Aone:secretword@db1/site', 'db1', 'site@home:one'];
        yield 'encoded password' => ['mongodb://editor:secret%40%3A%2F%3F%25%23word@db1/site', 'db1', 'editor'];
        yield 'options without a database' => ['mongodb://editor:secretword@db1?tls=true', 'db1', 'editor'];
        yield 'IPv6' => ['mongodb://editor:secretword@[::1]:27017/site', '[::1]:27017', 'editor'];
        yield 'at sign in an option' => ['mongodb://editor:secretword@db1/site?appName=a@b', 'db1', 'editor'];
        yield 'at sign in an option, no user' => ['mongodb://db1/site?appName=a@b', 'db1', ''];
        // Not valid, but no reason to show the password
        yield 'password with an at sign' => ['mongodb://editor:secret@word@db1/site', 'db1', 'editor'];
        yield 'password with a colon' => ['mongodb://editor:secret:word@db1/site', 'db1', 'editor'];
        yield 'password with a slash' => ['mongodb://editor:secret/word@db1/site', '', ''];
        yield 'password with an at sign and a slash' => ['mongodb://editor:secret@wo/rd@db1/site', '', 'editor'];
        yield 'password like an option' => ['mongodb://editor:secret/x?y=word@db1/site', '', ''];
        yield 'password with a question mark' => ['mongodb://editor:secret?word@db1/site', '', ''];
    }

    public function testWhatOnlyMongoDbHasIsNotListedForOtherDatabases(): void
    {
        $this->dbalConnectionMock
            ->expects($this->once())
            ->method('getParams')
            ->willReturn([]);
        $this->dbalConnectionMock
            ->expects($this->once())
            ->method('getDatabasePlatform')
            ->willReturn($this->dbalPlatformMock);
        $this->dbalConnectionMock
            ->expects($this->once())
            ->method('getDatabase')
            ->willReturn('ibexa_db');
        $this->metricsProviderMock
            ->expects($this->exactly(5))
            ->method('provideMetrics')
            ->willReturn($this->metricsMock);
        $this->metricsMock
            ->expects($this->exactly(5))
            ->method('getValue')
            ->willReturn(1);

        $values = json_encode($this->repositoryCollector->collect(), JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('transactionTimeLimit', $values);
        self::assertStringNotContainsString('serverVersion', $values);
    }
}
