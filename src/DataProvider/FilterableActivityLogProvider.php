<?php

declare(strict_types=1);

namespace Locastic\Loggastic\DataProvider;

use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * The service of FilterableActivityLogProviderInterface. It sends each read to
 * the ActivityLogProviderInterface service. An application can decorate that
 * service to limit what a user reads, for example to the logs of one tenant.
 * The reads by filter then also go through the decorator.
 *
 * A decorator that implements only ActivityLogProviderInterface stays valid, but
 * it cannot read by filter. The reads by filter never go around a decorator: in
 * that case they throw FilterNotSupportedException.
 *
 * @internal use FilterableActivityLogProviderInterface
 */
final class FilterableActivityLogProvider implements FilterableActivityLogProviderInterface
{
    public function __construct(private readonly ActivityLogProviderInterface $activityLogProvider)
    {
    }

    /**
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function getActivityLogsByClass(string $className, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        return $this->activityLogProvider->getActivityLogsByClass($className, $sort, $limit, $offset);
    }

    /**
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function getActivityLogsByClassAndId(string $className, mixed $objectId, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        return $this->activityLogProvider->getActivityLogsByClassAndId($className, $objectId, $sort, $limit, $offset);
    }

    public function getActivityLogsByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        return $this->getFilterableProvider()->getActivityLogsByFilter($className, $filter, $sort, $limit, $offset);
    }

    public function countActivityLogsByFilter(string $className, ActivityLogFilter $filter): int
    {
        return $this->getFilterableProvider()->countActivityLogsByFilter($className, $filter);
    }

    private function getFilterableProvider(): FilterableActivityLogProviderInterface
    {
        if (!$this->activityLogProvider instanceof FilterableActivityLogProviderInterface) {
            throw FilterNotSupportedException::forProvider($this->activityLogProvider);
        }

        return $this->activityLogProvider;
    }
}
