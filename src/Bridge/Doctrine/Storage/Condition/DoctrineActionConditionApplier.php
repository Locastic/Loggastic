<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Doctrine\Storage\Condition;

use Locastic\Loggastic\Filter\Condition\ActionCondition;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;

/**
 * The comparison uses the collation of the action column.
 *
 * @internal
 */
final class DoctrineActionConditionApplier implements DoctrineConditionApplierInterface
{
    public function apply(ActivityLogConditionInterface $condition, DoctrineFilterQuery $query): void
    {
        \assert($condition instanceof ActionCondition);

        $query->andWhere('action = '.$query->createParameter($condition->getAction()));
    }
}
