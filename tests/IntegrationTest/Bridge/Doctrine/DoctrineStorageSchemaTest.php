<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\IntegrationTest\Bridge\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineStorageInitializer;
use Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineStorageSchemaListener;
use PHPUnit\Framework\TestCase;

/**
 * The Doctrine schema tools (doctrine:schema:update, doctrine:migrations:diff, make:migration) must know the two
 * storage tables. Otherwise they generate DROP TABLE for them, and all activity logs are deleted.
 *
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineStorageInitializer
 * @covers \Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineStorageSchemaListener
 */
final class DoctrineStorageSchemaTest extends TestCase
{
    private const ACTIVITY_LOG_TABLE = 'loggastic_activity_log';
    private const CURRENT_DATA_TRACKER_TABLE = 'loggastic_current_data_tracker';

    private Connection $connection;
    private DoctrineStorageInitializer $initializer;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->initializer = new DoctrineStorageInitializer($this->connection);
    }

    public function testItAddsBothTablesToTheSchema(): void
    {
        $schema = $this->createEmptySchema();

        $this->initializer->configureSchema($schema, $this->connection);

        self::assertTrue($schema->hasTable(self::ACTIVITY_LOG_TABLE));
        self::assertTrue($schema->hasTable(self::CURRENT_DATA_TRACKER_TABLE));
    }

    public function testTheSchemaToolsKeepTheTablesThatTheCommandCreated(): void
    {
        $this->initializer->initializeActivityLogStorage('Some\Class');
        $this->initializer->initializeCurrentDataTrackerStorage('Some\Class');

        $schema = $this->createEmptySchema();
        $this->initializer->configureSchema($schema, $this->connection);

        self::assertSame([], $this->getSchemaChangeSql($schema));
    }

    public function testTheSchemaToolsCreateMissingTables(): void
    {
        $schema = $this->createEmptySchema();
        $this->initializer->configureSchema($schema, $this->connection);

        $sql = implode("\n", $this->getSchemaChangeSql($schema));

        self::assertStringContainsString('CREATE TABLE '.self::ACTIVITY_LOG_TABLE.' ', $sql);
        self::assertStringContainsString('CREATE TABLE '.self::CURRENT_DATA_TRACKER_TABLE.' ', $sql);
    }

    public function testTheCommandSkipsTablesThatTheSchemaToolsCreated(): void
    {
        $schema = $this->createEmptySchema();
        $this->initializer->configureSchema($schema, $this->connection);

        foreach ($this->getSchemaChangeSql($schema) as $sql) {
            $this->connection->executeStatement($sql);
        }

        self::assertFalse($this->initializer->initializeActivityLogStorage('Some\Class'));
        self::assertFalse($this->initializer->initializeCurrentDataTrackerStorage('Some\Class'));
    }

    public function testItKeepsATableThatIsAlreadyInTheSchema(): void
    {
        $schema = $this->createEmptySchema();
        $schema->createTable(self::ACTIVITY_LOG_TABLE)->addColumn('id', Types::INTEGER);

        $this->initializer->configureSchema($schema, $this->connection);

        self::assertCount(1, $schema->getTable(self::ACTIVITY_LOG_TABLE)->getColumns());
        self::assertTrue($schema->hasTable(self::CURRENT_DATA_TRACKER_TABLE));
    }

    public function testItIgnoresTheSchemaOfAnotherConnection(): void
    {
        $schema = $this->createEmptySchema();

        $this->initializer->configureSchema($schema, DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));

        self::assertFalse($schema->hasTable(self::ACTIVITY_LOG_TABLE));
        self::assertFalse($schema->hasTable(self::CURRENT_DATA_TRACKER_TABLE));
    }

    public function testItRespectsTheSchemaFilterOfTheConnection(): void
    {
        // A project can hide tables from the schema tools with doctrine.dbal.schema_filter.
        // A hidden table must not come back in the schema, or each migration diff would create it again.
        $this->connection->getConfiguration()->setSchemaAssetsFilter(
            static fn ($assetName): bool => !str_starts_with(\is_string($assetName) ? $assetName : $assetName->getName(), 'loggastic_activity'),
        );

        $schema = $this->createEmptySchema();
        $this->initializer->configureSchema($schema, $this->connection);

        self::assertFalse($schema->hasTable(self::ACTIVITY_LOG_TABLE));
        self::assertTrue($schema->hasTable(self::CURRENT_DATA_TRACKER_TABLE));
    }

    public function testTheListenerAddsTheTablesToTheSchemaOfTheOrm(): void
    {
        $schema = $this->createEmptySchema();

        (new DoctrineStorageSchemaListener($this->initializer))->postGenerateSchema(
            new GenerateSchemaEventArgs($this->createEntityManager($this->connection), $schema),
        );

        self::assertTrue($schema->hasTable(self::ACTIVITY_LOG_TABLE));
        self::assertTrue($schema->hasTable(self::CURRENT_DATA_TRACKER_TABLE));
    }

    public function testTheListenerIgnoresAnEntityManagerOfAnotherConnection(): void
    {
        $schema = $this->createEmptySchema();
        $otherConnection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        (new DoctrineStorageSchemaListener($this->initializer))->postGenerateSchema(
            new GenerateSchemaEventArgs($this->createEntityManager($otherConnection), $schema),
        );

        self::assertFalse($schema->hasTable(self::ACTIVITY_LOG_TABLE));
    }

    /**
     * Creates the schema the same way as the SchemaTool of the ORM.
     */
    private function createEmptySchema(): Schema
    {
        return new Schema([], [], $this->connection->createSchemaManager()->createSchemaConfig());
    }

    /**
     * @return list<string> the SQL that a migration diff generates to change the database to the given schema
     */
    private function getSchemaChangeSql(Schema $toSchema): array
    {
        $schemaManager = $this->connection->createSchemaManager();
        $diff = $schemaManager->createComparator()->compareSchemas($schemaManager->introspectSchema(), $toSchema);

        return $this->connection->getDatabasePlatform()->getAlterSchemaSQL($diff);
    }

    private function createEntityManager(Connection $connection): EntityManagerInterface
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        return $entityManager;
    }
}
