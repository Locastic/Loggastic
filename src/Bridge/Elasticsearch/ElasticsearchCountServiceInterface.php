<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Elasticsearch;

/**
 * Counts the documents of an index that match a search body.
 */
interface ElasticsearchCountServiceInterface
{
    /**
     * @param array<string, mixed> $body search body, for example a query and runtime mappings
     */
    public function countCollection(string $index, array $body = []): int;
}
