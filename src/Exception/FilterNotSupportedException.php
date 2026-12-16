<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Exception;

use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;

/**
 * Thrown when the configured storage cannot read or count activity logs by filter,
 * or cannot apply one of the conditions of a filter.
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
}
