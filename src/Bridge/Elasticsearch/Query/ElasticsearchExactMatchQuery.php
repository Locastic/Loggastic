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
 * with "search.allow_expensive_queries: false". search() then uses the phrase
 * query alone, so a read does not fail there. That result is not exact for
 * values that have the same words.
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
     * Runs a search with the exact body. If the server does not permit the
     * exact check, runs the search again with the indexed checks alone.
     * All other errors go to the caller.
     *
     * @template T
     *
     * @param array<string, mixed>              $values the complete values by field path, for example ['objectId' => '15-b']
     * @param callable(array<string, mixed>): T $search receives the search body, returns the result of the search
     *
     * @return T
     */
    public static function search(array $values, callable $search): mixed
    {
        try {
            return $search(self::createBody($values));
        } catch (\Exception $exception) {
            if (!self::isRejectedExactCheck($exception)) {
                throw $exception;
            }
        }

        return $search(self::createIndexedBody($values));
    }

    private static function isRejectedExactCheck(\Exception $exception): bool
    {
        foreach (self::REJECTION_REASONS as $reason) {
            if (str_contains($exception->getMessage(), $reason)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $values the complete values by field path, for example ['objectId' => '15-b'] or ['user.username' => 'ana']
     *
     * @return array{runtime_mappings: array<string, array<string, mixed>>, query: array{bool: array{filter: array<int, array<string, mixed>>}}}
     */
    public static function createBody(array $values): array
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

            $filters[] = self::createPhraseQuery($field, $value);
            $filters[] = ['term' => [$runtimeField => $value]];
        }

        return [
            'runtime_mappings' => $runtimeMappings,
            'query' => ['bool' => ['filter' => $filters]],
        ];
    }

    /**
     * The body with the indexed checks alone. It has no runtime field and no
     * script. It compares the words of each value in their sequence: "15" also
     * finds "15-b", and "abc" also finds "ABC".
     *
     * @param array<string, mixed> $values the complete values by field path
     *
     * @return array{query: array{bool: array{filter: array<int, array<string, mixed>>}}}
     */
    public static function createIndexedBody(array $values): array
    {
        $filters = [];

        foreach (self::toStrings($values) as $field => $value) {
            $filters[] = self::createPhraseQuery($field, $value);
        }

        return ['query' => ['bool' => ['filter' => $filters]]];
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
