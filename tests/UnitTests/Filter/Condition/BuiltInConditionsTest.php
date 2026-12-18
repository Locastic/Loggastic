<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Filter\Condition;

use Locastic\Loggastic\Filter\Condition\ActionCondition;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\LoggedBeforeCondition;
use Locastic\Loggastic\Filter\Condition\LoggedFromCondition;
use Locastic\Loggastic\Filter\Condition\ObjectIdCondition;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Filter\Condition\ActionCondition
 * @covers \Locastic\Loggastic\Filter\Condition\LoggedBeforeCondition
 * @covers \Locastic\Loggastic\Filter\Condition\LoggedFromCondition
 * @covers \Locastic\Loggastic\Filter\Condition\ObjectIdCondition
 */
final class BuiltInConditionsTest extends TestCase
{
    public function testTheObjectIdIsKeptAsText(): void
    {
        $uuid = new class implements \Stringable {
            public function __toString(): string
            {
                return '0196f3b2-7c3a-7e11-9d7e-2f1f6c1b8a55';
            }
        };

        self::assertInstanceOf(ActivityLogConditionInterface::class, new ObjectIdCondition('15'));
        self::assertSame('15', (new ObjectIdCondition(15))->getObjectId());
        self::assertSame('15-b', (new ObjectIdCondition('15-b'))->getObjectId());
        self::assertSame('0196f3b2-7c3a-7e11-9d7e-2f1f6c1b8a55', (new ObjectIdCondition($uuid))->getObjectId());
    }

    public function testTheActionIsKeptAsItIs(): void
    {
        self::assertInstanceOf(ActivityLogConditionInterface::class, new ActionCondition('Edited'));
        self::assertSame('Created by import', (new ActionCondition('Created by import'))->getAction());
        self::assertSame('', (new ActionCondition(''))->getAction());
    }

    public function testALaterChangeOfAGivenDateDoesNotChangeTheCondition(): void
    {
        $date = new \DateTime('2026-07-03 00:00:00', new \DateTimeZone('UTC'));

        $loggedFrom = new LoggedFromCondition($date);
        $loggedBefore = new LoggedBeforeCondition($date);
        $date->modify('+1 year');

        self::assertInstanceOf(ActivityLogConditionInterface::class, $loggedFrom);
        self::assertInstanceOf(ActivityLogConditionInterface::class, $loggedBefore);
        self::assertSame('2026-07-03', $loggedFrom->getLoggedFrom()->format('Y-m-d'));
        self::assertSame('2026-07-03', $loggedBefore->getLoggedBefore()->format('Y-m-d'));
    }

    public function testTheDateKeepsItsTimezone(): void
    {
        $date = new \DateTimeImmutable('2026-07-06 12:00:00', new \DateTimeZone('+02:00'));

        self::assertSame('2026-07-06T12:00:00+02:00', (new LoggedFromCondition($date))->getLoggedFrom()->format(\DATE_ATOM));
        self::assertSame('2026-07-06T12:00:00+02:00', (new LoggedBeforeCondition($date))->getLoggedBefore()->format(\DATE_ATOM));
    }
}
