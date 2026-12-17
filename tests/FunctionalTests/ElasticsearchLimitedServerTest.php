<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\FunctionalTests;

use Elastic\Elasticsearch\Client;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchClientInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\Storage\ElasticsearchActivityLogStorage;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Input\ActivityLogInput;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;
use Locastic\Loggastic\Storage\StorageInitializerInterface;
use Locastic\Loggastic\Tests\Fixtures\App\Model\DummyProduct;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A server with "search.allow_expensive_queries: false" does not permit the
 * exact check of the Elasticsearch storage. The bundle knows such a server by
 * the text of its error. These tests run against a real server, so they fail
 * if a version of Elasticsearch changes that text.
 *
 * Each test sets the cluster setting and tearDown() removes it again. The
 * setting is transient, so the server also loses it at its next start. If a run
 * stops before tearDown(), the filter tests fail on that server. Run this class
 * one time to remove the setting.
 */
final class ElasticsearchLimitedServerTest extends KernelTestCase
{
    private const LOGGED_CLASS = DummyProduct::class;

    private Client $client;
    private ElasticsearchActivityLogStorage $storage;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $container->get(StorageInitializerInterface::class)->recreateActivityLogStorage(self::LOGGED_CLASS);

        $this->storage = $container->get(ElasticsearchActivityLogStorage::class);
        $this->client = $container->get(ElasticsearchClientInterface::class)->getClient();

        $this->save('15', 'Edited', '2026-07-03 10:00:00', ['username' => 'ana']);
        $this->save('15-b', 'Edited', '2026-07-04 10:00:00', ['username' => 'Ana Maria']);

        $this->permitExpensiveQueries(false);
    }

    protected function tearDown(): void
    {
        $this->permitExpensiveQueries(null);

        parent::tearDown();
    }

    /**
     * Without the exact check, the user "ana" would also get the logs of the
     * user "Ana Maria". The filter must not return such a result with no signal.
     *
     * @dataProvider provideFiltersThatNeedTheExactCheck
     */
    public function testAFilterThatNeedsTheExactCheckStopsWithInstructions(ActivityLogFilter $filter): void
    {
        foreach (['findByFilter', 'countByFilter'] as $method) {
            try {
                $this->storage->{$method}(self::LOGGED_CLASS, $filter);
                self::fail(sprintf('%s() must stop on a server that does not permit the exact check.', $method));
            } catch (FilterNotSupportedException $exception) {
                self::assertStringContainsString('search.allow_expensive_queries', $exception->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{ActivityLogFilter}>
     */
    public static function provideFiltersThatNeedTheExactCheck(): iterable
    {
        yield 'object ID' => [new ActivityLogFilter(objectId: '15')];
        yield 'action' => [new ActivityLogFilter(action: 'Edited')];
        yield 'user' => [new ActivityLogFilter(user: ['username' => 'ana'])];
        yield 'user and date range' => [new ActivityLogFilter(user: ['username' => 'ana'], loggedFrom: new \DateTimeImmutable('2026-07-01 00:00:00', new \DateTimeZone('UTC')))];
    }

    public function testAFilterWithNoTextConditionWorks(): void
    {
        $firstDay = new ActivityLogFilter(loggedBefore: new \DateTimeImmutable('2026-07-04 00:00:00', new \DateTimeZone('UTC')));

        self::assertSame(['15'], $this->objectIds($this->storage->findByFilter(self::LOGGED_CLASS, $firstDay, ['loggedAt' => 'asc'])));
        self::assertSame(1, $this->storage->countByFilter(self::LOGGED_CLASS, $firstDay));

        self::assertSame(['15', '15-b'], $this->objectIds($this->storage->findByFilter(self::LOGGED_CLASS, new ActivityLogFilter(), ['loggedAt' => 'asc'])));
        self::assertSame(2, $this->storage->countByFilter(self::LOGGED_CLASS, new ActivityLogFilter()));
    }

    /**
     * The reads by object ID are older than the filters, so they do not fail on
     * such a server. They compare the words of the ID there: "15" also finds "15-b".
     */
    public function testTheReadByObjectIdDoesNotFailAndComparesWords(): void
    {
        self::assertSame(['15', '15-b'], $this->objectIds($this->storage->findByClassAndObjectId(self::LOGGED_CLASS, '15', ['loggedAt' => 'asc'])));
        self::assertSame(['15-b'], $this->objectIds($this->storage->findByClassAndObjectId(self::LOGGED_CLASS, '15-b', ['loggedAt' => 'asc'])));
    }

    private function permitExpensiveQueries(?bool $permit): void
    {
        $this->client->cluster()->putSettings(['body' => ['transient' => ['search.allow_expensive_queries' => $permit]]]);
    }

    /**
     * @param array<string, string> $user
     */
    private function save(string $objectId, string $action, string $loggedAt, array $user): void
    {
        $input = new ActivityLogInput();
        $input->setObjectId($objectId);
        $input->setObjectClass(self::LOGGED_CLASS);
        $input->setAction($action);
        $input->setLoggedAt(new \DateTime($loggedAt, new \DateTimeZone('UTC')));
        $input->setUser($user);

        $this->storage->save($input, self::LOGGED_CLASS);
    }

    /**
     * @param array<int, ActivityLogInterface> $logs
     *
     * @return array<int, string>
     */
    private function objectIds(array $logs): array
    {
        return array_map(static fn (ActivityLogInterface $log): string => $log->getObjectId(), $logs);
    }
}
