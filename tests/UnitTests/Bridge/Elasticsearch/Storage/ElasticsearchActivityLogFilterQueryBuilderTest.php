<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Bridge\Elasticsearch\Storage;

use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogFilterQueryBuilder;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogFilterQueryBuilder
 */
final class ElasticsearchActivityLogFilterQueryBuilderTest extends TestCase
{
    public function testAnEmptyFilterAddsNoQuery(): void
    {
        self::assertSame([], ElasticsearchActivityLogFilterQueryBuilder::build(new ActivityLogFilter()));
    }

    public function testAnExactConditionHasAnIndexedCheckAndARequiredExactCheck(): void
    {
        $body = ElasticsearchActivityLogFilterQueryBuilder::build(new ActivityLogFilter(action: 'Edited'));

        self::assertSame(['loggastic_required_0'], array_keys($body['runtime_mappings']));
        self::assertSame('keyword', $body['runtime_mappings']['loggastic_required_0']['type']);
        self::assertSame(['path' => ['action']], $body['runtime_mappings']['loggastic_required_0']['script']['params']);

        self::assertSame([
            self::phraseQuery('action', 'Edited'),
            ['term' => ['loggastic_required_0' => 'Edited']],
        ], $body['query']['bool']['filter']);
    }

    /**
     * On a server that does not permit the exact checks, ElasticsearchService
     * runs a search again with no optional exact checks. The filter must not
     * get that second search: it would return more logs than asked.
     *
     * @dataProvider provideFiltersWithATextCondition
     */
    public function testAFilterSearchIsNeverRunWithNoExactChecks(ActivityLogFilter $filter): void
    {
        $body = ElasticsearchActivityLogFilterQueryBuilder::build($filter);

        self::assertFalse(ElasticsearchExactMatchQuery::hasOptionalExactChecks($body));
        self::assertSame($body, ElasticsearchExactMatchQuery::removeOptionalExactChecks($body));
    }

    /**
     * @return iterable<string, array{ActivityLogFilter}>
     */
    public static function provideFiltersWithATextCondition(): iterable
    {
        yield 'object ID' => [new ActivityLogFilter(objectId: '15')];
        yield 'action' => [new ActivityLogFilter(action: 'Edited')];
        yield 'user' => [new ActivityLogFilter(user: ['username' => 'ana'])];
        yield 'value with no letter and no digit' => [new ActivityLogFilter(user: ['username' => '---'])];
        yield 'all conditions' => [new ActivityLogFilter(objectId: '---', action: 'Edited', user: ['username' => 'ana'], loggedBefore: new \DateTimeImmutable('2026-07-04 00:00:00', new \DateTimeZone('UTC')))];
    }

    public function testAllConditions(): void
    {
        $body = ElasticsearchActivityLogFilterQueryBuilder::build(new ActivityLogFilter(
            objectId: 15,
            action: 'Edited',
            user: ['username' => 'ana', 'id' => 5],
            loggedFrom: new \DateTimeImmutable('2026-07-03 13:00:00', new \DateTimeZone('+02:00')),
            loggedBefore: new \DateTimeImmutable('2026-07-04 00:00:00', new \DateTimeZone('UTC')),
        ));

        self::assertSame(
            ['loggastic_required_0', 'loggastic_required_1', 'loggastic_required_2', 'loggastic_required_3'],
            array_keys($body['runtime_mappings'])
        );
        self::assertSame(['path' => ['objectId']], $body['runtime_mappings']['loggastic_required_0']['script']['params']);
        self::assertSame(['path' => ['user', 'username']], $body['runtime_mappings']['loggastic_required_2']['script']['params']);
        self::assertSame(['path' => ['user', 'id']], $body['runtime_mappings']['loggastic_required_3']['script']['params']);

        self::assertSame([
            self::phraseQuery('objectId', '15'),
            ['term' => ['loggastic_required_0' => '15']],
            self::phraseQuery('action', 'Edited'),
            ['term' => ['loggastic_required_1' => 'Edited']],
            self::phraseQuery('user.username', 'ana'),
            ['term' => ['loggastic_required_2' => 'ana']],
            self::phraseQuery('user.id', '5'),
            ['term' => ['loggastic_required_3' => '5']],
            ['range' => ['loggedAt' => [
                'gte' => '2026-07-03T11:00:00+00:00',
                'lt' => '2026-07-04T00:00:00+00:00',
                'format' => 'strict_date_optional_time',
            ]]],
        ], $body['query']['bool']['filter']);
    }

    public function testADateRangeWithOneBound(): void
    {
        $body = ElasticsearchActivityLogFilterQueryBuilder::build(new ActivityLogFilter(
            loggedBefore: new \DateTimeImmutable('2026-07-04 00:00:00', new \DateTimeZone('UTC')),
        ));

        self::assertArrayNotHasKey('runtime_mappings', $body);
        self::assertSame([
            ['range' => ['loggedAt' => ['lt' => '2026-07-04T00:00:00+00:00', 'format' => 'strict_date_optional_time']]],
        ], $body['query']['bool']['filter']);
    }

    /**
     * The indexed check of a filter condition. Elasticsearch decides if the
     * value has words: for a value with no words, for example "---", the check
     * keeps all logs, and the exact check finds the value.
     *
     * @return array{multi_match: array<string, mixed>}
     */
    private static function phraseQuery(string $field, string $value): array
    {
        return ['multi_match' => ['query' => $value, 'fields' => [$field], 'type' => 'phrase', 'lenient' => true, 'zero_terms_query' => 'all']];
    }
}
