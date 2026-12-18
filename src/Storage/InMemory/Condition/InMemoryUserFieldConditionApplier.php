<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Storage\InMemory\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\UserFieldCondition;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * A saved value matches only if it is text or a whole number, as in the other
 * storages.
 *
 * @internal
 */
final class InMemoryUserFieldConditionApplier implements InMemoryConditionApplierInterface
{
    public function matches(ActivityLogConditionInterface $condition, ActivityLogInterface $log): bool
    {
        \assert($condition instanceof UserFieldCondition);

        $value = $log->getUser()[$condition->getField()] ?? null;

        return (is_string($value) || is_int($value)) && (string) $value === $condition->getValue();
    }
}
