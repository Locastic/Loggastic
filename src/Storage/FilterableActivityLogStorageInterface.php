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
 *
 * The contract of this interface is the five conditions of ActivityLogFilter:
 * the object ID, the action, the fields of the user, "logged from" (this time
 * or later) and "logged before" (earlier than this time). A storage applies
 * each condition that the filter has, or it throws FilterNotSupportedException.
 * It never ignores a condition, because the result then has logs that the
 * caller did not ask for.
 *
 * A later release that adds a condition to the filter adds an interface that
 * extends this one. A storage that implements only this interface is then not
 * called for a filter with the new condition.
 */
interface FilterableActivityLogStorageInterface extends ActivityLogStorageInterface
{
    /**
     * @param array<string, string> $sort map of field name to direction ('asc' or 'desc'). The field names are "loggedAt", "action" and "objectId". A storage ignores other names, and it never sends them to its server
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
