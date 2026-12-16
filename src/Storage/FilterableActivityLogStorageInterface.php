<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Storage;

use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * An activity log storage that also reads and counts the activity logs of a
 * class by filter. The built-in storages implement it. Implement it in a
 * custom storage to use the filter methods of the activity log provider.
 */
interface FilterableActivityLogStorageInterface extends ActivityLogStorageInterface
{
    /**
     * @param array<string, string> $sort map of field name to direction ('asc' or 'desc')
     *
     * @return array<int, ActivityLogInterface>
     *
     * @throws FilterNotSupportedException when the storage cannot apply one of the conditions
     */
    public function findByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array;

    /**
     * Returns the number of all activity logs of the class that match the filter.
     *
     * @throws FilterNotSupportedException when the storage cannot apply one of the conditions
     */
    public function countByFilter(string $className, ActivityLogFilter $filter): int;
}
