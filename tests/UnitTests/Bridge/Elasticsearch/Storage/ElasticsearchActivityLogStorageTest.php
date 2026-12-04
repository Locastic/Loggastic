<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Bridge\Elasticsearch\Storage;

use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContext;
use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContextFactoryInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchServiceInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogStorage;
use Locastic\Loggastic\Model\Output\ActivityLog;
use PHPUnit\Framework\TestCase;

/**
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

    public function testReadUsesTheIndexedCheckAloneWhenTheServerDoesNotPermitTheExactCheck(): void
    {
        $activityLog = new ActivityLog();
        $bodies = [];

        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::exactly(2))->method('getCollection')
            ->with('some_activity_log', ActivityLog::class, self::isType('array'), 5, 10)
            ->willReturnCallback(static function (string $index, string $class, array $body) use (&$bodies, $activityLog): array {
                $bodies[] = $body;

                if (isset($body['runtime_mappings'])) {
                    throw new \RuntimeException('400 Bad Request: {"error":{"root_cause":[{"type":"exception","reason":"queries cannot be executed against runtime fields while [search.allow_expensive_queries] is set to [false]."}]},"status":400}');
                }

                return [$activityLog];
            });

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, $this->createMock(ElasticsearchContextFactoryInterface::class));

        self::assertSame([$activityLog], $storage->findByIndexAndObjectId('some_activity_log', '15-b', ['loggedAt' => 'desc'], 5, 10));
        self::assertSame(
            ['sort' => ['loggedAt' => 'desc']] + ElasticsearchExactMatchQuery::createIndexedBody(['objectId' => '15-b']),
            $bodies[1]
        );
    }

    public function testReadDoesNotHideOtherErrors(): void
    {
        $elasticsearchService = $this->createMock(ElasticsearchServiceInterface::class);
        $elasticsearchService->expects(self::once())->method('getCollection')
            ->willThrowException(new \RuntimeException('404 Not Found: no such index [some_activity_log]'));

        $storage = new ElasticsearchActivityLogStorage($elasticsearchService, $this->createMock(ElasticsearchContextFactoryInterface::class));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no such index');

        $storage->findByIndexAndObjectId('some_activity_log', '15-b');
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
