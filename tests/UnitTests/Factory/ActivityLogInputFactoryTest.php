<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Factory;

use Locastic\Loggastic\Factory\ActivityLogInputFactory;
use Locastic\Loggastic\Message\ActivityLogMessageInterface;
use Locastic\Loggastic\Message\DeleteActivityLogMessage;
use Locastic\Loggastic\Model\ContextAwareLogInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Factory\ActivityLogInputFactory
 */
final class ActivityLogInputFactoryTest extends TestCase
{
    public function testItCopiesTheContextOfTheMessage(): void
    {
        $message = new DeleteActivityLogMessage('15', 'Some\Class');
        $message->setContext(['ipAddress' => '203.0.113.7']);

        $activityLog = (new ActivityLogInputFactory())->createFromActivityLogMessage($message);

        self::assertInstanceOf(ContextAwareLogInterface::class, $activityLog);
        self::assertSame(['ipAddress' => '203.0.113.7'], $activityLog->getContext());
        self::assertSame('15', $activityLog->getObjectId());
        self::assertSame('Some\Class', $activityLog->getObjectClass());
    }

    public function testItAcceptsMessagesThatAreNotContextAware(): void
    {
        $message = $this->createMock(ActivityLogMessageInterface::class);
        $message->method('getActionName')->willReturn('Deleted');
        $message->method('getClassName')->willReturn('Some\Class');
        $message->method('getObjectId')->willReturn('15');

        $activityLog = (new ActivityLogInputFactory())->createFromActivityLogMessage($message);

        self::assertInstanceOf(ContextAwareLogInterface::class, $activityLog);
        self::assertNull($activityLog->getContext());
    }
}
