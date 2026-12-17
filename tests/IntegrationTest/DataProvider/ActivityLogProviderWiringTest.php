<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\IntegrationTest\DataProvider;

use Locastic\Loggastic\DataProvider\ActivityLogProvider;
use Locastic\Loggastic\DataProvider\ActivityLogProviderInterface;
use Locastic\Loggastic\DataProvider\FilterableActivityLogProvider;
use Locastic\Loggastic\DataProvider\FilterableActivityLogProviderInterface;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Tests\Fixtures\App\DataProvider\CountingActivityLogProvider;
use Locastic\Loggastic\Tests\Fixtures\App\DataProvider\OlderInterfaceActivityLogProvider;
use Locastic\Loggastic\Tests\Fixtures\App\Model\DummyProduct;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * An application can decorate ActivityLogProviderInterface to limit what a user
 * reads, for example to the logs of one tenant. The reads by filter must go
 * through such a decorator, and never around it. A decorator that an application
 * wrote before the reads by filter must stay valid.
 */
final class ActivityLogProviderWiringTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();

        $_SERVER['APP_ENV'] = 'test';
    }

    public function testTheReadsByFilterGoToTheProviderOfTheBundle(): void
    {
        $container = $this->bootEnvironment('in_memory_storage');

        $provider = $container->get(FilterableActivityLogProviderInterface::class);

        self::assertInstanceOf(FilterableActivityLogProvider::class, $provider);
        self::assertInstanceOf(ActivityLogProvider::class, $container->get(ActivityLogProviderInterface::class));
        self::assertSame(0, $provider->countActivityLogsByFilter(DummyProduct::class, new ActivityLogFilter(action: 'Edited')));
    }

    public function testADecoratorOfTheProviderInterfaceAlsoGetsTheReadsByFilter(): void
    {
        $container = $this->bootEnvironment('decorated_provider');

        $decorator = $container->get(ActivityLogProviderInterface::class);
        $provider = $container->get(FilterableActivityLogProviderInterface::class);

        self::assertInstanceOf(CountingActivityLogProvider::class, $decorator);

        self::assertSame([], $provider->getActivityLogsByFilter(DummyProduct::class, new ActivityLogFilter(action: 'Edited')));
        self::assertSame(0, $provider->countActivityLogsByFilter(DummyProduct::class, new ActivityLogFilter(action: 'Edited')));
        self::assertSame([], $provider->getActivityLogsByClass(DummyProduct::class));
        self::assertSame([], $provider->getActivityLogsByClassAndId(DummyProduct::class, 15));
        self::assertSame(4, $decorator->reads);
    }

    public function testADecoratorWithOnlyTheOlderInterfaceStaysValid(): void
    {
        $container = $this->bootEnvironment('older_decorated_provider');

        $decorator = $container->get(ActivityLogProviderInterface::class);
        $provider = $container->get(FilterableActivityLogProviderInterface::class);

        self::assertInstanceOf(OlderInterfaceActivityLogProvider::class, $decorator);

        self::assertSame([], $provider->getActivityLogsByClass(DummyProduct::class));
        self::assertSame([], $provider->getActivityLogsByClassAndId(DummyProduct::class, 15));
        self::assertSame(2, $decorator->reads);
    }

    public function testAReadByFilterNeverGoesAroundADecoratorWithOnlyTheOlderInterface(): void
    {
        $container = $this->bootEnvironment('older_decorated_provider');

        $provider = $container->get(FilterableActivityLogProviderInterface::class);

        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage(OlderInterfaceActivityLogProvider::class);

        $provider->getActivityLogsByFilter(DummyProduct::class, new ActivityLogFilter(action: 'Edited'));
    }

    private function bootEnvironment(string $environment): ContainerInterface
    {
        $_SERVER['APP_ENV'] = $environment;

        self::bootKernel(['environment' => $environment]);

        return self::getContainer();
    }
}
