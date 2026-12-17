<?php

namespace Locastic\Loggastic\Bridge\Elasticsearch\Storage;

use Elastic\Elasticsearch\Exception\ClientResponseException;
use Locastic\Loggastic\Bridge\Elasticsearch\Context\ElasticsearchContextFactoryInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchCountServiceInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchServiceInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Input\ActivityLogInputInterface;
use Locastic\Loggastic\Model\Output\ActivityLog;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;

final class ElasticsearchActivityLogStorage implements FilterableActivityLogStorageInterface
{
    private const FILTER_SORT_FIELDS = ['loggedAt', 'action', 'objectId'];

    public function __construct(
        private readonly ElasticsearchServiceInterface $elasticsearchService,
        private readonly ElasticsearchContextFactoryInterface $elasticsearchContextFactory,
    ) {
    }

    public function save(ActivityLogInputInterface $activityLog, string $className): void
    {
        $elasticContext = $this->elasticsearchContextFactory->create($className);

        $this->elasticsearchService->createItem($activityLog, $elasticContext->getActivityLogIndex(), ['activity_log']);
    }

    /**
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function findByClass(string $className, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        $elasticContext = $this->elasticsearchContextFactory->create($className);

        $body = [
            'sort' => $sort,
        ];

        // todo move class to config
        return $this->elasticsearchService->getCollection(
            $elasticContext->getActivityLogIndex(),
            ActivityLog::class,
            $body,
            $limit,
            $offset
        );
    }

    /**
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function findByClassAndObjectId(string $className, mixed $objectId, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        $elasticContext = $this->elasticsearchContextFactory->create($className);

        return $this->findByIndexAndObjectId($elasticContext->getActivityLogIndex(), $objectId, $sort, $limit, $offset);
    }

    /**
     * Elasticsearch-specific: reads activity logs directly from an index, bypassing
     * the class name to index resolution.
     *
     * The read finds only the logs with the complete object ID: "15" does not find "15-b".
     *
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function findByIndexAndObjectId(string $index, mixed $objectId, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        $body = ['sort' => $sort] + ElasticsearchExactMatchQuery::createBody(['objectId' => $objectId]);

        // todo move class to config
        return $this->elasticsearchService->getCollection(
            $index,
            ActivityLog::class,
            $body,
            $limit,
            $offset
        );
    }

    /**
     * The sort uses only the fields "loggedAt", "action" and "objectId", as the
     * other storages do. The server can sort by "action" and "objectId" only if
     * the index maps them as "keyword": the default mapping saves them as text.
     *
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     *
     * @throws FilterNotSupportedException when the server does not permit the exact check of the object ID, action and user conditions
     */
    public function findByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        $elasticContext = $this->elasticsearchContextFactory->create($className);

        $body = ElasticsearchActivityLogFilterQueryBuilder::build($filter);
        $body['sort'] = self::createFilterSort($sort);

        try {
            return $this->elasticsearchService->getCollection(
                $elasticContext->getActivityLogIndex(),
                ActivityLog::class,
                $body,
                $limit,
                $offset
            );
        } catch (ClientResponseException $exception) {
            throw self::convertFilterError($exception);
        }
    }

    /**
     * @throws FilterNotSupportedException when the Elasticsearch service cannot count, or when the server does not permit the exact check of the object ID, action and user conditions
     */
    public function countByFilter(string $className, ActivityLogFilter $filter): int
    {
        if (!$this->elasticsearchService instanceof ElasticsearchCountServiceInterface) {
            throw new FilterNotSupportedException(sprintf('The Elasticsearch service "%s" cannot count activity logs. Implement "%s" in the service.', get_debug_type($this->elasticsearchService), ElasticsearchCountServiceInterface::class));
        }

        $elasticContext = $this->elasticsearchContextFactory->create($className);

        try {
            return $this->elasticsearchService->countCollection(
                $elasticContext->getActivityLogIndex(),
                ElasticsearchActivityLogFilterQueryBuilder::build($filter)
            );
        } catch (ClientResponseException $exception) {
            throw self::convertFilterError($exception);
        }
    }

    /**
     * The older reads send the sort of the caller to the server as it is. A sort
     * can hold a script, so the filter read sends only known fields and directions.
     *
     * @param array<mixed> $sort
     *
     * @return array<string, string>
     */
    private static function createFilterSort(array $sort): array
    {
        $filterSort = [];

        foreach ($sort as $field => $direction) {
            if (\in_array($field, self::FILTER_SORT_FIELDS, true)) {
                $filterSort[$field] = \is_string($direction) && 'desc' === strtolower($direction) ? 'desc' : 'asc';
            }
        }

        return $filterSort;
    }

    /**
     * The filter must not return more logs than asked. If the server does not
     * permit the exact check, the read stops with instructions.
     */
    private static function convertFilterError(ClientResponseException $exception): \Throwable
    {
        return ElasticsearchExactMatchQuery::isRejectedByServer($exception)
            ? FilterNotSupportedException::forElasticsearchServer($exception)
            : $exception;
    }
}
