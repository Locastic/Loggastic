<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Bridge\Elasticsearch\Storage;

use Elastic\Elasticsearch\Exception\ClientResponseException;
use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContext;
use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContextFactory;
use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContextFactoryInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchCountServiceInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchServiceInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogStorage;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Output\ActivityLog;
use Locastic\Loggastic\Tests\Fixtures\App\Model\DummyProduct;
use Locastic\Loggastic\Tests\Storage\UnknownCondition;
use PHPUnit\Framework\TestCase;

/**
 * The queries run against a real Elasticsearch server in
 * Locastic\Loggastic\Tests\FunctionalTests\ElasticsearchActivityLogFilterTest.
 *
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogStorage
 */
final class ElasticsearchActivityLogStorageTest extends TestCase
{
    public function testReadByClassAndObjectIdSearchesForTheCompleteObjectId(): void
    {
        $activityLog = new ActivityLog();

        $contextFactory = $this->createMock(ElasticsearchContextFactoryInterface::class);
        $contextFactory->expects(self::once())->method('create')->with('App\Entity\Product')
            ->willReturn(new ElasticsearchContext('App\Entity\Product', 'product_activity_log', 'product_current_data_tracker'));

        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::once())->method('getCollection')
            ->with(
                'product_activity_log',
                ActivityLog::class,
                self::callback(function (array $body): bool {
                    self::assertSame(['loggedAt' => 'desc'], $body['sort']);
                    $this->assertExactObjectIdQuery('15-b', $body);

                    return true;
                }),
                5,
                10
            )
            ->willReturn([$activityLog]);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, $contextFactory);

        self::assertSame([$activityLog], $storage->findByClassAndObjectId('App\Entity\Product', '15-b', ['loggedAt' => 'desc'], 5, 10));
    }

    public function testReadByIndexAndObjectIdSearchesForTheCompleteObjectId(): void
    {
        $contextFactory = $this->createMock(ElasticsearchContextFactoryInterface::class);
        $contextFactory->expects(self::never())->method('create');

        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::once())->method('getCollection')
            ->with(
                'some_activity_log',
                ActivityLog::class,
                self::callback(function (array $body): bool {
                    self::assertSame([], $body['sort']);
                    // an integer ID is compared as its string
                    $this->assertExactObjectIdQuery('15', $body);

                    return true;
                }),
                20,
                0
            )
            ->willReturn([]);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, $contextFactory);

        self::assertSame([], $storage->findByIndexAndObjectId('some_activity_log', 15));
    }

    public function testFindByFilterSearchesTheActivityLogIndexOfTheClass(): void
    {
        $filter = new ActivityLogFilter(action: 'Edited');
        $log = new ActivityLog();

        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::once())
            ->method('getCollection')
            ->with(
                'dummy_product_activity_log',
                ActivityLog::class,
                ElasticsearchExactMatchQuery::createBody(['action' => 'Edited'], exactCheckRequired: true) + ['sort' => ['loggedAt' => 'desc']],
                10,
                30
            )
            ->willReturn([$log]);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        self::assertSame([$log], $storage->findByFilter(DummyProduct::class, $filter, ['loggedAt' => 'desc'], 10, 30));
    }

    /**
     * A sort of the caller that goes to the server with no check can hold a
     * script. The other storages also use only these three fields.
     *
     * @dataProvider provideSorts
     *
     * @param array<mixed>          $sort
     * @param array<string, string> $expectedSort
     */
    public function testFindByFilterSendsOnlyKnownSortFieldsAndDirections(array $sort, array $expectedSort): void
    {
        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::once())
            ->method('getCollection')
            ->with(
                'dummy_product_activity_log',
                ActivityLog::class,
                self::callback(static function (array $body) use ($expectedSort): bool {
                    self::assertSame($expectedSort, $body['sort']);

                    return true;
                })
            )
            ->willReturn([]);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        $storage->findByFilter(DummyProduct::class, new ActivityLogFilter(), $sort);
    }

    /**
     * @return iterable<string, array{array<mixed>, array<string, string>}>
     */
    public static function provideSorts(): iterable
    {
        yield 'no sort' => [[], []];
        yield 'the three sort fields' => [
            ['loggedAt' => 'desc', 'action' => 'asc', 'objectId' => 'DESC'],
            ['loggedAt' => 'desc', 'action' => 'asc', 'objectId' => 'desc'],
        ];
        yield 'unknown direction' => [['loggedAt' => 'newest'], ['loggedAt' => 'asc']];
        yield 'sort options in place of a direction' => [['loggedAt' => ['order' => 'desc', 'missing' => '_first']], ['loggedAt' => 'asc']];
        yield 'script' => [
            ['_script' => ['type' => 'number', 'script' => ['source' => 'while (true) {}'], 'order' => 'asc'], 'loggedAt' => 'desc'],
            ['loggedAt' => 'desc'],
        ];
        yield 'other field' => [['user.username' => 'asc', 'dataChanges' => 'desc'], []];
        yield 'list of sorts' => [[['loggedAt' => 'desc']], []];
    }

    public function testFindByClassStillSendsTheSortOfTheCallerAsItIs(): void
    {
        $sort = ['user.username.keyword' => 'asc'];

        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::once())
            ->method('getCollection')
            ->with('dummy_product_activity_log', ActivityLog::class, ['sort' => $sort], 20, 0)
            ->willReturn([]);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        self::assertSame([], $storage->findByClass(DummyProduct::class, $sort));
    }

    /**
     * @dataProvider provideErrorsOfAServerThatDoesNotPermitTheExactChecks
     */
    public function testFindByFilterStopsWithInstructionsWhenTheServerDoesNotPermitTheExactCheck(string $error): void
    {
        $serverError = new ClientResponseException($error, 400);

        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->method('getCollection')->willThrowException($serverError);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        try {
            $storage->findByFilter(DummyProduct::class, new ActivityLogFilter(user: ['username' => 'ana']));
            self::fail('The read must stop.');
        } catch (FilterNotSupportedException $exception) {
            self::assertStringContainsString('search.allow_expensive_queries', $exception->getMessage());
            self::assertStringContainsString('date range', $exception->getMessage());
            self::assertSame($serverError, $exception->getPrevious());
        }
    }

    /**
     * @dataProvider provideErrorsOfAServerThatDoesNotPermitTheExactChecks
     */
    public function testCountByFilterStopsWithInstructionsWhenTheServerDoesNotPermitTheExactCheck(string $error): void
    {
        $serverError = new ClientResponseException($error, 400);

        $elasticsearchService = $this->createMock(CountingElasticsearchService::class);
        $elasticsearchService->method('countCollection')->willThrowException($serverError);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        try {
            $storage->countByFilter(DummyProduct::class, new ActivityLogFilter(action: 'Edited'));
            self::fail('The count must stop.');
        } catch (FilterNotSupportedException $exception) {
            self::assertStringContainsString('search.allow_expensive_queries', $exception->getMessage());
            self::assertSame($serverError, $exception->getPrevious());
        }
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

    public function testOtherErrorsOfTheServerGoToTheCallerOfTheFilterMethods(): void
    {
        $serverError = new ClientResponseException('404 Not Found: {"error":{"root_cause":[{"type":"index_not_found_exception","reason":"no such index [dummy_product_activity_log]"}]},"status":404}', 404);

        $elasticsearchService = $this->createMock(CountingElasticsearchService::class);
        $elasticsearchService->method('getCollection')->willThrowException($serverError);
        $elasticsearchService->method('countCollection')->willThrowException($serverError);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        foreach (['findByFilter', 'countByFilter'] as $method) {
            try {
                $storage->{$method}(DummyProduct::class, new ActivityLogFilter(action: 'Edited'));
                self::fail('The error of the server must go to the caller.');
            } catch (ClientResponseException $exception) {
                self::assertSame($serverError, $exception, $method);
            }
        }
    }

    /**
     * @dataProvider provideNegativeLimitsAndOffsets
     */
    public function testFindByFilterStopsForANegativeLimitOrOffsetBeforeItCallsTheServer(int $limit, int $offset, string $expectedMessage): void
    {
        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::never())->method('getCollection');

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        $this->expectException(InvalidActivityLogFilterException::class);
        $this->expectExceptionMessage($expectedMessage);

        $storage->findByFilter(DummyProduct::class, new ActivityLogFilter(), [], $limit, $offset);
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function provideNegativeLimitsAndOffsets(): iterable
    {
        yield 'limit' => [-1, 0, 'The limit of a read by filter must be 0 or more, got -1.'];
        yield 'offset' => [20, -5, 'The offset of a read by filter must be 0 or more, got -5.'];
    }

    public function testFindByFilterWithAConditionThatTheStorageDoesNotKnowNeverCallsTheServer(): void
    {
        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::never())->method('getCollection');

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage('cannot apply the filter condition "'.UnknownCondition::class.'"');

        $storage->findByFilter(DummyProduct::class, (new ActivityLogFilter(action: 'Edited'))->with(new UnknownCondition()));
    }

    public function testCountByFilterCountsInTheActivityLogIndexOfTheClass(): void
    {
        $filter = new ActivityLogFilter(action: 'Edited');

        $elasticsearchService = $this->createMock(CountingElasticsearchService::class);
        $elasticsearchService->expects(self::once())
            ->method('countCollection')
            ->with('dummy_product_activity_log', ElasticsearchExactMatchQuery::createBody(['action' => 'Edited'], exactCheckRequired: true))
            ->willReturn(42);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        self::assertSame(42, $storage->countByFilter(DummyProduct::class, $filter));
    }

    public function testCountByFilterWithAConditionThatTheStorageDoesNotKnowNeverCallsTheServer(): void
    {
        $elasticsearchService = $this->createMock(CountingElasticsearchService::class);
        $elasticsearchService->expects(self::never())->method('countCollection');

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage('cannot apply the filter condition "'.UnknownCondition::class.'"');

        $storage->countByFilter(DummyProduct::class, (new ActivityLogFilter())->with(new UnknownCondition()));
    }

    public function testCountByFilterWithAServiceThatCannotCountFailsWithInstructions(): void
    {
        $storage = new ElasticsearchActivityLogStorage(
            $this->createMock(ElasticsearchServiceInterface::class),
            new ElasticsearchContextFactory()
        );

        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage(ElasticsearchCountServiceInterface::class);

        $storage->countByFilter(DummyProduct::class, new ActivityLogFilter());
    }

    /**
     * @param array<string, mixed> $body
     */
    private function assertExactObjectIdQuery(string $expectedObjectId, array $body): void
    {
        $exactBody = ElasticsearchExactMatchQuery::createBody(['objectId' => $expectedObjectId]);

        self::assertSame($exactBody['runtime_mappings'], $body['runtime_mappings']);
        self::assertSame($exactBody['query'], $body['query']);

        // a term query on the analyzed "objectId" field compares words, not the complete ID
        self::assertArrayNotHasKey('term', $body['query']);
        self::assertSame(
            ['term' => [ElasticsearchExactMatchQuery::RUNTIME_FIELD_PREFIX.'0' => $expectedObjectId]],
            $body['query']['bool']['filter'][1]
        );
    }
}

/**
 * The shape of the built-in Elasticsearch service: both interfaces in one class.
 */
interface CountingElasticsearchService extends ElasticsearchServiceInterface, ElasticsearchCountServiceInterface
{
}
