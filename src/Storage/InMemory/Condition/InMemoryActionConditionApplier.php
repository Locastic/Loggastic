<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Storage\InMemory\Condition;

use Locastic\Loggastic\Filter\Condition\ActionCondition;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * @internal
 */
final class InMemoryActionConditionApplier implements InMemoryConditionApplierInterface
{
    public function matches(ActivityLogConditionInterface $condition, ActivityLogInterface $log): bool
    {
        \assert($condition instanceof ActionCondition);

        return $log->getAction() === $condition->getAction();
    }
}
