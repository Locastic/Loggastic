<?php

declare(strict_types=1);

namespace Locastic\Loggastic\DataProvider;

use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * Reads and counts the activity logs of a class by filter: object ID, action,
 * user and date range.
 */
interface FilterableActivityLogProviderInterface extends ActivityLogProviderInterface
{
    /**
     * @param array<string, string> $sort   map of field name to direction ('asc' or 'desc'). The field names are "loggedAt", "action" and "objectId". The storages ignore other names. The Elasticsearch storage can sort by "action" or "objectId" only if the index maps the field as "keyword"
     * @param int                   $limit  0 or more
     * @param int                   $offset 0 or more
     *
     * @return array<int, ActivityLogInterface>
     *
     * @throws FilterNotSupportedException       when the configured storage cannot read activity logs by filter, or cannot apply one of the conditions
     * @throws InvalidActivityLogFilterException when the limit or the offset is negative
     */
    public function getActivityLogsByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array;

    /**
     * Returns the number of all activity logs of the class that match the filter.
     *
     * @throws FilterNotSupportedException when the configured storage cannot count activity logs by filter, or cannot apply one of the conditions
     */
    public function countActivityLogsByFilter(string $className, ActivityLogFilter $filter): int;
}
