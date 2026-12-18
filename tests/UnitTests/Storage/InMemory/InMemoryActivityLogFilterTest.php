<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Storage\InMemory;

use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;
use Locastic\Loggastic\Storage\InMemory\InMemoryActivityLogStorage;
use Locastic\Loggastic\Tests\Storage\ActivityLogStorageSortTestTrait;
use Locastic\Loggastic\Tests\Storage\FilterableActivityLogStorageTestTrait;
use Locastic\Loggastic\Tests\Storage\UnknownCondition;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Storage\InMemory\Condition\InMemoryActionConditionApplier
 * @covers \Locastic\Loggastic\Storage\InMemory\Condition\InMemoryLoggedBeforeConditionApplier
 * @covers \Locastic\Loggastic\Storage\InMemory\Condition\InMemoryLoggedFromConditionApplier
 * @covers \Locastic\Loggastic\Storage\InMemory\Condition\InMemoryObjectIdConditionApplier
 * @covers \Locastic\Loggastic\Storage\InMemory\Condition\InMemoryUserFieldConditionApplier
 * @covers \Locastic\Loggastic\Storage\InMemory\InMemoryActivityLogStorage
 */
final class InMemoryActivityLogFilterTest extends TestCase
{
    use ActivityLogStorageSortTestTrait;
    use FilterableActivityLogStorageTestTrait;

    protected function setUp(): void
    {
        $this->setUpFilterableStorage();
    }

    protected function createEmptyStorage(): FilterableActivityLogStorageInterface
    {
        return new InMemoryActivityLogStorage();
    }

    /**
     * The storage checks the conditions before it reads the logs, so the read
     * stops in the same way for a class with logs and for a class with no logs.
     */
    public function testAConditionThatTheStorageDoesNotKnowStopsTheReadOfAClassWithNoLogs(): void
    {
        $this->expectException(FilterNotSupportedException::class);

        $this->storage->countByFilter(\stdClass::class, (new ActivityLogFilter())->with(new UnknownCondition()));
    }

    /**
     * The check of a negative limit is only for the read by filter. The two
     * older reads are released, so they keep the limit of the caller as it is.
     */
    public function testTheOlderReadsDoNotStopForANegativeLimit(): void
    {
        // array_slice() reads a negative length as a position from the end
        self::assertCount(5, $this->storage->findByClass(self::LOGGED_CLASS, [], -1));
        self::assertCount(2, $this->storage->findByClassAndObjectId(self::LOGGED_CLASS, '15', [], -1));
    }

    public function testTheOlderReadsDoNotStopForANegativeOffset(): void
    {
        // array_slice() reads a negative offset as a position from the end
        self::assertCount(1, $this->storage->findByClass(self::LOGGED_CLASS, [], 20, -1));
        self::assertCount(1, $this->storage->findByClassAndObjectId(self::LOGGED_CLASS, '15', [], 20, -1));
    }
}
