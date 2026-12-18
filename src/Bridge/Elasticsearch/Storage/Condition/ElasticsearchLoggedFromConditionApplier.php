<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\LoggedFromCondition;

/**
 * @internal
 */
final class ElasticsearchLoggedFromConditionApplier implements ElasticsearchConditionApplierInterface
{
    public function apply(ActivityLogConditionInterface $condition, ElasticsearchFilterQuery $query): void
    {
        \assert($condition instanceof LoggedFromCondition);

        $query->addDateBound('loggedAt', 'gte', $condition->getLoggedFrom());
    }
}
