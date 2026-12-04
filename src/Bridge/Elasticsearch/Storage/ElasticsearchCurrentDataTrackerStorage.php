<?php

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage;

use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContextFactoryInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchServiceInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Model\Input\CurrentDataTrackerInputInterface;
use Locastic\Loggastic\Model\Output\CurrentDataTracker;
use Locastic\Loggastic\Model\Output\CurrentDataTrackerInterface;
use Locastic\Loggastic\Storage\CurrentDataTrackerStorageInterface;

final class ElasticsearchCurrentDataTrackerStorage implements CurrentDataTrackerStorageInterface
{
    public function __construct(
        private readonly ElasticsearchServiceInterface $elasticsearchService,
        private readonly ElasticsearchContextFactoryInterface $elasticsearchContextFactory,
    ) {
    }

    public function save(CurrentDataTrackerInputInterface $currentDataTracker, string $className): void
    {
        $elasticContext = $this->elasticsearchContextFactory->create($className);

        $this->elasticsearchService->createItem($currentDataTracker, $elasticContext->getCurrentDataTrackerIndex(), ['current_data_tracker']);
    }

    public function update(mixed $id, CurrentDataTrackerInputInterface $currentDataTracker, string $className): void
    {
        $elasticContext = $this->elasticsearchContextFactory->create($className);

        $this->elasticsearchService->updateItem($id, $currentDataTracker, $elasticContext->getCurrentDataTrackerIndex(), ['current_data_tracker']);
    }

    /**
     * @param array<int, CurrentDataTrackerInputInterface> $currentDataTrackers
     */
    public function bulkSave(array $currentDataTrackers, string $className): void
    {
        $elasticContext = $this->elasticsearchContextFactory->create($className);

        $this->elasticsearchService->bulkCreate($currentDataTrackers, $elasticContext->getCurrentDataTrackerIndex(), ['current_data_tracker']);
    }

    public function findByClassAndObjectId(string $className, mixed $objectId): ?CurrentDataTrackerInterface
    {
        $elasticContext = $this->elasticsearchContextFactory->create($className);

        // the complete object ID: "15" must not find the tracker of "15-b"
        // todo move class to config
        return ElasticsearchExactMatchQuery::search(
            ['objectId' => $objectId],
            fn (array $body): ?CurrentDataTrackerInterface => $this->elasticsearchService->getItemByQuery(
                $elasticContext->getCurrentDataTrackerIndex(),
                CurrentDataTracker::class,
                $body
            )
        );
    }
}
