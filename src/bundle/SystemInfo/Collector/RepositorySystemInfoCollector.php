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
     *  - host
     *  - username
     *  - repository metrics (containing count of content objects, users, drafts etc.).
     */
    public function collect(): RepositorySystemInfo
    {
        $params = $this->connection->getParams();
        $mongoDbUrl = $params[MongoDbDriver::URL_PARAMETER] ?? null;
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
     * Servers and user of a MongoDB address. The password is never part of either.
     *
     * An address can name several servers, which parse_url() does not understand.
     *
     * @internal
     *
     * @return array{host: string, username: string}
     */
    public static function splitMongoDbUrl(
        #[SensitiveParameter]
        string $url
    ): array {
        $address = preg_replace('#^[^/]+://#', '', $url) ?? '';
        $length = strcspn($address, '/?');
        $servers = substr($address, 0, $length);
        $credentials = '';
        // The last one: a password that was not encoded can contain others
        $end = strrpos($servers, '@');
        if ($end !== false) {
            $credentials = substr($servers, 0, $end);
            $servers = substr($servers, $end + 1);
        } elseif (preg_match('#^[^@]*@#', substr($address, $length), $matches) === 1
            && preg_match('#^/[^?]*\?[^=]*=#', $matches[0]) !== 1
        ) {
            // Not the value of an option, so a password with a "/" or "?" that was not encoded: no server stands here
            $servers = '';
        }

        return ['host' => $servers, 'username' => rawurldecode(explode(':', $credentials, 2)[0])];
    }

    private function describeMongoDb(
        #[SensitiveParameter]
        string $url
    ): RepositorySystemInfo {
        $address = self::splitMongoDbUrl($url);
        $mongoDb = new MongoDbConnection(ConnectionSettings::fromUrl($url));

        return new RepositorySystemInfo([
            'type' => 'mongodb',
            'name' => $mongoDb->getDatabase(),
            'host' => $address['host'],
            'username' => $address['username'],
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
