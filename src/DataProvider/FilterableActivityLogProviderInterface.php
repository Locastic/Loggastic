<?php

declare(strict_types=1);

namespace Locastic\Loggastic\DataProvider;

use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * Reads and counts the activity logs of a class by filter: object ID, action,
 * user and date range.
 */
interface FilterableActivityLogProviderInterface extends ActivityLogProviderInterface
{
    /**
     * @param array<string, string> $sort map of field name to direction ('asc' or 'desc')
     *
     * @return array<int, ActivityLogInterface>
     *
     * @throws FilterNotSupportedException when the configured storage cannot read activity logs by filter
     */
    public function getActivityLogsByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array;

    /**
     * Returns the number of all activity logs of the class that match the filter.
     *
     * @throws FilterNotSupportedException when the configured storage cannot read activity logs by filter
     */
    public function countActivityLogsByFilter(string $className, ActivityLogFilter $filter): int;
}
