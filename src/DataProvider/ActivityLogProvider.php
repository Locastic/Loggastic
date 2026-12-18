<?php

namespace Locastic\Loggastic\DataProvider;

use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Storage\ActivityLogStorageInterface;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;

final class ActivityLogProvider implements FilterableActivityLogProviderInterface
{
    public function __construct(private readonly ActivityLogStorageInterface $activityLogStorage)
    {
    }

    public function getActivityLogsByClass(string $className, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        return $this->activityLogStorage->findByClass($className, $sort, $limit, $offset);
    }

    public function getActivityLogsByClassAndId(
        string $className,
        mixed $objectId,
        array $sort = [],
        int $limit = 20,
        int $offset = 0,
    ): array {
        return $this->activityLogStorage->findByClassAndObjectId($className, $objectId, $sort, $limit, $offset);
    }

    public function getActivityLogsByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        // each storage treats a negative number in its own way: an error, all logs, or one log less
        if ($limit < 0) {
            throw InvalidActivityLogFilterException::negativeNumber('limit', $limit);
        }

        if ($offset < 0) {
            throw InvalidActivityLogFilterException::negativeNumber('offset', $offset);
        }

        return $this->getFilterableStorage()->findByFilter($className, $filter, $sort, $limit, $offset);
    }

    public function countActivityLogsByFilter(string $className, ActivityLogFilter $filter): int
    {
        return $this->getFilterableStorage()->countByFilter($className, $filter);
    }

    /**
     * A custom storage can implement only ActivityLogStorageInterface, so the
     * filter methods check the configured storage when they are called.
     */
    private function getFilterableStorage(): FilterableActivityLogStorageInterface
    {
        if (!$this->activityLogStorage instanceof FilterableActivityLogStorageInterface) {
            throw FilterNotSupportedException::forStorage($this->activityLogStorage);
        }

        return $this->activityLogStorage;
    }
}
