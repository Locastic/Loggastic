<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Doctrine\Storage\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\ObjectIdCondition;

/**
 * The comparison uses the collation of the object_id column.
 *
 * @internal
 */
final class DoctrineObjectIdConditionApplier implements DoctrineConditionApplierInterface
{
    public function apply(ActivityLogConditionInterface $condition, DoctrineFilterQuery $query): void
    {
        \assert($condition instanceof ObjectIdCondition);

        $query->andWhere('object_id = '.$query->createParameter($condition->getObjectId()));
    }
}
