<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\ObjectIdCondition;

/**
 * @internal
 */
final class ElasticsearchObjectIdConditionApplier implements ElasticsearchConditionApplierInterface
{
    public function apply(ActivityLogConditionInterface $condition, ElasticsearchFilterQuery $query): void
    {
        \assert($condition instanceof ObjectIdCondition);

        $query->addExactMatch('objectId', $condition->getObjectId());
    }
}
