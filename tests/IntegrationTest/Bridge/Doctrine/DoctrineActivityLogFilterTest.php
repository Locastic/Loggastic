<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\IntegrationTest\Bridge\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineActivityLogStorage;
use Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineStorageInitializer;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;
use Locastic\Loggastic\Tests\Storage\ActivityLogStorageSortTestTrait;
use Locastic\Loggastic\Tests\Storage\FilterableActivityLogStorageTestTrait;
use PHPUnit\Framework\TestCase;

/**
 * Runs the shared filter cases against the Doctrine storage on SQLite.
 *
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineActivityLogStorage
 */
final class DoctrineActivityLogFilterTest extends TestCase
{
    use ActivityLogStorageSortTestTrait;
    use FilterableActivityLogStorageTestTrait;

    protected function setUp(): void
    {
        $this->setUpFilterableStorage();
    }

    protected function createEmptyStorage(): FilterableActivityLogStorageInterface
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        (new DoctrineStorageInitializer($connection))->initializeActivityLogStorage(self::LOGGED_CLASS);

        return new DoctrineActivityLogStorage($connection);
    }

    public function testUserFilterOnAPlatformWithoutSupportFailsWithAClearMessage(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new OraclePlatform());
        $connection->method('createQueryBuilder')->willReturnCallback(static fn (): QueryBuilder => new QueryBuilder($connection));

        $storage = new DoctrineActivityLogStorage($connection);

        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage('OraclePlatform');

        $storage->findByFilter(self::LOGGED_CLASS, new ActivityLogFilter(user: ['username' => 'ana']));
    }
}
