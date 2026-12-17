<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage;

use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Filter\ActivityLogFilter;

/**
 * Builds the Elasticsearch search body for an activity log filter.
 *
 * ElasticsearchExactMatchQuery compares the text conditions with the complete
 * saved values, so the result is exact with every index mapping and for logs
 * that are already saved. The exact checks are required: on a server that does
 * not permit them, the search fails and does not return more logs than asked.
 * The filter also finds a value with no letter and no digit, for example the
 * username "---", as the other storages do. This needs a field that the index
 * maps as text, which is the default. In a field with another mapping, for
 * example a number, such a value finds nothing.
 *
 * @internal
 */
final class ElasticsearchActivityLogFilterQueryBuilder
{
    /**
     * @return array<string, mixed> search body without sort; an empty array when the filter has no conditions
     */
    public static function build(ActivityLogFilter $filter): array
    {
        $values = [];
        if (null !== $filter->getObjectId()) {
            $values['objectId'] = $filter->getObjectId();
        }
        if (null !== $filter->getAction()) {
            $values['action'] = $filter->getAction();
        }
        foreach ($filter->getUser() as $field => $value) {
            $values['user.'.$field] = $value;
        }

        $body = [] === $values ? [] : ElasticsearchExactMatchQuery::createBody($values, exactCheckRequired: true);

        $range = [];
        if (null !== $filter->getLoggedFrom()) {
            $range['gte'] = self::formatDate($filter->getLoggedFrom());
        }
        if (null !== $filter->getLoggedBefore()) {
            $range['lt'] = self::formatDate($filter->getLoggedBefore());
        }
        if ([] !== $range) {
            $body['query']['bool']['filter'][] = ['range' => ['loggedAt' => $range + ['format' => 'strict_date_optional_time']]];
        }

        return $body;
    }

    /**
     * Saved timestamps have a precision of one second, so the bound has the same precision.
     */
    private static function formatDate(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
    }
}
