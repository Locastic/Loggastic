<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition;

use Locastic\Loggastic\Filter\Condition\ActionCondition;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;

/**
 * @internal
 */
final class ElasticsearchActionConditionApplier implements ElasticsearchConditionApplierInterface
{
    public function apply(ActivityLogConditionInterface $condition, ElasticsearchFilterQuery $query): void
    {
        \assert($condition instanceof ActionCondition);

        $query->addExactMatch('action', $condition->getAction());
    }
}
