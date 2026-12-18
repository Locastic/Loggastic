<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Storage\InMemory\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\ObjectIdCondition;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * @internal
 */
final class InMemoryObjectIdConditionApplier implements InMemoryConditionApplierInterface
{
    public function matches(ActivityLogConditionInterface $condition, ActivityLogInterface $log): bool
    {
        \assert($condition instanceof ObjectIdCondition);

        return $log->getObjectId() === $condition->getObjectId();
    }
}
