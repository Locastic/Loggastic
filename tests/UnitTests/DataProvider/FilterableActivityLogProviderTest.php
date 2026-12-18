<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\DataProvider;

use Locastic\Loggastic\DataProvider\ActivityLogProviderInterface;
use Locastic\Loggastic\DataProvider\FilterableActivityLogProvider;
use Locastic\Loggastic\DataProvider\FilterableActivityLogProviderInterface;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Output\ActivityLog;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\DataProvider\FilterableActivityLogProvider
 */
final class FilterableActivityLogProviderTest extends TestCase
{
    public function testItSendsEachReadToTheActivityLogProvider(): void
    {
        $filter = new ActivityLogFilter(action: 'Edited');
        $logs = [new ActivityLog()];

        $inner = $this->createMock(FilterableActivityLogProviderInterface::class);
        $inner->expects(self::once())->method('getActivityLogsByClass')->with('App\Product', ['loggedAt' => 'desc'], 5, 10)->willReturn($logs);
        $inner->expects(self::once())->method('getActivityLogsByClassAndId')->with('App\Product', 15, ['loggedAt' => 'asc'], 6, 12)->willReturn($logs);
        $inner->expects(self::once())->method('getActivityLogsByFilter')->with('App\Product', $filter, ['action' => 'asc'], 7, 14)->willReturn($logs);
        $inner->expects(self::once())->method('countActivityLogsByFilter')->with('App\Product', $filter)->willReturn(3);

        $provider = new FilterableActivityLogProvider($inner);

        self::assertSame($logs, $provider->getActivityLogsByClass('App\Product', ['loggedAt' => 'desc'], 5, 10));
        self::assertSame($logs, $provider->getActivityLogsByClassAndId('App\Product', 15, ['loggedAt' => 'asc'], 6, 12));
        self::assertSame($logs, $provider->getActivityLogsByFilter('App\Product', $filter, ['action' => 'asc'], 7, 14));
        self::assertSame(3, $provider->countActivityLogsByFilter('App\Product', $filter));
    }

    public function testTheOlderReadsGoThroughAProviderThatCannotReadByFilter(): void
    {
        $logs = [new ActivityLog()];

        $inner = $this->createMock(ActivityLogProviderInterface::class);
        $inner->expects(self::once())->method('getActivityLogsByClass')->with('App\Product', [], 20, 0)->willReturn($logs);
        $inner->expects(self::once())->method('getActivityLogsByClassAndId')->with('App\Product', 15, [], 20, 0)->willReturn($logs);

        $provider = new FilterableActivityLogProvider($inner);

        self::assertSame($logs, $provider->getActivityLogsByClass('App\Product'));
        self::assertSame($logs, $provider->getActivityLogsByClassAndId('App\Product', 15));
    }

    /**
     * @dataProvider provideReadsByFilter
     */
    public function testAReadByFilterNeverGoesAroundAProviderThatCannotReadByFilter(callable $read): void
    {
        $inner = $this->createMock(ActivityLogProviderInterface::class);
        $inner->expects(self::never())->method(self::anything());

        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage('cannot read activity logs by filter. Implement "'.FilterableActivityLogProviderInterface::class.'" in the provider.');

        $read(new FilterableActivityLogProvider($inner));
    }

    public static function provideReadsByFilter(): iterable
    {
        yield 'read' => [static fn (FilterableActivityLogProvider $provider) => $provider->getActivityLogsByFilter('App\Product', new ActivityLogFilter(action: 'Edited'))];
        yield 'count' => [static fn (FilterableActivityLogProvider $provider) => $provider->countActivityLogsByFilter('App\Product', new ActivityLogFilter(action: 'Edited'))];
    }
}
