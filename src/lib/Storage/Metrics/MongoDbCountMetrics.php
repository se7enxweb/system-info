<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\SystemInfo\Storage\Metrics;

use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Ibexa\SystemInfo\Storage\Metrics;

/**
 * Counts the documents that match a filter.
 *
 * @internal
 */
final readonly class MongoDbCountMetrics implements Metrics
{
    /**
     * @param array<string, int> $filter
     */
    public function __construct(
        private Storage $storage,
        private string $table,
        private array $filter = []
    ) {}

    public function getValue(): int
    {
        return $this->storage->count($this->table, $this->filter);
    }
}
