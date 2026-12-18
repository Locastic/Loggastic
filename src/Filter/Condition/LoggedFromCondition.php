<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Filter\Condition;

/**
 * Only the logs from this time or later. Stored timestamps have a precision of
 * one second.
 */
final class LoggedFromCondition implements ActivityLogConditionInterface
{
    private readonly \DateTimeImmutable $loggedFrom;

    public function __construct(\DateTimeInterface $loggedFrom)
    {
        $this->loggedFrom = \DateTimeImmutable::createFromInterface($loggedFrom);
    }

    public function getLoggedFrom(): \DateTimeImmutable
    {
        return $this->loggedFrom;
    }
}
