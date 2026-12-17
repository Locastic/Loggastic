<?php

namespace Locastic\Loggastic\Bridge\Elasticsearch;

use Elastic\Elasticsearch\Exception\ClientResponseException;
use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Serializer\Traits\NormalizationContextTrait;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class ElasticsearchService implements ElasticsearchServiceInterface, ElasticsearchCountServiceInterface
{
    use NormalizationContextTrait;

    public function __construct(
        private readonly ElasticsearchClientInterface $elasticsearchClient,
        private readonly NormalizerInterface $normalizer,
        private readonly DenormalizerInterface $denormalizer,
    ) {
    }

    public function createItem($item, string $index, array $groups = []): void
    {
        $body = $this->normalizer->normalize($item, 'array', $this->getNormalizationContext($groups));

        $request = [
            'index' => $index,
            'body' => $body,
            'refresh' => 'true',
        ];

        $this->elasticsearchClient->getClient()->index($request);
    }

    public function bulkCreate(array $items, string $index, array $groups = []): void
    {
        $params = [];
        foreach ($items as $i => $item) {
            if (0 === $i % 100) {
                echo '.';
            }

            $normalizedItem = $this->normalizer->normalize($item, 'array', $this->getNormalizationContext($groups));

            $params[] = [
                'index' => [
                    '_index' => $index,
                    '_id' => method_exists($item, 'getId') ? $item->getId() : null,
                ],
            ];
            $params[] = $normalizedItem;
        }

        $request = [
            'index' => $index,
            'body' => $params,
            'refresh' => 'true',
        ];

        $this->elasticsearchClient->getClient()->bulk($request);
    }

    public function getItemById($id, string $index, string $denormalizeToClass): mixed
    {
        $documents = $this->elasticsearchClient->getClient()->search([
            'index' => $index,
            'body' => ['query' => ['term' => ['id' => $id]]],
        ]);

        if (1 !== $documents['hits']['total']['value']) {
            return null;
        }

        $data = $documents['hits']['hits'][0]['_source'];
        $data['id'] = $documents['hits']['hits'][0]['_id'];

        return $this->denormalizer->denormalize($data, $denormalizeToClass);
    }

    public function getItemByQuery(string $index, string $denormalizeToClass, array $body = []): mixed
    {
        $documents = $this->search([
            'index' => $index,
            'body' => $body,
        ]);

        if (1 !== $documents['hits']['total']['value']) {
            return null;
        }

        $data = $documents['hits']['hits'][0]['_source'];
        $data['id'] = $documents['hits']['hits'][0]['_id'];

        return $this->denormalizer->denormalize($data, $denormalizeToClass, 'array');
    }

    public function updateItem($id, $item, string $index, array $groups = []): void
    {
        $body = $this->normalizer->normalize($item, 'array', $this->getNormalizationContext($groups));

        $request = [
            'index' => $index,
            'id' => (string) $id,
            'body' => ['doc' => $body],
            'refresh' => 'true',
            'retry_on_conflict' => 1,
        ];

        $this->elasticsearchClient->getClient()->update($request);
    }

    public function getCollection(string $index, string $denormalizeToClass, array $body = [], $limit = 20, $offset = 0): array
    {
        $documents = $this->search([
            'index' => $index,
            'from' => $offset,
            'size' => $limit,
            'body' => $body,
        ]);

        $results = [];
        foreach ($documents['hits']['hits'] as $document) {
            $document['_source']['id'] = $document['_id'];
            $results[] = $this->denormalizer->denormalize($document['_source'], $denormalizeToClass, 'elasticsearch', [AbstractNormalizer::ALLOW_EXTRA_ATTRIBUTES => true]);
        }

        return $results;
    }

    public function countCollection(string $index, array $body = []): int
    {
        // A search without hits gives the exact total and accepts the same body as getCollection().
        $documents = $this->search([
            'index' => $index,
            'size' => 0,
            'track_total_hits' => true,
            'body' => $body,
        ]);

        return (int) $documents['hits']['total']['value'];
    }

    /**
     * Runs a search. If the server does not permit the optional exact checks of
     * the search body (see ElasticsearchExactMatchQuery), runs the search again
     * with no exact checks, so the read does not fail on such a server. A body
     * with required exact checks is not sent again: its error goes to the caller.
     *
     * @param array<string, mixed> $request
     */
    private function search(array $request): mixed
    {
        $client = $this->elasticsearchClient->getClient();

        try {
            return $client->search($request);
        } catch (ClientResponseException $exception) {
            $body = $request['body'] ?? [];

            if (!ElasticsearchExactMatchQuery::hasOptionalExactChecks($body) || !ElasticsearchExactMatchQuery::isRejectedByServer($exception)) {
                throw $exception;
            }

            $request['body'] = ElasticsearchExactMatchQuery::removeOptionalExactChecks($body);
        }

        return $client->search($request);
    }
}
