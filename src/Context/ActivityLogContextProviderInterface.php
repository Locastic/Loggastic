<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Context;

/**
 * Supplies additional data that is saved with each activity log (for example
 * the IP address, a tenant identifier or a correlation ID).
 *
 * Implementations are called in the process that triggers the log, before the
 * message is dispatched, so the request and the security token are available
 * even when logs are saved async.
 */
interface ActivityLogContextProviderInterface
{
    /**
     * @return array<string, mixed> JSON-serializable data, keyed by name
     */
    public function getContext(): array;
}
