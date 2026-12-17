<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\Storage;

use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;

/**
 * The sort behavior that the Doctrine storage and the in-memory storage have in
 * common. Elasticsearch is not in this group: with the default index mapping it
 * cannot sort by the action or the object ID, and it gives no defined order to
 * logs with the same values in the sort fields.
 *
 * The test class must also use FilterableActivityLogStorageTestTrait.
 */
trait ActivityLogStorageSortTestTrait
{
    public function testLogsFromTheSameSecondComeInTheDirectionOfTheFirstSortField(): void
    {
        $sameSecond = new \DateTime('2026-07-08 10:00:00', new \DateTimeZone('UTC'));
        foreach (['first', 'second', 'third'] as $action) {
            $this->save(self::LOGGED_CLASS, '200', $action, clone $sameSecond, null);
        }

        $filter = new ActivityLogFilter(objectId: '200');

        // newest first: the log that was saved later comes first
        self::assertSame(['third', 'second', 'first'], $this->findActions($filter, ['loggedAt' => 'desc']));
        self::assertSame(['first', 'second', 'third'], $this->findActions($filter, ['loggedAt' => 'asc']));
        self::assertSame(['first', 'second', 'third'], $this->findActions($filter, []));

        // each page continues where the page before it stopped
        self::assertSame(['third', 'second'], $this->findActions($filter, ['loggedAt' => 'desc'], 2, 0));
        self::assertSame(['first'], $this->findActions($filter, ['loggedAt' => 'desc'], 2, 2));
    }

    public function testTheOlderReadsUseTheSameOrderForLogsFromTheSameSecond(): void
    {
        $sameSecond = new \DateTime('2026-07-08 10:00:00', new \DateTimeZone('UTC'));
        foreach (['first', 'second', 'third'] as $action) {
            $this->save(self::OTHER_CLASS, '200', $action, clone $sameSecond, null);
        }

        $actions = static fn (array $logs): array => array_map(static fn (ActivityLogInterface $log): ?string => $log->getAction(), $logs);

        self::assertSame(['third', 'second', 'first'], $actions($this->storage->findByClassAndObjectId(self::OTHER_CLASS, '200', ['loggedAt' => 'desc'])));
        self::assertSame(['first', 'second', 'third'], $actions($this->storage->findByClassAndObjectId(self::OTHER_CLASS, '200', ['loggedAt' => 'asc'])));
        self::assertSame(['third', 'second', 'first'], \array_slice($actions($this->storage->findByClass(self::OTHER_CLASS, ['loggedAt' => 'desc'])), 0, 3));
    }

    public function testTheSecondSortFieldComesBeforeTheId(): void
    {
        $sameSecond = new \DateTime('2026-07-08 10:00:00', new \DateTimeZone('UTC'));
        foreach (['b', 'c', 'a'] as $action) {
            $this->save(self::LOGGED_CLASS, '200', $action, clone $sameSecond, null);
        }

        $filter = new ActivityLogFilter(objectId: '200');

        self::assertSame(['a', 'b', 'c'], $this->findActions($filter, ['loggedAt' => 'desc', 'action' => 'asc']));
        self::assertSame(['c', 'b', 'a'], $this->findActions($filter, ['loggedAt' => 'asc', 'action' => 'desc']));
    }

    public function testObjectIdsSortAsText(): void
    {
        $filter = new ActivityLogFilter(loggedFrom: new \DateTimeImmutable('2026-07-08 00:00:00', new \DateTimeZone('UTC')));
        foreach (['9', '10', '100', '2'] as $objectId) {
            $this->save(self::LOGGED_CLASS, $objectId, 'Edited', new \DateTime('2026-07-08 10:00:00', new \DateTimeZone('UTC')), null);
        }

        $objectIds = fn (array $sort): array => array_map(
            static fn (ActivityLogInterface $log): string => $log->getObjectId(),
            $this->storage->findByFilter(self::LOGGED_CLASS, $filter, $sort)
        );

        // the object ID is text: "10" comes before "9"
        self::assertSame(['10', '100', '2', '9'], $objectIds(['objectId' => 'asc']));
        self::assertSame(['9', '2', '100', '10'], $objectIds(['objectId' => 'desc']));
    }

    public function testAnUnknownSortFieldIsIgnored(): void
    {
        $filter = new ActivityLogFilter(objectId: '15');

        self::assertSame(['Deleted', 'Edited', 'Created'], $this->findActions($filter, ['user.username' => 'asc', 'loggedAt' => 'desc']));
        self::assertSame(['Created', 'Edited', 'Deleted'], $this->findActions($filter, ['logged_at; DROP TABLE x' => 'asc']));
    }
}
