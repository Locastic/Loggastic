<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Bridge\Elasticsearch\Storage;

use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContextFactory;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchServiceInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition\ElasticsearchFilterQuery;
use Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogStorage;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Filter\Condition\LoggedFromCondition;
use Locastic\Loggastic\Filter\Condition\UserFieldCondition;
use Locastic\Loggastic\Tests\Fixtures\App\Model\DummyProduct;
use Locastic\Loggastic\Tests\Storage\UnknownCondition;
use PHPUnit\Framework\TestCase;

/**
 * The search body that the Elasticsearch storage builds for a filter. The
 * bodies run against a real server in
 * Locastic\Loggastic\Tests\FunctionalTests\ElasticsearchActivityLogFilterTest.
 *
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition\ElasticsearchActionConditionApplier
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition\ElasticsearchFilterQuery
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition\ElasticsearchLoggedBeforeConditionApplier
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition\ElasticsearchLoggedFromConditionApplier
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition\ElasticsearchObjectIdConditionApplier
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\Condition\ElasticsearchUserFieldConditionApplier
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogStorage
 */
final class ElasticsearchActivityLogFilterBodyTest extends TestCase
{
    public function testAnEmptyFilterAddsNoQuery(): void
    {
        self::assertSame([], $this->buildBody(new ActivityLogFilter()));
    }

    public function testAnExactConditionHasAnIndexedCheckAndARequiredExactCheck(): void
    {
        $body = $this->buildBody(new ActivityLogFilter(action: 'Edited'));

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
        $body = $this->buildBody($filter);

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
        $body = $this->buildBody(new ActivityLogFilter(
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
        $body = $this->buildBody(new ActivityLogFilter(
            loggedBefore: new \DateTimeImmutable('2026-07-04 00:00:00', new \DateTimeZone('UTC')),
        ));

        self::assertArrayNotHasKey('runtime_mappings', $body);
        self::assertSame([
            ['range' => ['loggedAt' => ['lt' => '2026-07-04T00:00:00+00:00', 'format' => 'strict_date_optional_time']]],
        ], $body['query']['bool']['filter']);
    }

    /**
     * A second condition on a field does not replace the first one: the body
     * has both checks, each with its own runtime field.
     */
    public function testTwoConditionsOnTheSameFieldAreTwoChecks(): void
    {
        $filter = (new ActivityLogFilter(user: ['tenant' => 'acme']))->with(new UserFieldCondition('tenant', 'other'));

        $body = $this->buildBody($filter);

        self::assertSame(['loggastic_required_0', 'loggastic_required_1'], array_keys($body['runtime_mappings']));
        self::assertSame([
            self::phraseQuery('user.tenant', 'acme'),
            ['term' => ['loggastic_required_0' => 'acme']],
            self::phraseQuery('user.tenant', 'other'),
            ['term' => ['loggastic_required_1' => 'other']],
        ], $body['query']['bool']['filter']);
    }

    public function testTwoDateBoundsOfTheSameKindAreTwoRanges(): void
    {
        $filter = (new ActivityLogFilter(
            loggedFrom: new \DateTimeImmutable('2026-07-03 00:00:00', new \DateTimeZone('UTC')),
            loggedBefore: new \DateTimeImmutable('2026-07-06 00:00:00', new \DateTimeZone('UTC')),
        ))->with(new LoggedFromCondition(new \DateTimeImmutable('2026-07-05 00:00:00', new \DateTimeZone('UTC'))));

        $body = $this->buildBody($filter);

        self::assertSame([
            ['range' => ['loggedAt' => ['gte' => '2026-07-03T00:00:00+00:00', 'lt' => '2026-07-06T00:00:00+00:00', 'format' => 'strict_date_optional_time']]],
            ['range' => ['loggedAt' => ['gte' => '2026-07-05T00:00:00+00:00', 'format' => 'strict_date_optional_time']]],
        ], $body['query']['bool']['filter']);
    }

    public function testAConditionThatTheStorageDoesNotKnowStopsTheBuild(): void
    {
        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage('The activity log storage "'.ElasticsearchActivityLogStorage::class.'" cannot apply the filter condition "'.UnknownCondition::class.'".');

        $this->buildBody((new ActivityLogFilter(action: 'Edited'))->with(new UnknownCondition()));
    }

    public function testADateBoundAcceptsOnlyTheTwoKnownOperators(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"gte" or "lt", "gt" given');

        (new ElasticsearchFilterQuery())->addDateBound('loggedAt', 'gt', new \DateTimeImmutable('2026-07-03'));
    }

    /**
     * The search body that the storage sends for the filter, without the sort.
     *
     * @return array<string, mixed>
     */
    private function buildBody(ActivityLogFilter $filter): array
    {
        $sentBody = null;

        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->method('getCollection')->willReturnCallback(
            static function (string $index, string $denormalizeToClass, array $body) use (&$sentBody): array {
                $sentBody = $body;

                return [];
            }
        );

        (new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory()))->findByFilter(DummyProduct::class, $filter);

        self::assertIsArray($sentBody);
        self::assertSame([], $sentBody['sort']);
        unset($sentBody['sort']);

        return $sentBody;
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
