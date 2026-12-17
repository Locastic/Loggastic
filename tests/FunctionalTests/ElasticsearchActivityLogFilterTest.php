<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\FunctionalTests;

use Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogStorage;
use Locastic\Loggastic\DataProvider\FilterableActivityLogProviderInterface;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;
use Locastic\Loggastic\Storage\StorageInitializerInterface;
use Locastic\Loggastic\Tests\Storage\FilterableActivityLogStorageTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Runs the shared filter cases against a real Elasticsearch server, with the
 * default index mapping of the bundle.
 *
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogStorage
 */
final class ElasticsearchActivityLogFilterTest extends KernelTestCase
{
    use FilterableActivityLogStorageTestTrait;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->setUpFilterableStorage();
    }

    protected function createEmptyStorage(): FilterableActivityLogStorageInterface
    {
        $container = self::getContainer();

        $storageInitializer = $container->get(StorageInitializerInterface::class);
        $storageInitializer->recreateActivityLogStorage(self::LOGGED_CLASS);
        $storageInitializer->recreateActivityLogStorage(self::OTHER_CLASS);

        return $container->get(ElasticsearchActivityLogStorage::class);
    }

    /**
     * A sort of the caller can hold a script, which the server runs for each log.
     * The filter read sends only the known sort fields to the server.
     */
    public function testASortThatIsNotAKnownFieldDoesNotGoToTheServer(): void
    {
        $filter = new ActivityLogFilter(objectId: '15');

        // this script puts the newest log first
        $sort = [
            '_script' => ['type' => 'number', 'script' => ['source' => 'doc["loggedAt"].value.millis * -1'], 'order' => 'asc'],
            'loggedAt' => 'asc',
        ];

        self::assertSame(['Created', 'Edited', 'Deleted'], $this->findActions($filter, $sort));

        // the server rejects a sort by a field that the index does not have
        self::assertCount(3, $this->storage->findByFilter(self::LOGGED_CLASS, $filter, ['noSuchField' => 'asc']));
    }

    public function testTheProviderReadsFilteredLogsFromElasticsearch(): void
    {
        $provider = self::getContainer()->get(FilterableActivityLogProviderInterface::class);
        $filter = new ActivityLogFilter(action: 'Edited', user: ['username' => 'ana']);

        $logs = $provider->getActivityLogsByFilter(self::LOGGED_CLASS, $filter, ['loggedAt' => 'desc']);

        self::assertCount(1, $logs);
        self::assertSame('15', $logs[0]->getObjectId());
        self::assertSame(1, $provider->countActivityLogsByFilter(self::LOGGED_CLASS, $filter));
    }
}
