<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Storage\InMemory\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * Applies one class of filter condition in the in-memory storage. The storage
 * calls it only for a condition of that class.
 *
 * @internal
 */
interface InMemoryConditionApplierInterface
{
    /**
     * Tells if the log passes the condition.
     */
    public function matches(ActivityLogConditionInterface $condition, ActivityLogInterface $log): bool;
}
