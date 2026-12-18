<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\IntegrationTest\Bridge\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Tools\DsnParser;
use Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineActivityLogStorage;
use Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineStorageInitializer;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;
use Locastic\Loggastic\Tests\Storage\ActivityLogStorageSortTestTrait;
use Locastic\Loggastic\Tests\Storage\FilterableActivityLogStorageTestTrait;
use PHPUnit\Framework\TestCase;

/**
 * Runs the shared filter cases against the Doctrine storage.
 *
 * The database is SQLite in memory. To run the cases on another database platform,
 * give its URL in the environment variable LOGGASTIC_TEST_DATABASE_URL, for example
 * "mysql://user:password@127.0.0.1:3306/database" or "postgresql://...". The CI
 * workflow "Doctrine platforms" does this for MySQL, MariaDB and PostgreSQL, because
 * each platform has its own SQL for the user condition.
 *
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineActionConditionApplier
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineFilterQuery
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineLoggedBeforeConditionApplier
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineLoggedFromConditionApplier
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineObjectIdConditionApplier
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineUserFieldConditionApplier
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineActivityLogStorage
 */
final class DoctrineActivityLogFilterTest extends TestCase
{
    use ActivityLogStorageSortTestTrait;
    use FilterableActivityLogStorageTestTrait;

    private const DATABASE_URL_VARIABLE = 'LOGGASTIC_TEST_DATABASE_URL';
    private const TABLE = 'loggastic_filter_test_activity_log';

    private ?Connection $connection = null;

    protected function setUp(): void
    {
        $this->setUpFilterableStorage();
    }

    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    protected function createEmptyStorage(): FilterableActivityLogStorageInterface
    {
        $this->connection = self::createConnection();
        $this->connection->executeStatement('DROP TABLE IF EXISTS '.self::TABLE);
        (new DoctrineStorageInitializer($this->connection, self::TABLE))->initializeActivityLogStorage(self::LOGGED_CLASS);

        return new DoctrineActivityLogStorage($this->connection, self::TABLE);
    }

    protected function comparesLetterCase(): bool
    {
        return !$this->connection?->getDatabasePlatform() instanceof AbstractMySQLPlatform;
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

    private static function createConnection(): Connection
    {
        $url = getenv(self::DATABASE_URL_VARIABLE);

        if (false === $url || '' === $url) {
            return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        }

        $dsnParser = new DsnParser(['mysql' => 'pdo_mysql', 'mariadb' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite']);

        return DriverManager::getConnection($dsnParser->parse($url));
    }
}
