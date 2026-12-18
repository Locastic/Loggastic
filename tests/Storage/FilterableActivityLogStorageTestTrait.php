<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\Storage;

use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Filter\Condition\ActionCondition;
use Locastic\Loggastic\Filter\Condition\LoggedBeforeCondition;
use Locastic\Loggastic\Filter\Condition\LoggedFromCondition;
use Locastic\Loggastic\Filter\Condition\ObjectIdCondition;
use Locastic\Loggastic\Filter\Condition\UserFieldCondition;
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

    /**
     * The default collation of MySQL and MariaDB does not compare the letter case
     * of the action and of the object ID.
     */
    protected function comparesLetterCase(): bool
    {
        return true;
    }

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

        // not "Created by import"
        self::assertSame([self::UUID], $this->findObjectIds(new ActivityLogFilter(action: 'Created by import')));
        self::assertSame([], $this->findObjectIds(new ActivityLogFilter(action: 'Create')));

        // "Created" and "created" are different actions, if the storage compares the letter case
        self::assertSame($this->comparesLetterCase() ? ['15'] : ['15', '16'], $this->findObjectIds(new ActivityLogFilter(action: 'Created')));
        self::assertSame($this->comparesLetterCase() ? ['16'] : ['15', '16'], $this->findObjectIds(new ActivityLogFilter(action: 'created')));
    }

    /**
     * An empty string is a value, and not "no condition": a search form gives null
     * for an empty field.
     */
    public function testAnEmptyActionIsAValue(): void
    {
        $this->save(self::LOGGED_CLASS, '98', '', new \DateTime('2026-07-07 09:00:00', new \DateTimeZone('UTC')), null);

        self::assertSame(['98'], $this->findObjectIds(new ActivityLogFilter(action: '')));
        self::assertSame(1, $this->storage->countByFilter(self::LOGGED_CLASS, new ActivityLogFilter(action: '')));
        self::assertSame(7, $this->storage->countByFilter(self::LOGGED_CLASS, new ActivityLogFilter(action: null)));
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

    /**
     * The user condition compares text and whole numbers. A storage that compares the
     * text form of each saved value also finds other types: "true" finds the boolean
     * true, "null" finds a field with no value, and "5.5" finds a decimal number.
     *
     * @dataProvider provideUserConditionsForValuesOfOtherTypes
     *
     * @param array<string, string|int> $userCondition
     */
    public function testUserFilterNeverMatchesASavedValueThatIsNotTextOrAWholeNumber(array $userCondition): void
    {
        $this->save(self::LOGGED_CLASS, '77', 'Edited', new \DateTime('2026-07-07 10:00:00', new \DateTimeZone('UTC')), [
            'username' => 'typed',
            'active' => true,
            'blocked' => false,
            'score' => 5.5,
            'email' => null,
            'roles' => ['ROLE_ADMIN'],
            'company' => ['name' => 'Acme'],
        ]);

        self::assertSame(['77'], $this->findObjectIds(new ActivityLogFilter(user: ['username' => 'typed'])));

        $filter = new ActivityLogFilter(user: $userCondition);

        self::assertSame([], $this->findObjectIds($filter));
        self::assertSame(0, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));
    }

    /**
     * @return iterable<string, array{array<string, string|int>}>
     */
    public static function provideUserConditionsForValuesOfOtherTypes(): iterable
    {
        yield 'boolean true as 1' => [['active' => 1]];
        yield 'boolean true as text' => [['active' => 'true']];
        yield 'boolean false as 0' => [['blocked' => 0]];
        yield 'boolean false as text' => [['blocked' => 'false']];
        yield 'boolean false as empty text' => [['blocked' => '']];
        yield 'decimal number' => [['score' => '5.5']];
        yield 'whole part of a decimal number' => [['score' => 5]];
        yield 'no value as text' => [['email' => 'null']];
        yield 'no value as empty text' => [['email' => '']];
        yield 'one value of a list' => [['roles' => 'ROLE_ADMIN']];
        yield 'list as JSON' => [['roles' => '["ROLE_ADMIN"]']];
        yield 'object as JSON' => [['company' => '{"name":"Acme"}']];
    }

    public function testUserFilterFindsAWholeNumberThatIsSavedAsTextOrAsNumber(): void
    {
        $this->save(self::LOGGED_CLASS, '78', 'Edited', new \DateTime('2026-07-07 10:00:00', new \DateTimeZone('UTC')), ['username' => 'bruno', 'id' => '700', 'legacyId' => -3]);

        self::assertSame(['78'], $this->findObjectIds(new ActivityLogFilter(user: ['id' => 700])));
        self::assertSame(['78'], $this->findObjectIds(new ActivityLogFilter(user: ['id' => '700'])));
        self::assertSame(['78'], $this->findObjectIds(new ActivityLogFilter(user: ['legacyId' => -3])));
        self::assertSame(['78'], $this->findObjectIds(new ActivityLogFilter(user: ['legacyId' => '-3'])));
        self::assertSame([], $this->findObjectIds(new ActivityLogFilter(user: ['legacyId' => '3'])));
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

    public function testAnAddedConditionNarrowsTheResult(): void
    {
        $filter = (new ActivityLogFilter(objectId: '15'))->with(new ActionCondition('Edited'));

        self::assertSame(['Edited'], $this->findActions($filter));
        self::assertSame(1, $this->storage->countByFilter(self::LOGGED_CLASS, $filter));
    }

    /**
     * A second condition on the same field does not replace the first one. A
     * caller thus cannot remove a condition that a decorator of the provider
     * added, for example the tenant of the user.
     */
    public function testTwoConditionsOnTheSameFieldMustBothMatch(): void
    {
        $sameValue = (new ActivityLogFilter(action: 'Edited'))->with(new ActionCondition('Edited'));

        self::assertSame(['Edited', 'Edited'], $this->findActions($sameValue));
        self::assertSame(2, $this->storage->countByFilter(self::LOGGED_CLASS, $sameValue));

        // no log has two different values in one field
        $filters = [
            'action' => (new ActivityLogFilter(action: 'Edited'))->with(new ActionCondition('Deleted')),
            'object ID' => (new ActivityLogFilter(objectId: '15'))->with(new ObjectIdCondition('16')),
            'user' => (new ActivityLogFilter(user: ['username' => 'ana']))->with(new UserFieldCondition('username', 'marko')),
        ];

        foreach ($filters as $field => $filter) {
            self::assertSame([], $this->findActions($filter), $field);
            self::assertSame(0, $this->storage->countByFilter(self::LOGGED_CLASS, $filter), $field);
        }
    }

    public function testTwoDateBoundsOfTheSameKindMustBothMatch(): void
    {
        $early = new \DateTimeImmutable('2026-07-03 11:00:00', new \DateTimeZone('UTC'));
        $late = new \DateTimeImmutable('2026-07-05 08:00:00', new \DateTimeZone('UTC'));

        $from = (new ActivityLogFilter(loggedFrom: $early))->with(new LoggedFromCondition($late));
        $before = (new ActivityLogFilter(loggedBefore: $late))->with(new LoggedBeforeCondition($early));

        self::assertSame(['created', 'Deleted'], $this->findActions($from));
        self::assertSame(2, $this->storage->countByFilter(self::LOGGED_CLASS, $from));
        self::assertSame(['Created'], $this->findActions($before));
        self::assertSame(1, $this->storage->countByFilter(self::LOGGED_CLASS, $before));
    }

    /**
     * A storage never ignores a condition: the result would have logs that the
     * caller did not ask for.
     */
    public function testAReadWithAConditionThatTheStorageDoesNotKnowStops(): void
    {
        $filter = (new ActivityLogFilter(objectId: '15'))->with(new UnknownCondition());

        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage('cannot apply the filter condition "'.UnknownCondition::class.'"');

        $this->storage->findByFilter(self::LOGGED_CLASS, $filter);
    }

    public function testACountWithAConditionThatTheStorageDoesNotKnowStops(): void
    {
        $filter = (new ActivityLogFilter())->with(new UnknownCondition());

        $this->expectException(FilterNotSupportedException::class);
        $this->expectExceptionMessage('cannot apply the filter condition "'.UnknownCondition::class.'"');

        $this->storage->countByFilter(self::LOGGED_CLASS, $filter);
    }

    /**
     * Each storage treats a negative number in its own way: an error of the
     * server, all logs, or one log less. So the storage itself stops the read,
     * also for a caller that does not use the provider of the bundle.
     *
     * @dataProvider provideNegativeLimitsAndOffsets
     */
    public function testAReadWithANegativeLimitOrOffsetStops(int $limit, int $offset, string $expectedMessage): void
    {
        $this->expectException(InvalidActivityLogFilterException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->storage->findByFilter(self::LOGGED_CLASS, new ActivityLogFilter(), [], $limit, $offset);
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function provideNegativeLimitsAndOffsets(): iterable
    {
        yield 'limit' => [-1, 0, 'The limit of a read by filter must be 0 or more, got -1.'];
        yield 'offset' => [20, -5, 'The offset of a read by filter must be 0 or more, got -5.'];
    }

    /**
     * @param array<string, mixed>|null $user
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
