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
 * read all documents of the index.
 *
 * A server can reject queries on runtime fields or their script, for example
 * with "search.allow_expensive_queries: false". The body has one of two kinds
 * of exact checks, which tell what happens on such a server:
 *  - optional (the default): ElasticsearchService runs the search again with
 *    the phrase queries alone (removeOptionalExactChecks()), so a read does not
 *    fail there. That result is not exact for values that have the same words.
 *  - required: the search fails. A caller that must not return more documents
 *    than asked uses this kind. Because the exact check always runs, the phrase
 *    query can keep all documents for a value with no words, so such a value
 *    is also found. Elasticsearch decides if a value has words.
 *
 * @internal
 */
final class ElasticsearchExactMatchQuery
{
    /**
     * The prefix of the runtime fields of the optional exact checks.
     */
    public const RUNTIME_FIELD_PREFIX = 'loggastic_exact_';

    /**
     * The prefix of the runtime fields of the required exact checks.
     */
    public const REQUIRED_RUNTIME_FIELD_PREFIX = 'loggastic_required_';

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
     * @param array<string, mixed> $values             the complete values by field path, for example ['objectId' => '15-b'] or ['user.username' => 'ana']
     * @param bool                 $exactCheckRequired true: the search fails on a server that does not permit the exact check, and it also finds a value with no letter and no digit. For such a value, the exact check reads all documents that the other conditions find
     *
     * @return array{runtime_mappings: array<string, array<string, mixed>>, query: array{bool: array{filter: array<int, array<string, mixed>>}}}
     */
    public static function createBody(array $values, bool $exactCheckRequired = false): array
    {
        $pairs = [];
        foreach ($values as $field => $value) {
            $pairs[] = [(string) $field, $value];
        }

        return self::createBodyForPairs($pairs, $exactCheckRequired);
    }

    /**
     * As createBody(), for a list of field path and value. One field path can be
     * in the list more than one time. A document must then have each of the
     * values, so two different values of one field find nothing.
     *
     * @param array<int, array{string, mixed}> $pairs              field path and complete value, for example [['user.tenant', 'acme'], ['action', 'Edited']]
     * @param bool                             $exactCheckRequired see createBody()
     *
     * @return array{runtime_mappings: array<string, array<string, mixed>>, query: array{bool: array{filter: array<int, array<string, mixed>>}}}
     */
    public static function createBodyForPairs(array $pairs, bool $exactCheckRequired = false): array
    {
        if ([] === $pairs) {
            throw new \InvalidArgumentException('At least one value is necessary for an exact match query.');
        }

        $runtimeFieldPrefix = $exactCheckRequired ? self::REQUIRED_RUNTIME_FIELD_PREFIX : self::RUNTIME_FIELD_PREFIX;
        $runtimeMappings = [];
        $filters = [];

        foreach ($pairs as [$field, $value]) {
            $value = self::toString($field, $value);
            $runtimeField = $runtimeFieldPrefix.count($runtimeMappings);

            $runtimeMappings[$runtimeField] = [
                'type' => 'keyword',
                'script' => [
                    'source' => self::SOURCE_VALUE_SCRIPT,
                    'params' => ['path' => explode('.', $field)],
                ],
            ];

            $filters[] = self::createPhraseQuery($field, $value, $exactCheckRequired);
            $filters[] = ['term' => [$runtimeField => $value]];
        }

        return [
            'runtime_mappings' => $runtimeMappings,
            'query' => ['bool' => ['filter' => $filters]],
        ];
    }

    /**
     * Tells if a search body has optional exact checks of this class. A body
     * with required exact checks has none.
     *
     * @param array<string, mixed> $body
     */
    public static function hasOptionalExactChecks(array $body): bool
    {
        foreach (array_keys(self::getRuntimeMappings($body)) as $field) {
            if (self::isOptionalRuntimeField($field)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the search body with no optional exact checks: no runtime field
     * of such a check and no term query on such a field. All other parts stay,
     * also the phrase query of each value. That body has no script. It compares
     * the words of each value in their sequence: "15" also finds "15-b", and
     * "abc" also finds "ABC".
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    public static function removeOptionalExactChecks(array $body): array
    {
        $runtimeMappings = array_filter(
            self::getRuntimeMappings($body),
            static fn (int|string $field): bool => !self::isOptionalRuntimeField($field),
            \ARRAY_FILTER_USE_KEY
        );

        if ([] === $runtimeMappings) {
            unset($body['runtime_mappings']);
        } else {
            $body['runtime_mappings'] = $runtimeMappings;
        }

        if (\is_array($body['query']['bool']['filter'] ?? null)) {
            $body['query']['bool']['filter'] = array_values(array_filter(
                $body['query']['bool']['filter'],
                static fn (mixed $filter): bool => !self::isOptionalExactCheck($filter)
            ));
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

    private static function isOptionalRuntimeField(int|string $field): bool
    {
        return str_starts_with((string) $field, self::RUNTIME_FIELD_PREFIX);
    }

    private static function isOptionalExactCheck(mixed $filter): bool
    {
        if (!\is_array($filter) || !\is_array($filter['term'] ?? null) || 1 !== \count($filter['term'])) {
            return false;
        }

        return self::isOptionalRuntimeField(array_key_first($filter['term']));
    }

    /**
     * @param bool $keepValuesWithNoWords true: a value in which the text analysis of Elasticsearch finds no word keeps all documents, and not none. Only safe together with an exact check that always runs
     *
     * @return array{multi_match: array<string, mixed>}
     */
    private static function createPhraseQuery(string $field, string $value, bool $keepValuesWithNoWords): array
    {
        // "lenient" stops an error when the field is a number, a date or a boolean
        $phraseQuery = [
            'query' => $value,
            'fields' => [$field],
            'type' => 'phrase',
            'lenient' => true,
        ];

        if ($keepValuesWithNoWords) {
            $phraseQuery['zero_terms_query'] = 'all';
        }

        return ['multi_match' => $phraseQuery];
    }

    private static function toString(string $field, mixed $value): string
    {
        if (null === $value || is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        throw new \InvalidArgumentException(sprintf('The value of "%s" must be a scalar or a Stringable object, "%s" given.', $field, get_debug_type($value)));
    }
}
