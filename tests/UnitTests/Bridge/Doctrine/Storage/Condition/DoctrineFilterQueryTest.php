<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Bridge\Doctrine\Storage\Condition;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Types;
use Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineFilterQuery;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineFilterQuery
 */
final class DoctrineFilterQueryTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    protected function tearDown(): void
    {
        $this->connection->close();
    }

    public function testEachParameterGetsItsOwnName(): void
    {
        $queryBuilder = $this->connection->createQueryBuilder();
        $query = new DoctrineFilterQuery($queryBuilder, $this->connection);

        $first = $query->createParameter('acme');
        $second = $query->createParameter('other');

        self::assertNotSame($first, $second);
        self::assertSame(
            [ltrim($first, ':') => 'acme', ltrim($second, ':') => 'other'],
            $queryBuilder->getParameters()
        );
    }

    public function testAParameterCanHaveADbalType(): void
    {
        $queryBuilder = $this->connection->createQueryBuilder();
        $query = new DoctrineFilterQuery($queryBuilder, $this->connection);

        $placeholder = $query->createParameter(new \DateTimeImmutable('2026-07-03 11:00:00', new \DateTimeZone('UTC')), Types::DATETIME_IMMUTABLE);

        self::assertSame(Types::DATETIME_IMMUTABLE, $queryBuilder->getParameterType(ltrim($placeholder, ':')));
    }

    /**
     * A condition can only make the result smaller: an OR inside its SQL does
     * not reach the class condition or the SQL of another condition. The
     * query object uses DBAL for this, so the case runs with each DBAL version
     * of the CI.
     */
    public function testAnOrInsideTheSqlOfAConditionStaysInsideIt(): void
    {
        $this->connection->executeStatement('CREATE TABLE logs (object_class TEXT, action TEXT, object_id TEXT)');
        $this->connection->executeStatement("INSERT INTO logs VALUES ('Product', 'Edited', '15'), ('Product', 'Created', '16'), ('Category', 'Edited', '15')");

        $queryBuilder = $this->connection->createQueryBuilder()
            ->select('object_class', 'action', 'object_id')
            ->from('logs')
            ->where('object_class = :objectClass')
            ->setParameter('objectClass', 'Product');
        $query = new DoctrineFilterQuery($queryBuilder, $this->connection);

        $query->andWhere("action = 'Deleted' OR 1 = 1");
        $query->andWhere('object_id = '.$query->createParameter('15').' OR 1 = 0');

        self::assertSame(
            [['object_class' => 'Product', 'action' => 'Edited', 'object_id' => '15']],
            $queryBuilder->executeQuery()->fetchAllAssociative()
        );
    }

    public function testItGivesTheDatabasePlatform(): void
    {
        $query = new DoctrineFilterQuery($this->connection->createQueryBuilder(), $this->connection);

        self::assertInstanceOf(SQLitePlatform::class, $query->getPlatform());
    }
}
