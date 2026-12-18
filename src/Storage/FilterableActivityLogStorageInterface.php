<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Storage;

use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * An activity log storage that also reads and counts the activity logs of a
 * class by filter. The built-in storages implement it. Implement it in a
 * custom storage to use the filter methods of the activity log provider.
 *
 * A filter holds a list of condition objects (ActivityLogFilter::getConditions()).
 * A log must match each of them. The conditions of the bundle are in the
 * namespace Locastic\Loggastic\Filter\Condition: the object ID, the action,
 * one field of the user, "logged from" (this time or later) and "logged
 * before" (earlier than this time). An application can add its own classes.
 *
 * A storage applies each condition of the filter, or it throws
 * FilterNotSupportedException. This is also the rule for a condition class
 * that the storage does not know. A storage never ignores a condition, because
 * the result then has logs that the caller did not ask for. Two conditions on
 * the same field are two checks: the second one does not replace the first.
 */
interface FilterableActivityLogStorageInterface extends ActivityLogStorageInterface
{
    /**
     * @param array<string, string> $sort map of field name to direction ('asc' or 'desc'). The field names are "loggedAt", "action" and "objectId". A storage ignores other names, and it never sends them to its server
     *
     * @return array<int, ActivityLogInterface>
     *
     * @throws FilterNotSupportedException       when the storage cannot apply one of the conditions
     * @throws InvalidActivityLogFilterException when the limit or the offset is negative
     */
    public function findByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array;

    /**
     * Returns the number of all activity logs of the class that match the filter.
     *
     * @throws FilterNotSupportedException when the storage cannot apply one of the conditions
     */
    public function countByFilter(string $className, ActivityLogFilter $filter): int;
}
