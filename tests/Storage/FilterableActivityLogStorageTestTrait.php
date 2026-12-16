<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\Storage;

use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Input\ActivityLogInput;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;
use Locastic\Loggastic\Tests\Fixtures\App\Model\DummyCategory;
use Locastic\Loggastic\Tests\Fixtures\App\Model\DummyProduct;

/**
 * The filter behavior that every built-in activity log storage must have.
 * Each storage has a test class that uses this trait, so the same cases run
 * against the in-memory storage, the Doctrine storage and Elasticsearch.
 *
 * The test class must call setUpFilterableStorage() in setUp().
 */
trait FilterableActivityLogStorageTestTrait
{
    private const LOGGED_CLASS = DummyProduct::class;
    private const OTHER_CLASS = DummyCategory::class;
    private const UUID = '550e8400-e29b-41d4-a716-446655440000';

    private FilterableActivityLogStorageInterface $storage;

    /**
     * Returns a storage that holds no activity logs for LOGGED_CLASS and OTHER_CLASS.
     */
    abstract protected function createEmptyStorage(): FilterableActivityLogStorageInterface;

    protected function setUpFilterableStorage(): void
    {
        $this->storage = $this->createEmptyStorage();

        // [object ID, action, logged at, user]
        $logs = [
            ['15', 'Created', '2026-07-03 10:00:00', ['username' => 'ana', 'id' => 5]],
            ['15', 'Edited', '2026-07-03 11:00:00', ['username' => 'ana', 'id' => 5]],
            ['15-b', 'Edited', '2026-07-04 09:30:00', ['username' => 'Ana Maria', 'id' => 6]],
            [self::UUID, 'Created by import', '2026-07-04 12:00:00', null],
            ['16', 'created', '2026-07-05 08:00:00', []],
            ['15', 'Deleted', '2026-07-06 10:00:00', ['username' => 'marko', 'id' => 50]],
        ];

        foreach ($logs as [$objectId, $action, $loggedAt, $user]) {
            $this->save(self::LOGGED_CLASS, $objectId, $action, new \DateTime($loggedAt, new \DateTimeZone('UTC')), $user);
        }

        $this->save(self::OTHER_CLASS, '15', 'Edited', new \DateTime('2026-07-03 11:00:00', new \DateTimeZone('UTC')), ['username' => 'ana', 'id' => 5]);
    }

    public function testAnEmptyFilterReturnsAllLogsOfTheClass(): void
    {
        self::assertSame(
            ['Created', 'Edited', 'Edited', 'Created by import', 'created', 'Deleted'],
            $this->findActions(new ActivityLogFilter())
        );
        self::assertSame(6, $this->storage->countByFilter(self::LOGGED_CLASS, new ActivityLogFilter()));
        self::assertSame(1, $this->storage->countByFilter(self::OTHER_CLASS, new ActivityLogFilter()));
    }

    public function testObjectIdFilterIsExact(): void
    {
        $filter = new ActivityLogFilter(objectId: '15');

        // "15-b" contains "15", but it is a different object
        self::assertSame(['Created', 'Edited', 'Deleted'], $this->findActions($filter));
        self::assertSame(3, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));

        self::assertSame(['Edited'], $this->findActions(new ActivityLogFilter(objectId: '15-b')));
        self::assertSame([], $this->findActions(new ActivityLogFilter(objectId: '1')));
    }

    public function testObjectIdFilterAcceptsAnInteger(): void
    {
        self::assertSame(['Created', 'Edited', 'Deleted'], $this->findActions(new ActivityLogFilter(objectId: 15)));
    }

    public function testObjectIdFilterFindsAUuid(): void
    {
        $filter = new ActivityLogFilter(objectId: self::UUID);

        self::assertSame(['Created by import'], $this->findActions($filter));
        self::assertSame(1, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));

        // one part of the UUID is not the UUID
        self::assertSame([], $this->findActions(new ActivityLogFilter(objectId: '550e8400')));
    }

    public function testActionFilterIsExact(): void
    {
        self::assertSame(['Edited', 'Edited'], $this->findActions(new ActivityLogFilter(action: 'Edited')));
        self::assertSame(2, $this->storage->countByFilter(self::LOGGED_CLASS, new ActivityLogFilter(action: 'Edited')));

        // neither "Created by import" nor "created"
        self::assertSame(['15'], $this->findObjectIds(new ActivityLogFilter(action: 'Created')));
        self::assertSame([self::UUID], $this->findObjectIds(new ActivityLogFilter(action: 'Created by import')));
        self::assertSame(['16'], $this->findObjectIds(new ActivityLogFilter(action: 'created')));
        self::assertSame([], $this->findObjectIds(new ActivityLogFilter(action: 'Create')));
    }

    public function testUserFilterMatchesOneSavedUserField(): void
    {
        $filter = new ActivityLogFilter(user: ['username' => 'ana']);

        // "Ana Maria" is a different user
        self::assertSame(['Created', 'Edited'], $this->findActions($filter));
        self::assertSame(2, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));

        self::assertSame(['15-b'], $this->findObjectIds(new ActivityLogFilter(user: ['username' => 'Ana Maria'])));
        self::assertSame([], $this->findObjectIds(new ActivityLogFilter(user: ['username' => 'Ana'])));
    }

    public function testUserFilterMatchesANumericUserField(): void
    {
        // 50 contains 5, but it is a different user
        self::assertSame(['Created', 'Edited'], $this->findActions(new ActivityLogFilter(user: ['id' => 5])));
        self::assertSame(['Created', 'Edited'], $this->findActions(new ActivityLogFilter(user: ['id' => '5'])));
        self::assertSame(['Deleted'], $this->findActions(new ActivityLogFilter(user: ['id' => 50])));
        self::assertSame([], $this->findActions(new ActivityLogFilter(user: ['id' => 'ana'])));
    }

    public function testUserFilterWithSeveralFieldsNeedsAllOfThem(): void
    {
        self::assertSame(['Created', 'Edited'], $this->findActions(new ActivityLogFilter(user: ['username' => 'ana', 'id' => 5])));
        self::assertSame([], $this->findActions(new ActivityLogFilter(user: ['username' => 'ana', 'id' => 6])));
    }

    public function testUserFilterWithAFieldThatNoLogHasReturnsNothing(): void
    {
        $filter = new ActivityLogFilter(user: ['email' => 'ana@example.com']);

        self::assertSame([], $this->findActions($filter));
        self::assertSame(0, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));
    }

    public function testUserFilterFindsAValueWithoutLettersAndDigits(): void
    {
        $this->save(self::LOGGED_CLASS, '99', 'Edited', new \DateTime('2026-07-07 10:00:00', new \DateTimeZone('UTC')), ['username' => '---']);

        self::assertSame(['99'], $this->findObjectIds(new ActivityLogFilter(user: ['username' => '---'])));
        self::assertSame([], $this->findObjectIds(new ActivityLogFilter(user: ['username' => '--'])));

        // a number sign that is not a digit
        $this->save(self::LOGGED_CLASS, '100', 'Edited', new \DateTime('2026-07-07 11:00:00', new \DateTimeZone('UTC')), ['username' => '²']);

        self::assertSame(['100'], $this->findObjectIds(new ActivityLogFilter(user: ['username' => '²'])));
        self::assertSame(1, $this->storage->countByFilter(self::LOGGED_CLASS, new ActivityLogFilter(user: ['username' => '²'])));
    }

    public function testLoggedFromIncludesTheGivenInstant(): void
    {
        $filter = new ActivityLogFilter(loggedFrom: new \DateTimeImmutable('2026-07-04 09:30:00', new \DateTimeZone('UTC')));

        self::assertSame(['Edited', 'Created by import', 'created', 'Deleted'], $this->findActions($filter));
        self::assertSame(4, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));
    }

    public function testLoggedBeforeExcludesTheGivenInstant(): void
    {
        $filter = new ActivityLogFilter(loggedBefore: new \DateTimeImmutable('2026-07-04 09:30:00', new \DateTimeZone('UTC')));

        self::assertSame(['Created', 'Edited'], $this->findActions($filter));
        self::assertSame(2, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));
    }

    public function testDateRange(): void
    {
        $filter = new ActivityLogFilter(
            loggedFrom: new \DateTimeImmutable('2026-07-03 11:00:00', new \DateTimeZone('UTC')),
            loggedBefore: new \DateTimeImmutable('2026-07-05 08:00:00', new \DateTimeZone('UTC')),
        );

        self::assertSame(['Edited', 'Edited', 'Created by import'], $this->findActions($filter));
        self::assertSame(3, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));
    }

    public function testDateRangeAcceptsAnotherTimezone(): void
    {
        // 12:00 in +02:00 is 10:00 UTC, the time of the "Deleted" log
        $from = new \DateTime('2026-07-06 12:00:00', new \DateTimeZone('+02:00'));

        self::assertSame(['Deleted'], $this->findActions(new ActivityLogFilter(loggedFrom: $from)));
        self::assertSame(
            ['Created', 'Edited', 'Edited', 'Created by import', 'created'],
            $this->findActions(new ActivityLogFilter(loggedBefore: $from))
        );
    }

    public function testAllFiltersTogether(): void
    {
        $filter = new ActivityLogFilter(
            objectId: '15',
            action: 'Edited',
            user: ['username' => 'ana'],
            loggedFrom: new \DateTimeImmutable('2026-07-03 00:00:00', new \DateTimeZone('UTC')),
            loggedBefore: new \DateTimeImmutable('2026-07-04 00:00:00', new \DateTimeZone('UTC')),
        );

        $logs = $this->storage->findByFilter(self::LOGGED_CLASS, $filter);

        self::assertCount(1, $logs);
        self::assertInstanceOf(ActivityLogInterface::class, $logs[0]);
        self::assertSame('15', $logs[0]->getObjectId());
        self::assertSame('Edited', $logs[0]->getAction());
        self::assertSame(self::LOGGED_CLASS, $logs[0]->getObjectClass());
        // MySQL keeps the keys of a JSON object in its own order
        self::assertEquals(['username' => 'ana', 'id' => 5], $logs[0]->getUser());
        self::assertSame('2026-07-03 11:00:00', $logs[0]->getLoggedAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
        self::assertSame(1, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));

        self::assertSame([], $this->findActions(new ActivityLogFilter(objectId: '15', action: 'Edited', user: ['username' => 'marko'])));
    }

    public function testFilterOnlyReadsTheGivenClass(): void
    {
        $filter = new ActivityLogFilter(user: ['username' => 'ana']);

        $logs = $this->storage->findByFilter(self::OTHER_CLASS, $filter);

        self::assertCount(1, $logs);
        self::assertSame(self::OTHER_CLASS, $logs[0]->getObjectClass());
        self::assertSame(1, $this->storage->countByFilter(self::OTHER_CLASS, $filter));
    }

    public function testSortLimitAndOffset(): void
    {
        $filter = new ActivityLogFilter(objectId: '15');

        self::assertSame(['Deleted', 'Edited', 'Created'], $this->findActions($filter, ['loggedAt' => 'desc']));
        self::assertSame(['Edited', 'Created'], $this->findActions($filter, ['loggedAt' => 'desc'], 2, 1));
        self::assertSame(['Created'], $this->findActions($filter, ['loggedAt' => 'asc'], 1));

        // the count is the number of all matching logs, not the size of one page
        self::assertSame(3, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));
    }

    /**
     * @param array<string, string|int>|null $user
     */
    private function save(string $className, string $objectId, string $action, \DateTime $loggedAt, ?array $user): void
    {
        $input = new ActivityLogInput();
        $input->setObjectId($objectId);
        $input->setObjectClass($className);
        $input->setAction($action);
        $input->setLoggedAt($loggedAt);
        $input->setUser($user);

        $this->storage->save($input, $className);
    }

    /**
     * @param array<string, string> $sort
     *
     * @return array<int, string|null>
     */
    private function findActions(ActivityLogFilter $filter, array $sort = ['loggedAt' => 'asc'], int $limit = 20, int $offset = 0): array
    {
        return array_map(
            static fn (ActivityLogInterface $log): ?string => $log->getAction(),
            $this->storage->findByFilter(self::LOGGED_CLASS, $filter, $sort, $limit, $offset)
        );
    }

    /**
     * @return array<int, string>
     */
    private function findObjectIds(ActivityLogFilter $filter): array
    {
        return array_map(
            static fn (ActivityLogInterface $log): string => $log->getObjectId(),
            $this->storage->findByFilter(self::LOGGED_CLASS, $filter, ['loggedAt' => 'asc'])
        );
    }
}
