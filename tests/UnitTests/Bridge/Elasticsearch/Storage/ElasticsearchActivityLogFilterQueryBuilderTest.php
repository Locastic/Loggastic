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

    public function testAnExactConditionHasAnIndexedCheckAndAnExactCheck(): void
    {
        $body = ElasticsearchActivityLogFilterQueryBuilder::build(new ActivityLogFilter(action: 'Edited'));

        self::assertSame(['loggastic_exact_0'], array_keys($body['runtime_mappings']));
        self::assertSame('keyword', $body['runtime_mappings']['loggastic_exact_0']['type']);
        self::assertSame(['path' => ['action']], $body['runtime_mappings']['loggastic_exact_0']['script']['params']);

        self::assertSame([
            ['multi_match' => ['query' => 'Edited', 'fields' => ['action'], 'type' => 'phrase', 'lenient' => true]],
            ['term' => ['loggastic_exact_0' => 'Edited']],
        ], $body['query']['bool']['filter']);
    }

    public function testAValueWithoutLettersAndDigitsHasOnlyTheExactCheck(): void
    {
        // the analyzer of a text field removes such a value, so the indexed check would never match
        $body = ElasticsearchActivityLogFilterQueryBuilder::build(new ActivityLogFilter(action: '---'));

        self::assertSame([['term' => ['loggastic_exact_0' => '---']]], $body['query']['bool']['filter']);
    }

    /**
     * ElasticsearchService removes the exact checks for a server that does not
     * permit them. A condition that disappears there would return the logs of
     * all objects.
     */
    public function testEachConditionStaysOnAServerThatDoesNotPermitExactChecks(): void
    {
        $body = ElasticsearchActivityLogFilterQueryBuilder::build(new ActivityLogFilter(
            objectId: '---',
            user: ['username' => 'ana'],
            loggedBefore: new \DateTimeImmutable('2026-07-04 00:00:00', new \DateTimeZone('UTC')),
        ));

        self::assertTrue(ElasticsearchExactMatchQuery::hasExactChecks($body));
        self::assertSame(['query' => ['bool' => ['filter' => [
            ['multi_match' => ['query' => '---', 'fields' => ['objectId'], 'type' => 'phrase', 'lenient' => true]],
            ['multi_match' => ['query' => 'ana', 'fields' => ['user.username'], 'type' => 'phrase', 'lenient' => true]],
            ['range' => ['loggedAt' => ['lt' => '2026-07-04T00:00:00+00:00', 'format' => 'strict_date_optional_time']]],
        ]]]], ElasticsearchExactMatchQuery::removeExactChecks($body));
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
            ['loggastic_exact_0', 'loggastic_exact_1', 'loggastic_exact_2', 'loggastic_exact_3'],
            array_keys($body['runtime_mappings'])
        );
        self::assertSame(['path' => ['objectId']], $body['runtime_mappings']['loggastic_exact_0']['script']['params']);
        self::assertSame(['path' => ['user', 'username']], $body['runtime_mappings']['loggastic_exact_2']['script']['params']);
        self::assertSame(['path' => ['user', 'id']], $body['runtime_mappings']['loggastic_exact_3']['script']['params']);

        self::assertSame([
            ['multi_match' => ['query' => '15', 'fields' => ['objectId'], 'type' => 'phrase', 'lenient' => true]],
            ['term' => ['loggastic_exact_0' => '15']],
            ['multi_match' => ['query' => 'Edited', 'fields' => ['action'], 'type' => 'phrase', 'lenient' => true]],
            ['term' => ['loggastic_exact_1' => 'Edited']],
            ['multi_match' => ['query' => 'ana', 'fields' => ['user.username'], 'type' => 'phrase', 'lenient' => true]],
            ['term' => ['loggastic_exact_2' => 'ana']],
            ['multi_match' => ['query' => '5', 'fields' => ['user.id'], 'type' => 'phrase', 'lenient' => true]],
            ['term' => ['loggastic_exact_3' => '5']],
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
}
