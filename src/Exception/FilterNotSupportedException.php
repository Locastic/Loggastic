<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Exception;

use Locastic\Loggastic\DataProvider\FilterableActivityLogProviderInterface;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;

/**
 * Thrown when the configured storage, or a decorator of the activity log provider,
 * cannot read or count activity logs by filter, or when the storage cannot apply
 * one of the conditions of a filter.
 */
final class FilterNotSupportedException extends LoggasticException
{
    public static function forStorage(object $storage): self
    {
        return new self(sprintf(
            'The activity log storage "%s" cannot read activity logs by filter. Implement "%s" in the storage.',
            get_debug_type($storage),
            FilterableActivityLogStorageInterface::class
        ));
    }

    /**
     * For a decorator of the activity log provider that implements only
     * ActivityLogProviderInterface. A read by filter must not go around it.
     */
    public static function forProvider(object $provider): self
    {
        return new self(sprintf(
            'The activity log provider "%s" cannot read activity logs by filter. Implement "%s" in the provider. A read by filter goes through each decorator of the activity log provider.',
            get_debug_type($provider),
            FilterableActivityLogProviderInterface::class
        ));
    }

    /**
     * For an Elasticsearch server that does not permit the exact check of the
     * object ID, action and user conditions. Without that check the result
     * would have more logs than the filter asks for, so the read stops.
     */
    public static function forElasticsearchServer(\Throwable $previous): self
    {
        return new self(
            'The Elasticsearch server does not permit the exact check that a filter by object ID, action or user needs: a query on a runtime field with an inline script. To use these conditions, set "search.allow_expensive_queries" to true and permit inline scripts for runtime fields ("script.allowed_types", "script.allowed_contexts") on the server. A filter with only a date range works with no change.',
            0,
            $previous
        );
    }
}
