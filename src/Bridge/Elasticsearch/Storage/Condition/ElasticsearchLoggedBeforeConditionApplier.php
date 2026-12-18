<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\LoggedBeforeCondition;

/**
 * @internal
 */
final class ElasticsearchLoggedBeforeConditionApplier implements ElasticsearchConditionApplierInterface
{
    public function apply(ActivityLogConditionInterface $condition, ElasticsearchFilterQuery $query): void
    {
        \assert($condition instanceof LoggedBeforeCondition);

        $query->addDateBound('loggedAt', 'lt', $condition->getLoggedBefore());
    }
}
