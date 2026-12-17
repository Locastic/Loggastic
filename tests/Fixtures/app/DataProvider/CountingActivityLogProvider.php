<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\Fixtures\App\DataProvider;

use Locastic\Loggastic\DataProvider\FilterableActivityLogProviderInterface;
use Locastic\Loggastic\Filter\ActivityLogFilter;

/**
 * A decorator of the activity log provider, as an application writes it, for
 * example to show a user only the logs of their own tenant. It counts the reads
 * that go through it.
 */
final class CountingActivityLogProvider implements FilterableActivityLogProviderInterface
{
    public int $reads = 0;

    public function __construct(private readonly FilterableActivityLogProviderInterface $inner)
    {
    }

    public function getActivityLogsByClass(string $className, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        ++$this->reads;

        return $this->inner->getActivityLogsByClass($className, $sort, $limit, $offset);
    }

    public function getActivityLogsByClassAndId(string $className, mixed $objectId, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        ++$this->reads;

        return $this->inner->getActivityLogsByClassAndId($className, $objectId, $sort, $limit, $offset);
    }

    public function getActivityLogsByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        ++$this->reads;

        return $this->inner->getActivityLogsByFilter($className, $filter, $sort, $limit, $offset);
    }

    public function countActivityLogsByFilter(string $className, ActivityLogFilter $filter): int
    {
        ++$this->reads;

        return $this->inner->countActivityLogsByFilter($className, $filter);
    }
}
