<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Bundle\SystemInfo\SystemInfo\Collector;

use Doctrine\DBAL\Connection;
use Ibexa\Bundle\SystemInfo\SystemInfo\Value\RepositoryMetrics;
use Ibexa\Bundle\SystemInfo\SystemInfo\Value\RepositorySystemInfo;
use Ibexa\Contracts\DoctrineSchema\Database\DatabasePlatformResolver;
use Ibexa\DoctrineSchema\Database\MongoDb\MongoDbDriver;
use Ibexa\DoctrineSchema\MongoDb\Connection as MongoDbConnection;
use Ibexa\DoctrineSchema\MongoDb\ConnectionSettings;
use Ibexa\SystemInfo\Storage\MetricsProvider;
use SensitiveParameter;

/**
 * Collects database information using Doctrine.
 */
readonly class RepositorySystemInfoCollector implements SystemInfoCollector
{
    public function __construct(
        private Connection $connection,
        private MetricsProvider $metricsProvider
    ) {}

    /**
     * Collects information about the database Ibexa DXP is using.
     *  - type
     *  - name
     *  - host (not for MongoDB)
     *  - username (not for MongoDB)
     *  - repository metrics (containing count of content objects, users, drafts etc.).
     */
    public function collect(): RepositorySystemInfo
    {
        $params = $this->connection->getParams();
        // An earlier doctrine-schema has no driver for MongoDB
        $mongoDbUrl = class_exists(MongoDbDriver::class) ? $params[MongoDbDriver::URL_PARAMETER] ?? null : null;
        if (is_string($mongoDbUrl)) {
            return $this->describeMongoDb($mongoDbUrl);
        }

        return new RepositorySystemInfo([
            'type' => $this->getDatabasePlatformName(),
            'name' => $this->connection->getDatabase(),
            'host' => $params['host'] ?? '',
            'username' => $params['user'] ?? '',
            'repositoryMetrics' => $this->populateRepositoryMetricsData(),
        ]);
    }

    /**
     * The address of the server and the user stay out: both come from an address that can hold a password.
     */
    private function describeMongoDb(
        #[SensitiveParameter]
        string $url
    ): RepositorySystemInfo {
        $mongoDb = new MongoDbConnection(ConnectionSettings::fromUrl($url));

        return new RepositorySystemInfo([
            'type' => 'mongodb',
            'name' => $mongoDb->getDatabase(),
            'host' => '',
            'username' => '',
            'serverVersion' => $mongoDb->getServerVersion(),
            'lowestServerVersion' => MongoDbConnection::LOWEST_SERVER_VERSION,
            'transactionTimeLimit' => $mongoDb->getTransactionTimeLimit(),
            'repositoryMetrics' => $this->populateRepositoryMetricsData(),
        ]);
    }

    private function getDatabasePlatformName(): string
    {
        $platform = $this->connection->getDatabasePlatform();

        // The resolver returns null for a platform it does not recognise rather than throwing.
        return DatabasePlatformResolver::resolveName($platform)->value ?? $platform::class;
    }

    private function populateRepositoryMetricsData(): RepositoryMetrics
    {
        return new RepositoryMetrics([
            'publishedCount' => $this->metricsProvider->provideMetrics('published')->getValue(),
            'usersCount' => $this->metricsProvider->provideMetrics('users')->getValue(),
            'draftsCount' => $this->metricsProvider->provideMetrics('drafts')->getValue(),
            'versionsCount' => $this->metricsProvider->provideMetrics('versions')->getValue(),
            'contentTypesCount' => $this->metricsProvider->provideMetrics('content_types')->getValue(),
        ]);
    }
}
