<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Bridge\Elasticsearch\Query;

use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery
 */
final class ElasticsearchExactMatchQueryTest extends TestCase
{
    public function testOneValueGetsAnIndexedCheckAndAnExactCheck(): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b']);

        self::assertSame(['runtime_mappings', 'query'], array_keys($body));
        self::assertSame(['loggastic_exact_0'], array_keys($body['runtime_mappings']));
        self::assertSame('keyword', $body['runtime_mappings']['loggastic_exact_0']['type']);
        self::assertSame(['path' => ['objectId']], $body['runtime_mappings']['loggastic_exact_0']['script']['params']);
        self::assertSame([
            'bool' => [
                'filter' => [
                    ['multi_match' => [
                        'query' => '15-b',
                        'fields' => ['objectId'],
                        'type' => 'phrase',
                        'lenient' => true,
                    ]],
                    ['term' => ['loggastic_exact_0' => '15-b']],
                ],
            ],
        ], $body['query']);
    }

    /**
     * @dataProvider provideValuesWithTheSameString
     */
    public function testAValueIsComparedAsItsString(mixed $value, string $expected): void
    {
        $filters = ElasticsearchExactMatchQuery::createBody(['objectId' => $value])['query']['bool']['filter'];

        self::assertSame($expected, $filters[0]['multi_match']['query']);
        self::assertSame($expected, $filters[1]['term']['loggastic_exact_0']);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideValuesWithTheSameString(): iterable
    {
        yield 'string' => ['15', '15'];
        yield 'integer' => [15, '15'];
        yield 'UUID string' => ['550e8400-e29b-41d4-a716-446655440000', '550e8400-e29b-41d4-a716-446655440000'];
        yield 'object with a string form' => [
            new class implements \Stringable {
                public function __toString(): string
                {
                    return '0196f3b2-7c3a-7e11-9d7e-2f1f6c1b8a55';
                }
            },
            '0196f3b2-7c3a-7e11-9d7e-2f1f6c1b8a55',
        ];
        yield 'null' => [null, ''];
    }

    /**
     * A value with no words must find nothing. An option that keeps all
     * documents for such a value lets the exact check read the complete index,
     * and the search with no exact checks would return all documents.
     */
    public function testAValueWithNoWordsDoesNotReadAllDocuments(): void
    {
        foreach (['', '---'] as $value) {
            $phraseQuery = ElasticsearchExactMatchQuery::createBody(['objectId' => $value])['query']['bool']['filter'][0]['multi_match'];

            self::assertSame(['query', 'fields', 'type', 'lenient'], array_keys($phraseQuery));
        }
    }

    public function testRequiredExactChecksHaveTheirOwnRuntimeFields(): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b', 'user.username' => 'ana'], exactCheckRequired: true);

        self::assertSame(['loggastic_required_0', 'loggastic_required_1'], array_keys($body['runtime_mappings']));
        self::assertSame(
            ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b'])['runtime_mappings']['loggastic_exact_0'],
            $body['runtime_mappings']['loggastic_required_0']
        );
        self::assertSame(['term' => ['loggastic_required_0' => '15-b']], $body['query']['bool']['filter'][1]);
        self::assertSame(['term' => ['loggastic_required_1' => 'ana']], $body['query']['bool']['filter'][3]);
    }

    /**
     * Elasticsearch decides if a value has words. For a value with no words,
     * the phrase query then keeps all documents, and the exact check finds the
     * value. This is safe only because a required exact check is never removed.
     *
     * @dataProvider provideValuesWithAndWithoutWords
     */
    public function testARequiredExactCheckAlsoFindsAValueWithNoWords(string $value): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => $value], exactCheckRequired: true);

        self::assertSame([
            ['multi_match' => ['query' => $value, 'fields' => ['objectId'], 'type' => 'phrase', 'lenient' => true, 'zero_terms_query' => 'all']],
            ['term' => ['loggastic_required_0' => $value]],
        ], $body['query']['bool']['filter']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideValuesWithAndWithoutWords(): iterable
    {
        yield 'empty string' => [''];
        yield 'hyphens' => ['---'];
        yield 'number sign that is not a digit' => ['²'];
        yield 'value with words' => ['15-b'];
    }

    /**
     * ElasticsearchService must not run a search with required exact checks
     * again with no exact checks: the phrase queries alone would return the
     * documents with all values for a value with no words.
     */
    public function testABodyWithRequiredExactChecksHasNoOptionalExactChecks(): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => '---', 'action' => 'Edited'], exactCheckRequired: true);

        self::assertFalse(ElasticsearchExactMatchQuery::hasOptionalExactChecks($body));
        self::assertSame($body, ElasticsearchExactMatchQuery::removeOptionalExactChecks($body));
    }

    public function testAFieldInsideAnObjectGetsAPathForEachLevel(): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['user.username' => 'ana']);

        self::assertSame(['path' => ['user', 'username']], $body['runtime_mappings']['loggastic_exact_0']['script']['params']);
        self::assertSame(['user.username'], $body['query']['bool']['filter'][0]['multi_match']['fields']);
    }

    public function testEachValueGetsItsOwnRuntimeField(): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => 15, 'action' => 'Edited']);

        self::assertSame(['loggastic_exact_0', 'loggastic_exact_1'], array_keys($body['runtime_mappings']));
        self::assertSame(['path' => ['objectId']], $body['runtime_mappings']['loggastic_exact_0']['script']['params']);
        self::assertSame(['path' => ['action']], $body['runtime_mappings']['loggastic_exact_1']['script']['params']);

        $filters = $body['query']['bool']['filter'];

        self::assertCount(4, $filters);
        self::assertSame(['objectId'], $filters[0]['multi_match']['fields']);
        self::assertSame(['term' => ['loggastic_exact_0' => '15']], $filters[1]);
        self::assertSame(['action'], $filters[2]['multi_match']['fields']);
        self::assertSame(['term' => ['loggastic_exact_1' => 'Edited']], $filters[3]);
    }

    /**
     * Elasticsearch compiles a script one time for each different script text,
     * and it limits the number of compilations. A value in the script text
     * would cause one compilation for each object ID.
     */
    public function testTheScriptTextDoesNotChangeWithTheFieldOrTheValue(): void
    {
        $first = ElasticsearchExactMatchQuery::createBody(['objectId' => '15']);
        $second = ElasticsearchExactMatchQuery::createBody(['action' => 'Edited', 'user.username' => 'ana']);

        $scriptText = $first['runtime_mappings']['loggastic_exact_0']['script']['source'];

        self::assertSame($scriptText, $second['runtime_mappings']['loggastic_exact_0']['script']['source']);
        self::assertSame($scriptText, $second['runtime_mappings']['loggastic_exact_1']['script']['source']);
        self::assertStringNotContainsString('15', $scriptText);
        self::assertStringNotContainsString('objectId', $scriptText);
    }

    public function testABodyOfThisClassHasOptionalExactChecksByDefault(): void
    {
        self::assertTrue(ElasticsearchExactMatchQuery::hasOptionalExactChecks(ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b'])));
        self::assertTrue(ElasticsearchExactMatchQuery::hasOptionalExactChecks(['sort' => []] + ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b'])));
    }

    /**
     * @dataProvider provideBodiesWithNoOptionalExactChecks
     *
     * @param array<string, mixed> $body
     */
    public function testOtherBodiesHaveNoOptionalExactChecks(array $body): void
    {
        self::assertFalse(ElasticsearchExactMatchQuery::hasOptionalExactChecks($body));
        self::assertSame($body, ElasticsearchExactMatchQuery::removeOptionalExactChecks($body));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideBodiesWithNoOptionalExactChecks(): iterable
    {
        yield 'empty body' => [[]];
        yield 'sort only' => [['sort' => ['loggedAt' => 'desc']]];
        yield 'term query on an indexed field' => [['query' => ['term' => ['id' => 'abc']]]];
        yield 'runtime field of the application' => [[
            'runtime_mappings' => ['day_of_week' => ['type' => 'keyword', 'script' => ['source' => 'emit("monday")']]],
            'query' => ['bool' => ['filter' => [['term' => ['day_of_week' => 'monday']]]]],
        ]];
    }

    public function testRemoveOptionalExactChecksKeepsThePhraseQueriesAndRemovesTheScript(): void
    {
        $body = ['sort' => ['loggedAt' => 'desc']] + ElasticsearchExactMatchQuery::createBody(['objectId' => 15, 'user.username' => 'ana']);

        self::assertSame([
            'sort' => ['loggedAt' => 'desc'],
            'query' => [
                'bool' => [
                    'filter' => [
                        ['multi_match' => ['query' => '15', 'fields' => ['objectId'], 'type' => 'phrase', 'lenient' => true]],
                        ['multi_match' => ['query' => 'ana', 'fields' => ['user.username'], 'type' => 'phrase', 'lenient' => true]],
                    ],
                ],
            ],
        ], ElasticsearchExactMatchQuery::removeOptionalExactChecks($body));
    }

    public function testRemoveOptionalExactChecksKeepsThePartsOfTheApplication(): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b']);
        $body['runtime_mappings']['day_of_week'] = ['type' => 'keyword', 'script' => ['source' => 'emit("monday")']];
        $body['query']['bool']['filter'][] = ['term' => ['day_of_week' => 'monday']];
        $body['query']['bool']['filter'][] = ['range' => ['loggedAt' => ['gte' => '2026-07-03T00:00:00+00:00']]];

        self::assertSame([
            'runtime_mappings' => ['day_of_week' => ['type' => 'keyword', 'script' => ['source' => 'emit("monday")']]],
            'query' => [
                'bool' => [
                    'filter' => [
                        ['multi_match' => ['query' => '15-b', 'fields' => ['objectId'], 'type' => 'phrase', 'lenient' => true]],
                        ['term' => ['day_of_week' => 'monday']],
                        ['range' => ['loggedAt' => ['gte' => '2026-07-03T00:00:00+00:00']]],
                    ],
                ],
            ],
        ], ElasticsearchExactMatchQuery::removeOptionalExactChecks($body));
    }

    /**
     * @dataProvider provideErrorsOfAServerThatDoesNotPermitTheExactChecks
     */
    public function testAnErrorOfAServerThatDoesNotPermitTheExactChecksIsRecognized(string $error): void
    {
        self::assertTrue(ElasticsearchExactMatchQuery::isRejectedByServer(new \RuntimeException($error)));
    }

    /**
     * The error texts of Elasticsearch 8.17 and 9.0.
     *
     * @return iterable<string, array{string}>
     */
    public static function provideErrorsOfAServerThatDoesNotPermitTheExactChecks(): iterable
    {
        yield 'search.allow_expensive_queries: false' => ['400 Bad Request: {"error":{"root_cause":[{"type":"exception","reason":"queries cannot be executed against runtime fields while [search.allow_expensive_queries] is set to [false]."}],"type":"search_phase_execution_exception","reason":"all shards failed"},"status":400}'];
        yield 'script.allowed_types: none' => ['400 Bad Request: {"error":{"root_cause":[{"type":"illegal_argument_exception","reason":"cannot execute [inline] scripts"}],"type":"search_phase_execution_exception","reason":"all shards failed"},"status":400}'];
        yield 'script.allowed_contexts: score' => ['400 Bad Request: {"error":{"root_cause":[{"type":"illegal_argument_exception","reason":"cannot execute scripts using [keyword_field] context"}],"type":"search_phase_execution_exception","reason":"all shards failed"},"status":400}'];
    }

    public function testOtherErrorsAreNotRecognizedAsARejectedExactCheck(): void
    {
        self::assertFalse(ElasticsearchExactMatchQuery::isRejectedByServer(new \RuntimeException('404 Not Found: {"error":{"root_cause":[{"type":"index_not_found_exception","reason":"no such index [product_activity_log]"}]},"status":404}')));
        self::assertFalse(ElasticsearchExactMatchQuery::isRejectedByServer(new \RuntimeException('400 Bad Request: {"error":{"root_cause":[{"type":"parsing_exception","reason":"[multi_match] malformed query"}]},"status":400}')));
    }

    /**
     * A map has one value for each field. The list form is for callers that
     * can have two values for one field: a document must have each of them.
     */
    public function testTheListFormKeepsTwoValuesOfOneField(): void
    {
        $body = ElasticsearchExactMatchQuery::createBodyForPairs([['user.tenant', 'acme'], ['user.tenant', 'other']], exactCheckRequired: true);

        self::assertSame(['loggastic_required_0', 'loggastic_required_1'], array_keys($body['runtime_mappings']));
        self::assertSame(['path' => ['user', 'tenant']], $body['runtime_mappings']['loggastic_required_1']['script']['params']);
        self::assertSame(['term' => ['loggastic_required_0' => 'acme']], $body['query']['bool']['filter'][1]);
        self::assertSame(['term' => ['loggastic_required_1' => 'other']], $body['query']['bool']['filter'][3]);
    }

    public function testTheListFormGivesTheSameBodyAsTheMapForm(): void
    {
        self::assertSame(
            ElasticsearchExactMatchQuery::createBody(['objectId' => 15, 'user.username' => 'ana']),
            ElasticsearchExactMatchQuery::createBodyForPairs([['objectId', 15], ['user.username', 'ana']])
        );
    }

    public function testAnEmptyListIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ElasticsearchExactMatchQuery::createBodyForPairs([]);
    }

    public function testNoValuesAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ElasticsearchExactMatchQuery::createBody([]);
    }

    public function testAValueWithoutAStringFormIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The value of "objectId" must be a scalar or a Stringable object, "array" given.');

        ElasticsearchExactMatchQuery::createBody(['objectId' => ['15']]);
    }
}
