<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Storage\InMemory\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\LoggedFromCondition;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * The other storages keep timestamps to the second, so this one compares seconds.
 *
 * @internal
 */
final class InMemoryLoggedFromConditionApplier implements InMemoryConditionApplierInterface
{
    public function matches(ActivityLogConditionInterface $condition, ActivityLogInterface $log): bool
    {
        \assert($condition instanceof LoggedFromCondition);

        return $log->getLoggedAt()->getTimestamp() >= $condition->getLoggedFrom()->getTimestamp();
    }
}
