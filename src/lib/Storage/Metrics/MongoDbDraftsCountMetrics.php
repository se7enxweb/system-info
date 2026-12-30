<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\SystemInfo\Storage\Metrics;

use Ibexa\Contracts\Core\Persistence\Content\ContentInfo;
use Ibexa\Core\Persistence\Legacy\Content\Gateway as ContentGateway;
use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Ibexa\SystemInfo\Storage\Metrics;

/**
 * Counts the drafts of content that is not in the trash.
 *
 * @internal
 */
final readonly class MongoDbDraftsCountMetrics implements Metrics
{
    private const int PORTION = 1000;

    public function __construct(private Storage $storage) {}

    public function getValue(): int
    {
        return $this->storage->readAtOnce(fn (): int => $this->countDrafts());
    }

    private function countDrafts(): int
    {
        $drafts = array_count_values($this->storage->findColumn(
            ContentGateway::CONTENT_VERSION_TABLE,
            'contentobject_id',
            ['status' => ContentInfo::STATUS_DRAFT]
        ));

        $count = 0;
        foreach (array_chunk($drafts, self::PORTION, true) as $portion) {
            $contentIds = $this->storage->findColumn(ContentGateway::CONTENT_ITEM_TABLE, 'id', [
                'id' => ['in' => array_keys($portion)],
                'status' => ['not' => ContentInfo::STATUS_TRASHED],
            ]);
            $count += array_sum(array_intersect_key($portion, array_flip($contentIds)));
        }

        return $count;
    }
}
