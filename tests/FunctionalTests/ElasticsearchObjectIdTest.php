<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\FunctionalTests;

use Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogStorage;
use Locastic\Loggastic\DataProvider\ActivityLogProviderInterface;
use Locastic\Loggastic\DataProvider\CurrentDataTrackerProviderInterface;
use Locastic\Loggastic\Enum\ActivityLogAction;
use Locastic\Loggastic\Logger\ActivityLoggerInterface;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;
use Locastic\Loggastic\Storage\StorageInitializerInterface;
use Locastic\Loggastic\Tests\Fixtures\App\Model\DummyDocument;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The Elasticsearch storage must read by the complete object ID. The default
 * index mapping saves the object ID as analyzed text, so a query for words
 * finds "15-b" for the ID "15" and finds nothing for a UUID.
 */
final class ElasticsearchObjectIdTest extends KernelTestCase
{
    private const UUID = '550e8400-e29b-41d4-a716-446655440000';
    private const OTHER_UUID = '550e8400-e29b-41d4-a716-446655449999';

    private ActivityLoggerInterface $activityLogger;
    private ActivityLogProviderInterface $activityLogProvider;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = self::getContainer();

        $storageInitializer = $container->get(StorageInitializerInterface::class);
        $storageInitializer->recreateActivityLogStorage(DummyDocument::class);
        $storageInitializer->recreateCurrentDataTrackerStorage(DummyDocument::class);

        $this->activityLogger = $container->get(ActivityLoggerInterface::class);
        $this->activityLogProvider = $container->get(ActivityLogProviderInterface::class);
    }

    public function testLogsAreReadByTheCompleteObjectId(): void
    {
        // IDs that have the same words and IDs that differ only in letter case
        $ids = ['15', '15-b', '15 b', 'abc', 'ABC', self::UUID, self::OTHER_UUID];

        foreach ($ids as $id) {
            $this->activityLogger->logCreatedItem($this->createDocument($id));
        }

        foreach ($ids as $id) {
            self::assertSame([$id], $this->findObjectIds($id), sprintf('Logs of the object "%s".', $id));
        }

        // an integer finds the same logs as its string
        self::assertSame(['15'], $this->findObjectIds(15));

        // a part of an ID is not the ID
        self::assertSame([], $this->findObjectIds('550e8400'));
        self::assertSame([], $this->findObjectIds('b'));
        self::assertSame([], $this->findObjectIds('1'));

        // a value with no letter and no digit finds nothing
        self::assertSame([], $this->findObjectIds(''));
        self::assertSame([], $this->findObjectIds('-'));
    }

    public function testAnUpdateOfAnObjectWithAUuidIsLogged(): void
    {
        $document = $this->createDocument(self::UUID);
        $this->activityLogger->logCreatedItem($document);

        $document->setTitle('Second title');
        $this->activityLogger->logUpdatedItem($document);

        $activityLogs = $this->activityLogProvider->getActivityLogsByClassAndId(DummyDocument::class, self::UUID, ['loggedAt' => 'asc']);

        self::assertSame(
            [ActivityLogAction::CREATED, ActivityLogAction::EDITED],
            array_map(static fn (ActivityLogInterface $log): ?string => $log->getAction(), $activityLogs)
        );
        self::assertEquals([
            'previousValues' => ['title' => 'First title'],
            'currentValues' => ['title' => 'Second title'],
        ], $activityLogs[1]->getDataChanges());

        // the next update compares with the state after the first update
        $document->setTitle('Third title');
        $this->activityLogger->logUpdatedItem($document);

        $activityLogs = $this->activityLogProvider->getActivityLogsByClassAndId(DummyDocument::class, self::UUID, ['loggedAt' => 'asc']);

        self::assertCount(3, $activityLogs);
        self::assertEquals([
            'previousValues' => ['title' => 'Second title'],
            'currentValues' => ['title' => 'Third title'],
        ], $activityLogs[2]->getDataChanges());
    }

    public function testAnUpdateIsLoggedWhenAnotherObjectHasASimilarId(): void
    {
        $document = $this->createDocument('15');
        $similarDocument = $this->createDocument('15-b');
        $this->activityLogger->logCreatedItem($document);
        $this->activityLogger->logCreatedItem($similarDocument);

        $document->setTitle('Second title');
        $this->activityLogger->logUpdatedItem($document);

        self::assertSame(
            [ActivityLogAction::CREATED, ActivityLogAction::EDITED],
            array_map(
                static fn (ActivityLogInterface $log): ?string => $log->getAction(),
                $this->activityLogProvider->getActivityLogsByClassAndId(DummyDocument::class, '15', ['loggedAt' => 'asc'])
            )
        );
        self::assertSame(
            [ActivityLogAction::CREATED],
            array_map(
                static fn (ActivityLogInterface $log): ?string => $log->getAction(),
                $this->activityLogProvider->getActivityLogsByClassAndId(DummyDocument::class, '15-b', ['loggedAt' => 'asc'])
            )
        );
    }

    public function testTheCurrentDataTrackerIsReadByTheCompleteObjectId(): void
    {
        $this->activityLogger->logCreatedItem($this->createDocument('15', 'Title of 15'));
        $this->activityLogger->logCreatedItem($this->createDocument('15-b', 'Title of 15-b'));
        $this->activityLogger->logCreatedItem($this->createDocument(self::UUID, 'Title of the UUID'));

        $provider = self::getContainer()->get(CurrentDataTrackerProviderInterface::class);

        foreach (['15' => 'Title of 15', '15-b' => 'Title of 15-b', self::UUID => 'Title of the UUID'] as $id => $title) {
            $tracker = $provider->getCurrentDataTrackerByClassAndId(DummyDocument::class, (string) $id);

            self::assertNotNull($tracker, sprintf('Current data tracker of the object "%s".', $id));
            self::assertSame((string) $id, $tracker->getObjectId());
            self::assertSame(['title' => $title], $tracker->getData());
        }

        self::assertNull($provider->getCurrentDataTrackerByClassAndId(DummyDocument::class, '550e8400'));
    }

    public function testReadByIndexAndObjectIdKeepsSortLimitAndOffset(): void
    {
        $document = $this->createDocument(self::UUID);
        $this->activityLogger->logCreatedItem($document);
        $this->activityLogger->logUpdatedItem($document, 'Reviewed', true);
        $this->activityLogger->logDeletedItem($document, self::UUID, DummyDocument::class);
        $this->activityLogger->logCreatedItem($this->createDocument(self::OTHER_UUID));

        $storage = self::getContainer()->get(ElasticsearchActivityLogStorage::class);
        $index = 'dummy_document_activity_log';

        $logs = $storage->findByIndexAndObjectId($index, self::UUID, ['loggedAt' => 'desc']);

        self::assertCount(3, $logs);
        foreach ($logs as $log) {
            self::assertSame(self::UUID, $log->getObjectId());
        }

        self::assertCount(2, $storage->findByIndexAndObjectId($index, self::UUID, ['loggedAt' => 'desc'], 2));
        self::assertCount(1, $storage->findByIndexAndObjectId($index, self::UUID, ['loggedAt' => 'desc'], 2, 2));
        self::assertCount(1, $storage->findByIndexAndObjectId($index, self::OTHER_UUID));
    }

    /**
     * @return array<int, string>
     */
    private function findObjectIds(string|int $objectId): array
    {
        return array_map(
            static fn (ActivityLogInterface $log): string => $log->getObjectId(),
            $this->activityLogProvider->getActivityLogsByClassAndId(DummyDocument::class, $objectId)
        );
    }

    private function createDocument(string $id, string $title = 'First title'): DummyDocument
    {
        $document = new DummyDocument();
        $document->setId($id);
        $document->setTitle($title);

        return $document;
    }
}
