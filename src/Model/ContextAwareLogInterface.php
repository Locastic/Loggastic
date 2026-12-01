<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Model;

/**
 * Implemented by activity log models that hold additional context data
 * (IP address, user agent, impersonator, custom data).
 */
interface ContextAwareLogInterface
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
