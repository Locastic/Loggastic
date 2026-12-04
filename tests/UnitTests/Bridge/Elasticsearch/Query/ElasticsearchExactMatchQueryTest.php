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
     * documents for such a value lets the exact check read the complete index.
     */
    public function testAValueWithNoWordsDoesNotReadAllDocuments(): void
    {
        foreach (['', '---'] as $value) {
            $phraseQuery = ElasticsearchExactMatchQuery::createBody(['objectId' => $value])['query']['bool']['filter'][0]['multi_match'];

            self::assertSame(['query', 'fields', 'type', 'lenient'], array_keys($phraseQuery));
        }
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

    public function testTheIndexedBodyHasNoRuntimeFieldAndNoScript(): void
    {
        $body = ElasticsearchExactMatchQuery::createIndexedBody(['objectId' => 15, 'user.username' => 'ana']);

        self::assertSame([
            'query' => [
                'bool' => [
                    'filter' => [
                        ['multi_match' => ['query' => '15', 'fields' => ['objectId'], 'type' => 'phrase', 'lenient' => true]],
                        ['multi_match' => ['query' => 'ana', 'fields' => ['user.username'], 'type' => 'phrase', 'lenient' => true]],
                    ],
                ],
            ],
        ], $body);
    }

    public function testSearchUsesTheExactBody(): void
    {
        $bodies = [];

        $result = ElasticsearchExactMatchQuery::search(['objectId' => '15-b'], static function (array $body) use (&$bodies): string {
            $bodies[] = $body;

            return 'result';
        });

        self::assertSame('result', $result);
        self::assertSame([ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b'])], $bodies);
    }

    /**
     * @dataProvider provideErrorsOfAServerThatDoesNotPermitTheExactCheck
     */
    public function testSearchUsesTheIndexedBodyWhenTheServerDoesNotPermitTheExactCheck(string $error): void
    {
        $bodies = [];

        $result = ElasticsearchExactMatchQuery::search(['objectId' => '15-b'], static function (array $body) use (&$bodies, $error): string {
            $bodies[] = $body;

            if (isset($body['runtime_mappings'])) {
                throw new \RuntimeException($error);
            }

            return 'result';
        });

        self::assertSame('result', $result);
        self::assertSame([
            ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b']),
            ElasticsearchExactMatchQuery::createIndexedBody(['objectId' => '15-b']),
        ], $bodies);
    }

    /**
     * The error texts of Elasticsearch 8.17 and 9.0.
     *
     * @return iterable<string, array{string}>
     */
    public static function provideErrorsOfAServerThatDoesNotPermitTheExactCheck(): iterable
    {
        yield 'search.allow_expensive_queries: false' => ['400 Bad Request: {"error":{"root_cause":[{"type":"exception","reason":"queries cannot be executed against runtime fields while [search.allow_expensive_queries] is set to [false]."}],"type":"search_phase_execution_exception","reason":"all shards failed"},"status":400}'];
        yield 'script.allowed_types: none' => ['400 Bad Request: {"error":{"root_cause":[{"type":"illegal_argument_exception","reason":"cannot execute [inline] scripts"}],"type":"search_phase_execution_exception","reason":"all shards failed"},"status":400}'];
        yield 'script.allowed_contexts: score' => ['400 Bad Request: {"error":{"root_cause":[{"type":"illegal_argument_exception","reason":"cannot execute scripts using [keyword_field] context"}],"type":"search_phase_execution_exception","reason":"all shards failed"},"status":400}'];
    }

    public function testSearchDoesNotHideOtherErrors(): void
    {
        $calls = 0;

        try {
            ElasticsearchExactMatchQuery::search(['objectId' => '15-b'], static function () use (&$calls): never {
                ++$calls;

                throw new \RuntimeException('404 Not Found: {"error":{"root_cause":[{"type":"index_not_found_exception","reason":"no such index [product_activity_log]"}]},"status":404}');
            });
            self::fail('The error of the search must go to the caller.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('index_not_found_exception', $exception->getMessage());
        }

        self::assertSame(1, $calls);
    }

    public function testAnErrorOfTheIndexedBodyGoesToTheCaller(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('second error');

        ElasticsearchExactMatchQuery::search(['objectId' => '15-b'], static function (array $body): never {
            throw new \RuntimeException(isset($body['runtime_mappings']) ? 'cannot execute [inline] scripts' : 'second error');
        });
    }

    public function testNoValuesAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ElasticsearchExactMatchQuery::createBody([]);
    }

    public function testNoValuesAreRejectedForTheIndexedBody(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ElasticsearchExactMatchQuery::createIndexedBody([]);
    }

    public function testAValueWithoutAStringFormIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The value of "objectId" must be a scalar or a Stringable object, "array" given.');

        ElasticsearchExactMatchQuery::createBody(['objectId' => ['15']]);
    }
}
