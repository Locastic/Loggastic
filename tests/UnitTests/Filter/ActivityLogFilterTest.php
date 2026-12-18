<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Filter;

use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Exception\LoggasticException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Filter\Condition\ActionCondition;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\LoggedBeforeCondition;
use Locastic\Loggastic\Filter\Condition\LoggedFromCondition;
use Locastic\Loggastic\Filter\Condition\ObjectIdCondition;
use Locastic\Loggastic\Filter\Condition\UserFieldCondition;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Filter\ActivityLogFilter
 */
final class ActivityLogFilterTest extends TestCase
{
    public function testAFilterWithoutArgumentsHasNoConditions(): void
    {
        self::assertSame([], (new ActivityLogFilter())->getConditions());
    }

    public function testEachArgumentBecomesOneCondition(): void
    {
        $from = new \DateTimeImmutable('2026-07-03 00:00:00', new \DateTimeZone('UTC'));
        $before = new \DateTimeImmutable('2026-07-04 00:00:00', new \DateTimeZone('UTC'));

        $filter = new ActivityLogFilter(
            objectId: '15',
            action: 'Edited',
            user: ['username' => 'ana'],
            loggedFrom: $from,
            loggedBefore: $before,
        );

        self::assertEquals([
            new ObjectIdCondition('15'),
            new ActionCondition('Edited'),
            new UserFieldCondition('username', 'ana'),
            new LoggedFromCondition($from),
            new LoggedBeforeCondition($before),
        ], $filter->getConditions());
    }

    public function testEachUserFieldBecomesOneCondition(): void
    {
        $filter = new ActivityLogFilter(user: ['id' => 5, 'username' => 'ana']);

        self::assertEquals([
            new UserFieldCondition('id', '5'),
            new UserFieldCondition('username', 'ana'),
        ], $filter->getConditions());
    }

    public function testAnEmptyStringIsAConditionAndNullIsNoCondition(): void
    {
        self::assertEquals([new ActionCondition('')], (new ActivityLogFilter(action: ''))->getConditions());
        self::assertSame([], (new ActivityLogFilter(objectId: null, action: null, loggedFrom: null, loggedBefore: null))->getConditions());
    }

    public function testObjectIdAcceptsAnIntegerAndAnObjectWithAStringForm(): void
    {
        // for example a UUID object of symfony/uid or ramsey/uuid
        $uuid = new class implements \Stringable {
            public function __toString(): string
            {
                return '0196f3b2-7c3a-7e11-9d7e-2f1f6c1b8a55';
            }
        };

        self::assertEquals([new ObjectIdCondition('15')], (new ActivityLogFilter(objectId: 15))->getConditions());
        self::assertEquals([new ObjectIdCondition('0196f3b2-7c3a-7e11-9d7e-2f1f6c1b8a55')], (new ActivityLogFilter(objectId: $uuid))->getConditions());
    }

    public function testWithReturnsANewFilterThatAlsoHasTheGivenConditions(): void
    {
        $filter = new ActivityLogFilter(action: 'Edited');

        $narrowFilter = $filter->with(new UserFieldCondition('tenant', 'acme'), new ObjectIdCondition('15'));

        self::assertEquals([new ActionCondition('Edited')], $filter->getConditions());
        self::assertEquals([
            new ActionCondition('Edited'),
            new UserFieldCondition('tenant', 'acme'),
            new ObjectIdCondition('15'),
        ], $narrowFilter->getConditions());
    }

    /**
     * A filter can only get more conditions. A second condition on the same
     * field does not replace the first one, so a caller cannot remove a
     * condition that a decorator of the provider added.
     */
    public function testWithNeverReplacesACondition(): void
    {
        $filter = (new ActivityLogFilter(user: ['tenant' => 'acme']))->with(new UserFieldCondition('tenant', 'other'));

        self::assertEquals([
            new UserFieldCondition('tenant', 'acme'),
            new UserFieldCondition('tenant', 'other'),
        ], $filter->getConditions());
    }

    /**
     * PHP gives named arguments of a variadic parameter as string keys. A second
     * call with the same name must not replace the condition of the first call.
     */
    public function testWithNeverReplacesAConditionThatHasTheSameArgumentName(): void
    {
        $acme = new UserFieldCondition('tenant', 'acme');
        $other = new UserFieldCondition('tenant', 'other');

        $filter = (new ActivityLogFilter())->with(tenant: $acme)->with(tenant: $other);

        self::assertSame([$acme, $other], $filter->getConditions());
    }

    public function testWithNoConditionReturnsAnEqualFilter(): void
    {
        $filter = new ActivityLogFilter(action: 'Edited');

        self::assertEquals($filter, $filter->with());
        self::assertNotSame($filter, $filter->with());
    }

    public function testWithAcceptsAConditionOfAnApplication(): void
    {
        $condition = new class implements ActivityLogConditionInterface {};

        self::assertSame([$condition], (new ActivityLogFilter())->with($condition)->getConditions());
    }

    /**
     * @dataProvider invalidUserProvider
     *
     * @param array<mixed> $user
     */
    public function testItRejectsAnInvalidUserCondition(array $user, string $expectedMessage): void
    {
        $this->expectException(InvalidActivityLogFilterException::class);
        $this->expectExceptionMessage($expectedMessage);

        new ActivityLogFilter(user: $user);
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function invalidUserProvider(): iterable
    {
        yield 'no field name' => [['ana'], 'Got the integer key 0.'];
        yield 'empty field name' => [['' => 'ana'], 'field name'];
        // PHP changes the array keys "123" and "-5" to integers
        yield 'field name that is a whole number' => [['123' => 'ana'], 'It cannot be a whole number, for example "5": PHP changes such an array key into an integer. Got the integer key 123.'];
        yield 'field name that is a negative whole number' => [['-5' => 'ana'], 'Got the integer key -5.'];
        yield 'nested field' => [['company.name' => 'Acme'], '"company.name"'];
        yield 'field name with a quote' => [['user"name' => 'ana'], 'Got "user\\"name".'];
        yield 'field name with a space' => [['user name' => 'ana'], 'field name'];
        // characters with a function in the field path of an Elasticsearch query
        yield 'field name with a wildcard' => [['user*' => 'ana'], '"user*"'];
        yield 'field name with a boost' => [['username^2' => 'ana'], '"username^2"'];
        yield 'field name with a line break' => [["username\nSECOND LINE" => 'ana'], 'Got "username\\nSECOND LINE".'];
        yield 'long field name' => [[str_repeat('a', 49).'.'.str_repeat('b', 5000) => 'ana'], 'Got "'.str_repeat('a', 49).'....".'];
        yield 'field name that is not UTF-8' => [["user\xFFname." => 'ana'], 'field name'];
        yield 'array value' => [['username' => ['ana']], '"username"'];
        yield 'null value' => [['username' => null], '"username"'];
        yield 'boolean value' => [['active' => true], '"active"'];
        yield 'float value' => [['id' => 5.5], '"id"'];
    }

    public function testTheMessageForAnInvalidValueShowsALongFieldNameInShortForm(): void
    {
        $this->expectException(InvalidActivityLogFilterException::class);
        $this->expectExceptionMessage('The value of the user field "'.str_repeat('a', 50).'..." must be a string or an integer, got null.');

        new ActivityLogFilter(user: [str_repeat('a', 5000) => null]);
    }

    public function testTheExceptionIsALoggasticException(): void
    {
        $this->expectException(LoggasticException::class);

        new ActivityLogFilter(user: ['username' => null]);
    }

    public function testFieldNamesWithLettersDigitsUnderscoresAndHyphensAreValid(): void
    {
        $filter = new ActivityLogFilter(user: ['user_name-2' => 'ana']);

        self::assertEquals([new UserFieldCondition('user_name-2', 'ana')], $filter->getConditions());
    }

    public function testAFieldNameWithDigitsThatPhpKeepsAsTextIsValid(): void
    {
        // "007" is not the usual form of a whole number, so PHP does not change this array key into an integer
        $filter = new ActivityLogFilter(user: ['007' => 'ana']);

        self::assertEquals([new UserFieldCondition('007', 'ana')], $filter->getConditions());
    }
}
