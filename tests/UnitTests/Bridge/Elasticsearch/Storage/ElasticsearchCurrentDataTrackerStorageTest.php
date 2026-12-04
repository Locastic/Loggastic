<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Bridge\Elasticsearch\Storage;

use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContext;
use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContextFactoryInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchServiceInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchCurrentDataTrackerStorage;
use Locastic\Loggastic\Model\Output\CurrentDataTracker;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchCurrentDataTrackerStorage
 */
final class ElasticsearchCurrentDataTrackerStorageTest extends TestCase
{
    /**
     * @dataProvider provideObjectIds
     */
    public function testReadByClassAndObjectIdSearchesForTheCompleteObjectId(mixed $objectId, string $expectedObjectId): void
    {
        $currentDataTracker = new CurrentDataTracker();

        $contextFactory = $this->createMock(ElasticsearchContextFactoryInterface::class);
        $contextFactory->expects(self::once())->method('create')->with('App\Entity\Product')
            ->willReturn(new ElasticsearchContext('App\Entity\Product', 'product_activity_log', 'product_current_data_tracker'));

        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::once())->method('getItemByQuery')
            ->with(
                'product_current_data_tracker',
                CurrentDataTracker::class,
                self::callback(static function (array $body) use ($expectedObjectId): bool {
                    self::assertSame(ElasticsearchExactMatchQuery::createBody(['objectId' => $expectedObjectId]), $body);

                    // a term query on the analyzed "objectId" field compares words, not the complete ID
                    self::assertArrayNotHasKey('term', $body['query']);
                    self::assertSame(
                        ['term' => [ElasticsearchExactMatchQuery::RUNTIME_FIELD_PREFIX.'0' => $expectedObjectId]],
                        $body['query']['bool']['filter'][1]
                    );

                    return true;
                })
            )
            ->willReturn($currentDataTracker);

        $storage = new ElasticsearchCurrentDataTrackerStorage($elasticsearchService, $contextFactory);

        self::assertSame($currentDataTracker, $storage->findByClassAndObjectId('App\Entity\Product', $objectId));
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideObjectIds(): iterable
    {
        yield 'integer' => [15, '15'];
        yield 'string with a hyphen' => ['15-b', '15-b'];
        yield 'UUID' => ['550e8400-e29b-41d4-a716-446655440000', '550e8400-e29b-41d4-a716-446655440000'];
    }

    public function testReadUsesTheIndexedCheckAloneWhenTheServerDoesNotPermitTheExactCheck(): void
    {
        $currentDataTracker = new CurrentDataTracker();
        $bodies = [];

        $contextFactory = $this->createMock(ElasticsearchContextFactoryInterface::class);
        $contextFactory->method('create')->willReturn(new ElasticsearchContext('App\Entity\Product', 'product_activity_log', 'product_current_data_tracker'));

        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::exactly(2))->method('getItemByQuery')
            ->with('product_current_data_tracker', CurrentDataTracker::class, self::isType('array'))
            ->willReturnCallback(static function (string $index, string $class, array $body) use (&$bodies, $currentDataTracker): CurrentDataTracker {
                $bodies[] = $body;

                if (isset($body['runtime_mappings'])) {
                    throw new \RuntimeException('400 Bad Request: {"error":{"root_cause":[{"type":"illegal_argument_exception","reason":"cannot execute [inline] scripts"}]},"status":400}');
                }

                return $currentDataTracker;
            });

        $storage = new ElasticsearchCurrentDataTrackerStorage($elasticsearchService, $contextFactory);

        self::assertSame($currentDataTracker, $storage->findByClassAndObjectId('App\Entity\Product', '15-b'));
        self::assertSame(ElasticsearchExactMatchQuery::createIndexedBody(['objectId' => '15-b']), $bodies[1]);
    }

    public function testReadByClassAndObjectIdReturnsNullWhenNoTrackerIsFound(): void
    {
        $contextFactory = $this->createMock(ElasticsearchContextFactoryInterface::class);
        $contextFactory->method('create')->willReturn(new ElasticsearchContext('App\Entity\Product', 'product_activity_log', 'product_current_data_tracker'));

        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->method('getItemByQuery')->willReturn(null);

        $storage = new ElasticsearchCurrentDataTrackerStorage($elasticsearchService, $contextFactory);

        self::assertNull($storage->findByClassAndObjectId('App\Entity\Product', '15'));
    }
}
