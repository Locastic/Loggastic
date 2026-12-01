<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Message;

/**
 * Implemented by activity log messages that carry additional context data
 * (IP address, user agent, impersonator, custom data) to the saved log.
 */
interface ContextAwareActivityLogMessageInterface
{
    /**
     * @return array<string, mixed>|null
     */
    public function getContext(): ?array;

    /**
     * @param array<string, mixed>|null $context
     */
    public function setContext(?array $context): void;
}
