<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Exception;

/**
 * Thrown when the storage was created by an older version and misses a field
 * that a newly enabled feature needs.
 */
final class OutdatedStorageSchemaException extends LoggasticException
{
    public static function missingColumn(string $table, string $column, ?\Throwable $previous = null): self
    {
        return new self(sprintf(
            'Column "%s" is missing in table "%s". Run: bin/console locastic:activity-logs:create-loggable-indexes',
            $column,
            $table
        ), 0, $previous);
    }
}
