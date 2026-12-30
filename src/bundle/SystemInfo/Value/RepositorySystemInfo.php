<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Bundle\SystemInfo\SystemInfo\Value;

use Ibexa\Contracts\Core\Repository\Values\ValueObject;

/**
 * Value for information about the database we are using.
 */
final class RepositorySystemInfo extends ValueObject implements SystemInfo
{
    public string $type;

    public string $name;

    public string $host;

    public string $username;

    /** MongoDB only, and not set for other databases */
    public string $serverVersion;

    /** MongoDB only, and not set for other databases: the lowest version the Platform is tested on */
    public string $lowestServerVersion;

    /**
     * MongoDB only, and not set for other databases: the seconds a transaction may take, or null when the account may
     * not read the server setting transactionLifetimeLimitSeconds.
     */
    public ?int $transactionTimeLimit;

    public RepositoryMetrics $repositoryMetrics;
}
