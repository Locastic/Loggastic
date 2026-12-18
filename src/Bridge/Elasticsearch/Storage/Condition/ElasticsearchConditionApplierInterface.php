<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;

/**
 * Applies one class of filter condition in the Elasticsearch storage. The
 * storage calls it only for a condition of that class.
 *
 * @internal
 */
interface ElasticsearchConditionApplierInterface
{
    public function apply(ActivityLogConditionInterface $condition, ElasticsearchFilterQuery $query): void;
}
