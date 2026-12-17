<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\Fixtures\App\DataProvider;

use Locastic\Loggastic\DataProvider\ActivityLogProviderInterface;

/**
 * A decorator of the activity log provider that an application wrote before the
 * reads by filter. It implements only ActivityLogProviderInterface, and it
 * counts the reads that go through it.
 */
final class OlderInterfaceActivityLogProvider implements ActivityLogProviderInterface
{
    public int $reads = 0;

    public function __construct(private readonly ActivityLogProviderInterface $inner)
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
}
