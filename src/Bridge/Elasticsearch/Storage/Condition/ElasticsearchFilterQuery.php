<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition;

use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;

/**
 * The part of the search body that a condition can change. A condition can
 * only add a check that each log must pass. It cannot write to another part of
 * the body, for example a "should" clause or the runtime fields of another
 * condition.
 *
 * The body is built one time from all checks. ElasticsearchExactMatchQuery
 * gives a number to the runtime field of each exact check, so two bodies cannot
 * be merged: their runtime fields have the same names.
 *
 * @internal
 */
final class ElasticsearchFilterQuery
{
    /**
     * @var array<int, array{string, string}> field path and complete value
     */
    private array $exactMatches = [];

    /**
     * @var array<int, array{field: string, bounds: array<string, string>}>
     */
    private array $dateRanges = [];

    /**
     * The saved value of the field must be the complete given value.
     *
     * The exact check is required: on a server that does not permit it, the
     * search fails and does not return more logs than asked. The check also
     * finds a value with no letter and no digit, for example the username
     * "---", as the other storages do. This needs a field that the index maps
     * as text, which is the default. In a field with another mapping, for
     * example a number, such a value finds nothing.
     *
     * @param string $fieldPath for example "action" or "user.username"
     */
    public function addExactMatch(string $fieldPath, string $value): void
    {
        $this->exactMatches[] = [$fieldPath, $value];
    }

    /**
     * The date of the field must be on the given side of the bound.
     *
     * @param string $operator "gte" (this time or later) or "lt" (earlier than this time)
     */
    public function addDateBound(string $field, string $operator, \DateTimeImmutable $date): void
    {
        if (!\in_array($operator, ['gte', 'lt'], true)) {
            throw new \InvalidArgumentException(sprintf('The operator of a date bound must be "gte" or "lt", "%s" given.', $operator));
        }

        // saved timestamps have a precision of one second, so the bound has the same precision
        $bound = $date->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);

        // two bounds of one field are one range clause, if they have different operators
        foreach ($this->dateRanges as $index => $range) {
            if ($range['field'] === $field && !isset($range['bounds'][$operator])) {
                $this->dateRanges[$index]['bounds'][$operator] = $bound;

                return;
            }
        }

        $this->dateRanges[] = ['field' => $field, 'bounds' => [$operator => $bound]];
    }

    /**
     * @return array<string, mixed> search body without sort; an empty array when no condition added a check
     */
    public function getBody(): array
    {
        $body = [] === $this->exactMatches ? [] : ElasticsearchExactMatchQuery::createBodyForPairs($this->exactMatches, exactCheckRequired: true);

        foreach ($this->dateRanges as $range) {
            $body['query']['bool']['filter'][] = ['range' => [$range['field'] => $range['bounds'] + ['format' => 'strict_date_optional_time']]];
        }

        return $body;
    }
}
