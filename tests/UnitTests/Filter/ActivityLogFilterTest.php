<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Filter;

use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Exception\LoggasticException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Filter\ActivityLogFilter
 */
final class ActivityLogFilterTest extends TestCase
{
    public function testAFilterWithoutArgumentsHasNoConditions(): void
    {
        $filter = new ActivityLogFilter();

        self::assertNull($filter->getObjectId());
        self::assertNull($filter->getAction());
        self::assertSame([], $filter->getUser());
        self::assertNull($filter->getLoggedFrom());
        self::assertNull($filter->getLoggedBefore());
    }

    public function testItKeepsTheGivenConditions(): void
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

        self::assertSame('15', $filter->getObjectId());
        self::assertSame('Edited', $filter->getAction());
        self::assertSame(['username' => 'ana'], $filter->getUser());
        self::assertEquals($from, $filter->getLoggedFrom());
        self::assertEquals($before, $filter->getLoggedBefore());
    }

    public function testObjectIdAndUserValuesAreKeptAsStrings(): void
    {
        $filter = new ActivityLogFilter(objectId: 15, user: ['id' => 5, 'username' => 'ana']);

        self::assertSame('15', $filter->getObjectId());
        self::assertSame(['id' => '5', 'username' => 'ana'], $filter->getUser());
    }

    public function testObjectIdAcceptsAnObjectWithAStringForm(): void
    {
        // for example a UUID object of symfony/uid or ramsey/uuid
        $uuid = new class implements \Stringable {
            public function __toString(): string
            {
                return '0196f3b2-7c3a-7e11-9d7e-2f1f6c1b8a55';
            }
        };

        self::assertSame('0196f3b2-7c3a-7e11-9d7e-2f1f6c1b8a55', (new ActivityLogFilter(objectId: $uuid))->getObjectId());
    }

    public function testALaterChangeOfAGivenDateDoesNotChangeTheFilter(): void
    {
        $from = new \DateTime('2026-07-03 00:00:00', new \DateTimeZone('UTC'));

        $filter = new ActivityLogFilter(loggedFrom: $from);
        $from->modify('+1 year');

        self::assertSame('2026-07-03', $filter->getLoggedFrom()?->format('Y-m-d'));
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

        self::assertSame(['user_name-2' => 'ana'], $filter->getUser());
    }

    public function testAFieldNameWithDigitsThatPhpKeepsAsTextIsValid(): void
    {
        // "007" is not the usual form of a whole number, so PHP does not change this array key into an integer
        $filter = new ActivityLogFilter(user: ['007' => 'ana']);

        self::assertSame(['007' => 'ana'], $filter->getUser());
    }
}
