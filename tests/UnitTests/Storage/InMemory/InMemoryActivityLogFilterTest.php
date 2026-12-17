<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Storage\InMemory;

use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;
use Locastic\Loggastic\Storage\InMemory\InMemoryActivityLogStorage;
use Locastic\Loggastic\Tests\Storage\ActivityLogStorageSortTestTrait;
use Locastic\Loggastic\Tests\Storage\FilterableActivityLogStorageTestTrait;
use PHPUnit\Framework\TestCase;

/**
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
}
