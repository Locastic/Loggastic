<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\UserFieldCondition;

/**
 * @internal
 */
final class ElasticsearchUserFieldConditionApplier implements ElasticsearchConditionApplierInterface
{
    public function apply(ActivityLogConditionInterface $condition, ElasticsearchFilterQuery $query): void
    {
        \assert($condition instanceof UserFieldCondition);

        // UserFieldCondition permits no character that has a function in a field path
        $query->addExactMatch('user.'.$condition->getField(), $condition->getValue());
    }
}
