<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Doctrine\Storage\Condition;

use Doctrine\DBAL\Types\Types;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\LoggedBeforeCondition;

/**
 * The logged_at column holds UTC times with a precision of one second.
 *
 * @internal
 */
final class DoctrineLoggedBeforeConditionApplier implements DoctrineConditionApplierInterface
{
    public function apply(ActivityLogConditionInterface $condition, DoctrineFilterQuery $query): void
    {
        \assert($condition instanceof LoggedBeforeCondition);

        $loggedBefore = $condition->getLoggedBefore()->setTimezone(new \DateTimeZone('UTC'));

        $query->andWhere('logged_at < '.$query->createParameter($loggedBefore, Types::DATETIME_IMMUTABLE));
    }
}
