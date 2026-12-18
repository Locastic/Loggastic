<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Storage\InMemory\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\LoggedBeforeCondition;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * The other storages keep timestamps to the second, so this one compares seconds.
 *
 * @internal
 */
final class InMemoryLoggedBeforeConditionApplier implements InMemoryConditionApplierInterface
{
    public function matches(ActivityLogConditionInterface $condition, ActivityLogInterface $log): bool
    {
        \assert($condition instanceof LoggedBeforeCondition);

        return $log->getLoggedAt()->getTimestamp() < $condition->getLoggedBefore()->getTimestamp();
    }
}
