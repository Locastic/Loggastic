<?php

namespace Locastic\Loggastic\Tests\IntegrationTest\Bridge\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineActivityLogStorage;
use Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineCurrentDataTrackerStorage;
use Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineStorageInitializer;
use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Exception\OutdatedStorageSchemaException;
use Locastic\Loggastic\Model\Input\ActivityLogInput;
use Locastic\Loggastic\Model\Input\CurrentDataTrackerInput;
use PHPUnit\Framework\TestCase;

class DoctrineStorageTest extends TestCase
{
    private Connection $connection;
    private DoctrineStorageInitializer $initializer;
    private DoctrineActivityLogStorage $activityLogStorage;
    private DoctrineCurrentDataTrackerStorage $currentDataTrackerStorage;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->initializer = new DoctrineStorageInitializer($this->connection);
        $this->activityLogStorage = new DoctrineActivityLogStorage($this->connection);
        $this->currentDataTrackerStorage = new DoctrineCurrentDataTrackerStorage($this->connection);

        $this->initializer->initializeActivityLogStorage('Some\Class');
        $this->initializer->initializeCurrentDataTrackerStorage('Some\Class');
    }

    public function testInitializeReportsWhetherStorageWasCreated(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $initializer = new DoctrineStorageInitializer($connection);

        self::assertTrue($initializer->initializeActivityLogStorage('Some\Class'));
        self::assertFalse($initializer->initializeActivityLogStorage('Some\Class'));
        self::assertFalse($initializer->initializeActivityLogStorage('Another\Class'));

        self::assertTrue($initializer->initializeCurrentDataTrackerStorage('Some\Class'));
        self::assertFalse($initializer->initializeCurrentDataTrackerStorage('Some\Class'));
    }

    public function testActivityLogRoundTrip(): void
    {
        $this->activityLogStorage->save($this->createActivityLogInput(
            '15',
            'created',
            new \DateTime('2026-07-03 10:00:00', new \DateTimeZone('UTC')),
            '{"currentValues":{"title":"foo"}}',
            ['username' => 'paula'],
            'https://example.com/posts/15'
        ), 'Some\Class');

        $logs = $this->activityLogStorage->findByClassAndObjectId('Some\Class', 15);

        self::assertCount(1, $logs);

        $log = $logs[0];

        self::assertNotEmpty($log->getId());
        self::assertSame('created', $log->getAction());
        self::assertSame('15', $log->getObjectId());
        self::assertSame('Some\Class', $log->getObjectClass());
        self::assertSame('2026-07-03 10:00:00', $log->getLoggedAt()->format('Y-m-d H:i:s'));
        self::assertEquals(['currentValues' => ['title' => 'foo']], $log->getDataChanges());
        self::assertSame(['username' => 'paula'], $log->getUser());
        self::assertSame('https://example.com/posts/15', $log->getRequestUrl());
    }

    public function testActivityLogNullableFieldsRoundTrip(): void
    {
        $this->activityLogStorage->save($this->createActivityLogInput('15', 'created', new \DateTime()), 'Some\Class');

        $logs = $this->activityLogStorage->findByClassAndObjectId('Some\Class', 15);

        self::assertCount(1, $logs);
        self::assertNull($logs[0]->getDataChanges());
        self::assertNull($logs[0]->getUser());
        self::assertNull($logs[0]->getRequestUrl());
    }

    public function testActivityLogContextRoundTrip(): void
    {
        $input = $this->createActivityLogInput('15', 'created', new \DateTime());
        $input->setContext(['ipAddress' => '203.0.113.7', 'custom' => ['tenant' => 'acme']]);

        $this->activityLogStorage->save($input, 'Some\Class');
        $this->activityLogStorage->save($this->createActivityLogInput('16', 'created', new \DateTime()), 'Some\Class');

        self::assertEquals(
            ['ipAddress' => '203.0.113.7', 'custom' => ['tenant' => 'acme']],
            $this->activityLogStorage->findByClassAndObjectId('Some\Class', 15)[0]->getContext()
        );
        self::assertNull($this->activityLogStorage->findByClassAndObjectId('Some\Class', 16)[0]->getContext());
    }

    public function testTableWithoutContextColumnStillWorksForLogsWithoutContext(): void
    {
        [, $storage] = $this->createStorageWithLegacyTable();

        $storage->save($this->createActivityLogInput('15', 'created', new \DateTime()), 'Some\Class');

        $logs = $storage->findByClassAndObjectId('Some\Class', 15);

        self::assertCount(1, $logs);
        self::assertNull($logs[0]->getContext());
    }

    public function testSavingContextToTableWithoutContextColumnFailsWithInstructions(): void
    {
        [, $storage] = $this->createStorageWithLegacyTable();

        $input = $this->createActivityLogInput('15', 'created', new \DateTime());
        $input->setContext(['ipAddress' => '203.0.113.7']);

        $this->expectException(OutdatedStorageSchemaException::class);
        $this->expectExceptionMessage('locastic:activity-logs:create-loggable-indexes');

        $storage->save($input, 'Some\Class');
    }

    public function testInitializeAddsContextColumnToExistingTableAndKeepsLogs(): void
    {
        [$initializer, $storage] = $this->createStorageWithLegacyTable();

        $storage->save($this->createActivityLogInput('15', 'created', new \DateTime()), 'Some\Class');

        self::assertFalse($initializer->initializeActivityLogStorage('Some\Class'));
        // safe to run repeatedly
        self::assertFalse($initializer->initializeActivityLogStorage('Some\Class'));

        $input = $this->createActivityLogInput('15', 'edited', new \DateTime());
        $input->setContext(['ipAddress' => '203.0.113.7']);
        $storage->save($input, 'Some\Class');

        $logs = $storage->findByClassAndObjectId('Some\Class', 15);

        self::assertCount(2, $logs);
        self::assertNull($logs[0]->getContext());
        self::assertSame(['ipAddress' => '203.0.113.7'], $logs[1]->getContext());
    }

    public function testTimestampsAreNormalizedToUtc(): void
    {
        $this->activityLogStorage->save($this->createActivityLogInput(
            '15',
            'created',
            new \DateTime('2026-07-03 12:00:00', new \DateTimeZone('+02:00'))
        ), 'Some\Class');

        $logs = $this->activityLogStorage->findByClassAndObjectId('Some\Class', 15);

        self::assertSame('2026-07-03 10:00:00', $logs[0]->getLoggedAt()->format('Y-m-d H:i:s'));
    }

    public function testFindByClassFiltersSortsAndPaginates(): void
    {
        foreach ([['15', 'created', '10:00'], ['15', 'edited', '11:00'], ['16', 'created', '12:00'], ['15', 'deleted', '13:00']] as [$objectId, $action, $time]) {
            $this->activityLogStorage->save($this->createActivityLogInput(
                $objectId,
                $action,
                new \DateTime('2026-07-03 '.$time, new \DateTimeZone('UTC'))
            ), 'Some\Class');
        }
        $this->activityLogStorage->save($this->createActivityLogInput('15', 'created', new \DateTime()), 'Another\Class');

        self::assertCount(4, $this->activityLogStorage->findByClass('Some\Class'));
        self::assertCount(1, $this->activityLogStorage->findByClass('Another\Class'));
        self::assertCount(3, $this->activityLogStorage->findByClassAndObjectId('Some\Class', 15));

        $sorted = $this->activityLogStorage->findByClass('Some\Class', ['loggedAt' => 'desc']);
        self::assertSame(['deleted', 'created', 'edited', 'created'], array_map(static fn ($log) => $log->getAction(), $sorted));

        $page = $this->activityLogStorage->findByClass('Some\Class', ['loggedAt' => 'desc'], 2, 1);
        self::assertSame(['created', 'edited'], array_map(static fn ($log) => $log->getAction(), $page));

        $unknownSortField = $this->activityLogStorage->findByClass('Some\Class', ['nonexistent' => 'desc']);
        self::assertCount(4, $unknownSortField);
    }

    /**
     * The read by filter stops for a negative limit. The two older reads are released,
     * so they send the limit of the caller to the database as it is. SQLite then
     * returns all logs.
     */
    public function testTheOlderReadsDoNotStopForANegativeLimit(): void
    {
        $this->activityLogStorage->save($this->createActivityLogInput('1', 'Created', new \DateTime('2026-01-01 10:00:00')), 'Some\Class');
        $this->activityLogStorage->save($this->createActivityLogInput('1', 'Edited', new \DateTime('2026-01-02 10:00:00')), 'Some\Class');
        $this->activityLogStorage->save($this->createActivityLogInput('2', 'Created', new \DateTime('2026-01-03 10:00:00')), 'Some\Class');

        self::assertCount(3, $this->activityLogStorage->findByClass('Some\Class', [], -1));
        self::assertCount(2, $this->activityLogStorage->findByClassAndObjectId('Some\Class', '1', [], -1));
    }

    /**
     * The two older reads send a negative offset to DBAL as it is. DBAL can
     * refuse it with an error of its own. The storage adds no error.
     */
    public function testTheOlderReadsAddNoErrorOfTheStorageForANegativeOffset(): void
    {
        $this->activityLogStorage->save($this->createActivityLogInput('1', 'Created', new \DateTime('2026-01-01 10:00:00')), 'Some\Class');

        $reads = [
            fn (): array => $this->activityLogStorage->findByClass('Some\Class', [], 20, -1),
            fn (): array => $this->activityLogStorage->findByClassAndObjectId('Some\Class', '1', [], 20, -1),
        ];

        foreach ($reads as $read) {
            $error = null;

            try {
                $read();
            } catch (\Throwable $error) {
                // the error of DBAL, which depends on the DBAL version
            }

            self::assertNotInstanceOf(InvalidActivityLogFilterException::class, $error);
        }
    }

    public function testRecreateActivityLogStorageOnlyClearsGivenClass(): void
    {
        $this->activityLogStorage->save($this->createActivityLogInput('15', 'created', new \DateTime()), 'Some\Class');
        $this->activityLogStorage->save($this->createActivityLogInput('15', 'created', new \DateTime()), 'Another\Class');

        $this->initializer->recreateActivityLogStorage('Some\Class');

        self::assertCount(0, $this->activityLogStorage->findByClass('Some\Class'));
        self::assertCount(1, $this->activityLogStorage->findByClass('Another\Class'));
    }

    public function testCurrentDataTrackerRoundTrip(): void
    {
        $this->currentDataTrackerStorage->save($this->createTrackerInput('15', '{"title":"foo"}'), 'Some\Class');

        self::assertNull($this->currentDataTrackerStorage->findByClassAndObjectId('Some\Class', 16));
        self::assertNull($this->currentDataTrackerStorage->findByClassAndObjectId('Another\Class', 15));

        $tracker = $this->currentDataTrackerStorage->findByClassAndObjectId('Some\Class', 15);

        self::assertNotNull($tracker);
        self::assertSame('15', $tracker->getObjectId());
        self::assertSame('Some\Class', $tracker->getObjectClass());
        self::assertEquals(['title' => 'foo'], $tracker->getData());
    }

    public function testCurrentDataTrackerUpdate(): void
    {
        $this->currentDataTrackerStorage->save($this->createTrackerInput('15', '{"title":"foo"}'), 'Some\Class');

        $tracker = $this->currentDataTrackerStorage->findByClassAndObjectId('Some\Class', 15);
        self::assertNotNull($tracker);

        $this->currentDataTrackerStorage->update($tracker->getId(), $this->createTrackerInput('15', '{"title":"bar"}'), 'Some\Class');

        $updated = $this->currentDataTrackerStorage->findByClassAndObjectId('Some\Class', 15);
        self::assertNotNull($updated);
        self::assertEquals(['title' => 'bar'], $updated->getData());
        self::assertSame($tracker->getId(), $updated->getId());
    }

    public function testCurrentDataTrackerBulkSave(): void
    {
        $this->currentDataTrackerStorage->bulkSave([
            $this->createTrackerInput('15', '{"title":"foo"}'),
            $this->createTrackerInput('16', '{"title":"bar"}'),
        ], 'Some\Class');

        self::assertNotNull($this->currentDataTrackerStorage->findByClassAndObjectId('Some\Class', 15));
        self::assertNotNull($this->currentDataTrackerStorage->findByClassAndObjectId('Some\Class', 16));
    }

    public function testSavingAnAlreadyTrackedObjectUpdatesTheExistingRow(): void
    {
        $this->currentDataTrackerStorage->save($this->createTrackerInput('15', '{"title":"foo"}'), 'Some\Class');
        $this->currentDataTrackerStorage->save($this->createTrackerInput('15', '{"title":"bar"}'), 'Some\Class');

        $tracker = $this->currentDataTrackerStorage->findByClassAndObjectId('Some\Class', 15);

        self::assertNotNull($tracker);
        self::assertEquals(['title' => 'bar'], $tracker->getData());
        self::assertSame(1, $this->countTrackerRows());
    }

    public function testBulkSaveOverExistingTrackersUpdatesThemInsteadOfFailing(): void
    {
        $this->currentDataTrackerStorage->save($this->createTrackerInput('15', '{"title":"foo"}'), 'Some\Class');

        $this->currentDataTrackerStorage->bulkSave([
            $this->createTrackerInput('15', '{"title":"updated"}'),
            $this->createTrackerInput('16', '{"title":"new"}'),
        ], 'Some\Class');

        $existing = $this->currentDataTrackerStorage->findByClassAndObjectId('Some\Class', 15);

        self::assertNotNull($existing);
        self::assertEquals(['title' => 'updated'], $existing->getData());
        self::assertNotNull($this->currentDataTrackerStorage->findByClassAndObjectId('Some\Class', 16));
        self::assertSame(2, $this->countTrackerRows());
    }

    public function testRecreateCurrentDataTrackerStorageOnlyClearsGivenClass(): void
    {
        $this->currentDataTrackerStorage->save($this->createTrackerInput('15', '{}'), 'Some\Class');
        $this->currentDataTrackerStorage->save($this->createTrackerInput('15', '{}'), 'Another\Class');

        $this->initializer->recreateCurrentDataTrackerStorage('Some\Class');

        self::assertNull($this->currentDataTrackerStorage->findByClassAndObjectId('Some\Class', 15));
        self::assertNotNull($this->currentDataTrackerStorage->findByClassAndObjectId('Another\Class', 15));
    }

    /**
     * Creates the activity log table as version 2.1 did, without the context column.
     *
     * @return array{DoctrineStorageInitializer, DoctrineActivityLogStorage}
     */
    private function createStorageWithLegacyTable(): array
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        $table = new Table(DoctrineActivityLogStorage::DEFAULT_TABLE);
        $table->addColumn('id', Types::BIGINT, ['autoincrement' => true]);
        $table->addColumn('object_id', Types::STRING, ['length' => 255]);
        $table->addColumn('object_class', Types::STRING, ['length' => 255]);
        $table->addColumn('action', Types::STRING, ['length' => 255, 'notnull' => false]);
        $table->addColumn('logged_at', Types::DATETIME_IMMUTABLE);
        $table->addColumn('data_changes', Types::JSON, ['notnull' => false]);
        $table->addColumn('request_url', Types::TEXT, ['notnull' => false]);
        $table->addColumn('user_data', Types::JSON, ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $connection->createSchemaManager()->createTable($table);

        return [new DoctrineStorageInitializer($connection), new DoctrineActivityLogStorage($connection)];
    }

    private function countTrackerRows(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.DoctrineCurrentDataTrackerStorage::DEFAULT_TABLE);
    }

    private function createActivityLogInput(string $objectId, string $action, \DateTime $loggedAt, ?string $dataChanges = null, ?array $user = null, ?string $requestUrl = null): ActivityLogInput
    {
        $input = new ActivityLogInput();
        $input->setObjectId($objectId);
        $input->setAction($action);
        $input->setLoggedAt($loggedAt);
        $input->setDataChanges($dataChanges);
        $input->setUser($user);
        $input->setRequestUrl($requestUrl);

        return $input;
    }

    private function createTrackerInput(string $objectId, string $data): CurrentDataTrackerInput
    {
        $input = new CurrentDataTrackerInput();
        $input->setObjectId($objectId);
        $input->setData($data);
        $input->setDateTime(new \DateTime('2026-07-03 10:00:00', new \DateTimeZone('UTC')));

        return $input;
    }
}
