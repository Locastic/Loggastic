<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Bridge\Elasticsearch\Storage;

use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContext;
use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContextFactory;
use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContextFactoryInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchCountServiceInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchServiceInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogFilterQueryBuilder;
use Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogStorage;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Output\ActivityLog;
use Locastic\Loggastic\Tests\Fixtures\App\Model\DummyProduct;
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
                ElasticsearchActivityLogFilterQueryBuilder::build($filter) + ['sort' => ['loggedAt' => 'desc']],
                10,
                30
            )
            ->willReturn([$log]);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        self::assertSame([$log], $storage->findByFilter(DummyProduct::class, $filter, ['loggedAt' => 'desc'], 10, 30));
    }

    public function testCountByFilterCountsInTheActivityLogIndexOfTheClass(): void
    {
        $filter = new ActivityLogFilter(action: 'Edited');

        $elasticsearchService = $this->createMock(CountingElasticsearchService::class);
        $elasticsearchService->expects(self::once())
            ->method('countCollection')
            ->with('dummy_product_activity_log', ElasticsearchActivityLogFilterQueryBuilder::build($filter))
            ->willReturn(42);

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, new ElasticsearchContextFactory());

        self::assertSame(42, $storage->countByFilter(DummyProduct::class, $filter));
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
