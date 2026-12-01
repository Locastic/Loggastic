<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\EventListener;

use Locastic\Loggastic\Context\ActivityLogContextProviderInterface;
use Locastic\Loggastic\Event\PreDispatchActivityLogMessageEvent;
use Locastic\Loggastic\EventListener\ActivityLogContextListener;
use Locastic\Loggastic\Message\ActivityLogMessageInterface;
use Locastic\Loggastic\Message\DeleteActivityLogMessage;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\EventListener\ActivityLogContextListener
 */
final class ActivityLogContextListenerTest extends TestCase
{
    public function testItMergesTheDataOfAllProviders(): void
    {
        $message = new DeleteActivityLogMessage('15', 'Some\Class');

        $listener = new ActivityLogContextListener([
            $this->createProvider(['ipAddress' => '203.0.113.7', 'tenant' => 'first']),
            $this->createProvider(['tenant' => 'acme']),
        ]);
        $listener(PreDispatchActivityLogMessageEvent::create($message));

        self::assertSame(['ipAddress' => '203.0.113.7', 'tenant' => 'acme'], $message->getContext());
    }

    public function testDataAlreadySetOnTheMessageWins(): void
    {
        $message = new DeleteActivityLogMessage('15', 'Some\Class');
        $message->setContext(['tenant' => 'explicit']);

        $listener = new ActivityLogContextListener([$this->createProvider(['tenant' => 'acme', 'ipAddress' => '203.0.113.7'])]);
        $listener(PreDispatchActivityLogMessageEvent::create($message));

        self::assertSame(['tenant' => 'explicit', 'ipAddress' => '203.0.113.7'], $message->getContext());
    }

    public function testContextStaysNullWhenThereIsNoData(): void
    {
        $message = new DeleteActivityLogMessage('15', 'Some\Class');

        $listener = new ActivityLogContextListener([$this->createProvider([])]);
        $listener(PreDispatchActivityLogMessageEvent::create($message));

        self::assertNull($message->getContext());
    }

    public function testItIgnoresMessagesThatAreNotContextAware(): void
    {
        $provider = $this->createMock(ActivityLogContextProviderInterface::class);
        $provider->expects(self::never())->method('getContext');

        $listener = new ActivityLogContextListener([$provider]);
        $listener(PreDispatchActivityLogMessageEvent::create($this->createMock(ActivityLogMessageInterface::class)));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function createProvider(array $context): ActivityLogContextProviderInterface
    {
        $provider = $this->createMock(ActivityLogContextProviderInterface::class);
        $provider->method('getContext')->willReturn($context);

        return $provider;
    }
}
