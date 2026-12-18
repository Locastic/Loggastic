<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Filter\Condition;

/**
 * Only the logs earlier than this time. Stored timestamps have a precision of
 * one second.
 */
final class LoggedBeforeCondition implements ActivityLogConditionInterface
{
    private readonly \DateTimeImmutable $loggedBefore;

    public function __construct(\DateTimeInterface $loggedBefore)
    {
        $this->loggedBefore = \DateTimeImmutable::createFromInterface($loggedBefore);
    }

    public function getLoggedBefore(): \DateTimeImmutable
    {
        return $this->loggedBefore;
    }
}
