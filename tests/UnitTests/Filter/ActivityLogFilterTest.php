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
        yield 'no field name' => [['ana'], 'field name'];
        yield 'empty field name' => [['' => 'ana'], 'field name'];
        yield 'nested field' => [['company.name' => 'Acme'], '"company.name"'];
        yield 'field name with a quote' => [['user"name' => 'ana'], 'field name'];
        yield 'field name with a space' => [['user name' => 'ana'], 'field name'];
        yield 'array value' => [['username' => ['ana']], '"username"'];
        yield 'null value' => [['username' => null], '"username"'];
        yield 'boolean value' => [['active' => true], '"active"'];
        yield 'float value' => [['id' => 5.5], '"id"'];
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
}
