<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage;

use Locastic\Loggastic\Filter\ActivityLogFilter;

/**
 * Builds the Elasticsearch search body for an activity log filter.
 *
 * The default index mapping saves the object ID, the action and the user fields
 * as analyzed text, so an indexed query finds words, not complete values: the
 * ID "15" also finds "15-b". Each text condition thus has two checks. The
 * indexed check narrows the result quickly. A runtime field then compares the
 * complete saved value, so the result is exact with every index mapping and
 * for logs that are already saved.
 *
 * @internal
 */
final class ElasticsearchActivityLogFilterQueryBuilder
{
    // Reads the value at params.path from the saved document. Only strings and integers have a value to compare.
    private const EXACT_VALUE_SCRIPT = 'def v = params._source; for (def k : params.path) { if (v instanceof Map) { v = v[k]; } else { v = null; break; } } if (v instanceof String || v instanceof Integer || v instanceof Long) { emit(v.toString()); }';

    private const RUNTIME_FIELD_PREFIX = 'loggastic_filter_';

    /**
     * @return array<string, mixed> search body without sort; an empty array when the filter has no conditions
     */
    public static function build(ActivityLogFilter $filter): array
    {
        $runtimeMappings = [];
        $conditions = [];

        if (null !== $filter->getObjectId()) {
            self::addExactCondition($runtimeMappings, $conditions, 'object_id', ['objectId'], $filter->getObjectId());
        }

        if (null !== $filter->getAction()) {
            self::addExactCondition($runtimeMappings, $conditions, 'action', ['action'], $filter->getAction());
        }

        $userCondition = 0;
        foreach ($filter->getUser() as $field => $value) {
            self::addExactCondition($runtimeMappings, $conditions, 'user_'.$userCondition++, ['user', $field], $value);
        }

        $range = [];
        if (null !== $filter->getLoggedFrom()) {
            $range['gte'] = self::formatDate($filter->getLoggedFrom());
        }
        if (null !== $filter->getLoggedBefore()) {
            $range['lt'] = self::formatDate($filter->getLoggedBefore());
        }
        if ([] !== $range) {
            $conditions[] = ['range' => ['loggedAt' => $range + ['format' => 'strict_date_optional_time']]];
        }

        if ([] === $conditions) {
            return [];
        }

        $body = [];
        if ([] !== $runtimeMappings) {
            $body['runtime_mappings'] = $runtimeMappings;
        }
        $body['query'] = ['bool' => ['filter' => $conditions]];

        return $body;
    }

    /**
     * @param array<string, mixed>     $runtimeMappings
     * @param array<int, mixed>        $conditions
     * @param non-empty-array<string>  $path            path of the field in the saved document
     */
    private static function addExactCondition(array &$runtimeMappings, array &$conditions, string $name, array $path, string $value): void
    {
        $runtimeField = self::RUNTIME_FIELD_PREFIX.$name;

        $runtimeMappings[$runtimeField] = [
            'type' => 'keyword',
            'script' => ['source' => self::EXACT_VALUE_SCRIPT, 'params' => ['path' => $path]],
        ];

        // The analyzer of a text field removes a value that has no letter and no digit. The indexed check would
        // then find nothing, so only the exact check applies to such a value.
        if (1 === preg_match('/[\p{L}\p{N}]/u', $value)) {
            $conditions[] = ['multi_match' => [
                'query' => $value,
                'fields' => [implode('.', $path)],
                'type' => 'phrase',
                // a value that the type of the field cannot hold matches nothing, instead of an error
                'lenient' => true,
            ]];
        }

        $conditions[] = ['term' => [$runtimeField => $value]];
    }

    /**
     * Saved timestamps have a precision of one second, so the bound has the same precision.
     */
    private static function formatDate(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
    }
}
