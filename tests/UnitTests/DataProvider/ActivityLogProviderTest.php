<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\DataProvider;

use Locastic\Loggastic\DataProvider\ActivityLogProvider;
use Locastic\Loggastic\DataProvider\ActivityLogProviderInterface;
use Locastic\Loggastic\DataProvider\FilterableActivityLogProviderInterface;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Output\ActivityLog;
use Locastic\Loggastic\Storage\ActivityLogStorageInterface;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\DataProvider\ActivityLogProvider
 */
final class ActivityLogProviderTest extends TestCase
{
    public function testItImplementsBothProviderInterfaces(): void
    {
        $provider = new ActivityLogProvider($this->createMock(ActivityLogStorageInterface::class));

        self::assertInstanceOf(ActivityLogProviderInterface::class, $provider);
        self::assertInstanceOf(FilterableActivityLogProviderInterface::class, $provider);
    }

    public function testItReadsFilteredLogsFromTheStorage(): void
    {
        $filter = new ActivityLogFilter(action: 'Edited');
        $log = new ActivityLog();

        $storage = $this->createMock(FilterableActivityLogStorageInterface::class);
        $storage->expects(self::once())
            ->method('findByFilter')
            ->with('Some\Class', $filter, ['loggedAt' => 'desc'], 10, 30)
            ->willReturn([$log]);

        $logs = (new ActivityLogProvider($storage))->getActivityLogsByFilter('Some\Class', $filter, ['loggedAt' => 'desc'], 10, 30);

        self::assertSame([$log], $logs);
    }

    public function testItCountsFilteredLogsInTheStorage(): void
    {
        $filter = new ActivityLogFilter(action: 'Edited');

        $storage = $this->createMock(FilterableActivityLogStorageInterface::class);
        $storage->expects(self::once())
            ->method('countByFilter')
            ->with('Some\Class', $filter)
            ->willReturn(42);

        self::assertSame(42, (new ActivityLogProvider($storage))->countActivityLogsByFilter('Some\Class', $filter));
    }

    public function testReadingFilteredLogsFromAStorageWithoutFiltersFailsWithInstructions(): void
    {
        $provider = new ActivityLogProvider($this->createMock(ActivityLogStorageInterface::class));

        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage(FilterableActivityLogStorageInterface::class);

        $provider->getActivityLogsByFilter('Some\Class', new ActivityLogFilter());
    }

    public function testCountingFilteredLogsInAStorageWithoutFiltersFailsWithInstructions(): void
    {
        $provider = new ActivityLogProvider($this->createMock(ActivityLogStorageInterface::class));

        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage(FilterableActivityLogStorageInterface::class);

        $provider->countActivityLogsByFilter('Some\Class', new ActivityLogFilter());
    }
}
