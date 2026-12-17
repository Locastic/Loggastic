<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\DataProvider;

use Locastic\Loggastic\DataProvider\ActivityLogProvider;
use Locastic\Loggastic\DataProvider\ActivityLogProviderInterface;
use Locastic\Loggastic\DataProvider\FilterableActivityLogProviderInterface;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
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

    /**
     * Each storage treats a negative number in its own way: an error of the
     * server, all logs, or one log less.
     *
     * @dataProvider provideNegativeLimitsAndOffsets
     */
    public function testANegativeLimitOrOffsetNeverGoesToTheStorage(int $limit, int $offset, string $expectedMessage): void
    {
        $storage = $this->createMock(FilterableActivityLogStorageInterface::class);
        $storage->expects(self::never())->method('findByFilter');

        $this->expectException(InvalidActivityLogFilterException::class);
        $this->expectExceptionMessage($expectedMessage);

        (new ActivityLogProvider($storage))->getActivityLogsByFilter('Some\Class', new ActivityLogFilter(), [], $limit, $offset);
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function provideNegativeLimitsAndOffsets(): iterable
    {
        yield 'negative limit' => [-1, 0, 'The limit of a read by filter must be 0 or more, got -1.'];
        yield 'negative offset' => [20, -20, 'The offset of a read by filter must be 0 or more, got -20.'];
    }

    public function testALimitAndAnOffsetOfZeroGoToTheStorage(): void
    {
        $storage = $this->createMock(FilterableActivityLogStorageInterface::class);
        $storage->expects(self::once())->method('findByFilter')->with('Some\Class', self::anything(), [], 0, 0)->willReturn([]);

        self::assertSame([], (new ActivityLogProvider($storage))->getActivityLogsByFilter('Some\Class', new ActivityLogFilter(), [], 0, 0));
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
