<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch\Query;

/**
 * Builds a search body that finds documents by complete saved values.
 *
 * The default index mapping saves the object ID as analyzed text. A query on
 * such a field compares words: "15" also finds "15-b", and a UUID finds nothing.
 * The body has two checks for each value:
 *  - a phrase query on the indexed field, which keeps the search fast;
 *  - a term query on a runtime keyword field that reads the saved value from
 *    the document source, which makes the result exact.
 * The body works on existing indexes. A reindex is not necessary.
 *
 * The exact check runs only on the documents that the phrase query finds. A
 * value with no letter and no digit (for example "---" or an empty string) has
 * no words, so it finds nothing. This is intended: the exact check alone would
 * read all documents of the index. A caller that must find such a value accepts
 * that cost with $findValuesWithNoWords.
 *
 * A server can reject queries on runtime fields or their script, for example
 * with "search.allow_expensive_queries: false". ElasticsearchService then runs
 * the search again with the phrase queries alone (removeExactChecks()), so a
 * read does not fail there. That result is not exact for values that have the
 * same words.
 *
 * @internal
 */
final class ElasticsearchExactMatchQuery
{
    public const RUNTIME_FIELD_PREFIX = 'loggastic_exact_';

    /**
     * The error texts of Elasticsearch 8 and 9 for a server that does not permit the exact check.
     */
    private const REJECTION_REASONS = [
        // search.allow_expensive_queries: false
        'queries cannot be executed against runtime fields',
        // script.allowed_types does not include "inline"
        'cannot execute [inline] scripts',
        // script.allowed_contexts does not include the context of runtime keyword fields
        'cannot execute scripts using [keyword_field] context',
    ];

    /**
     * The script text is the same for all fields and values, so Elasticsearch
     * compiles it one time. The field path is a script parameter.
     */
    private const SOURCE_VALUE_SCRIPT = 'def v = params._source; for (def k : params.path) { if (v instanceof Map) { v = v[k]; } else { v = null; break; } } if (v instanceof String || v instanceof Integer || v instanceof Long) { emit(v.toString()); }';

    /**
     * @param array<string, mixed> $values                the complete values by field path, for example ['objectId' => '15-b'] or ['user.username' => 'ana']
     * @param bool                 $findValuesWithNoWords true: a value with no letter and no digit gets the exact check alone, which reads all documents that the other conditions find
     *
     * @return array{runtime_mappings: array<string, array<string, mixed>>, query: array{bool: array{filter: array<int, array<string, mixed>>}}}
     */
    public static function createBody(array $values, bool $findValuesWithNoWords = false): array
    {
        $runtimeMappings = [];
        $filters = [];

        foreach (self::toStrings($values) as $field => $value) {
            $runtimeField = self::RUNTIME_FIELD_PREFIX.count($runtimeMappings);

            $runtimeMappings[$runtimeField] = [
                'type' => 'keyword',
                'script' => [
                    'source' => self::SOURCE_VALUE_SCRIPT,
                    'params' => ['path' => explode('.', $field)],
                ],
            ];

            if (!$findValuesWithNoWords || self::hasWords($value)) {
                $filters[] = self::createPhraseQuery($field, $value);
            }

            $filters[] = ['term' => [$runtimeField => $value]];
        }

        return [
            'runtime_mappings' => $runtimeMappings,
            'query' => ['bool' => ['filter' => $filters]],
        ];
    }

    /**
     * Tells if a search body has exact checks of this class.
     *
     * @param array<string, mixed> $body
     */
    public static function hasExactChecks(array $body): bool
    {
        foreach (array_keys(self::getRuntimeMappings($body)) as $field) {
            if (self::isRuntimeField($field)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the search body with no exact checks: no runtime field of this
     * class and no term query on such a field. All other parts stay, also the
     * phrase query of each value. That body has no script. It compares the
     * words of each value in their sequence: "15" also finds "15-b", and "abc"
     * also finds "ABC".
     *
     * A value that has only the exact check gets its phrase query here. Without
     * a check, the search would find the documents with all values.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    public static function removeExactChecks(array $body): array
    {
        $allRuntimeMappings = self::getRuntimeMappings($body);
        $runtimeMappings = array_filter(
            $allRuntimeMappings,
            static fn (int|string $field): bool => !self::isRuntimeField($field),
            \ARRAY_FILTER_USE_KEY
        );

        if ([] === $runtimeMappings) {
            unset($body['runtime_mappings']);
        } else {
            $body['runtime_mappings'] = $runtimeMappings;
        }

        if (\is_array($body['query']['bool']['filter'] ?? null)) {
            $filters = [];
            foreach ($body['query']['bool']['filter'] as $filter) {
                if (self::isExactCheck($filter)) {
                    $runtimeField = array_key_first($filter['term']);
                    $path = $allRuntimeMappings[$runtimeField]['script']['params']['path'];
                    $filter = self::createPhraseQuery(implode('.', $path), $filter['term'][$runtimeField]);

                    if (\in_array($filter, $filters, true)) {
                        continue;
                    }
                }

                $filters[] = $filter;
            }

            $body['query']['bool']['filter'] = $filters;
        }

        return $body;
    }

    /**
     * Tells if the error comes from a server that does not permit the exact checks.
     */
    public static function isRejectedByServer(\Throwable $exception): bool
    {
        foreach (self::REJECTION_REASONS as $reason) {
            if (str_contains($exception->getMessage(), $reason)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<int|string, mixed>
     */
    private static function getRuntimeMappings(array $body): array
    {
        $runtimeMappings = $body['runtime_mappings'] ?? [];

        return \is_array($runtimeMappings) ? $runtimeMappings : [];
    }

    private static function isRuntimeField(int|string $field): bool
    {
        return str_starts_with((string) $field, self::RUNTIME_FIELD_PREFIX);
    }

    private static function isExactCheck(mixed $filter): bool
    {
        if (!\is_array($filter) || !\is_array($filter['term'] ?? null) || 1 !== \count($filter['term'])) {
            return false;
        }

        return self::isRuntimeField(array_key_first($filter['term']));
    }

    /**
     * Tells if the text analysis of Elasticsearch finds a word in the value.
     * Other number signs, for example "²" and "½", are not words.
     */
    private static function hasWords(string $value): bool
    {
        return 1 === preg_match('/[\p{L}\p{Nd}\p{Nl}]/u', $value);
    }

    /**
     * @return array{multi_match: array<string, mixed>}
     */
    private static function createPhraseQuery(string $field, string $value): array
    {
        // "lenient" stops an error when the field is a number, a date or a boolean
        return ['multi_match' => [
            'query' => $value,
            'fields' => [$field],
            'type' => 'phrase',
            'lenient' => true,
        ]];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, string>
     */
    private static function toStrings(array $values): array
    {
        if ([] === $values) {
            throw new \InvalidArgumentException('At least one value is necessary for an exact match query.');
        }

        $strings = [];
        foreach ($values as $field => $value) {
            $strings[(string) $field] = self::toString((string) $field, $value);
        }

        return $strings;
    }

    private static function toString(string $field, mixed $value): string
    {
        if (null === $value || is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        throw new \InvalidArgumentException(sprintf('The value of "%s" must be a scalar or a Stringable object, "%s" given.', $field, get_debug_type($value)));
    }
}
