<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Doctrine\Storage\Condition;

use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;

/**
 * Applies one class of filter condition in the Doctrine storage. The storage
 * calls it only for a condition of that class.
 *
 * @internal
 */
interface DoctrineConditionApplierInterface
{
    /**
     * @throws FilterNotSupportedException when the database platform cannot apply the condition
     */
    public function apply(ActivityLogConditionInterface $condition, DoctrineFilterQuery $query): void;
}
