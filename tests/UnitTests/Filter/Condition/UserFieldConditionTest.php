<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Filter\Condition;

use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\UserFieldCondition;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Filter\Condition\UserFieldCondition
 */
final class UserFieldConditionTest extends TestCase
{
    public function testItKeepsTheFieldAndTheValueAsText(): void
    {
        $condition = new UserFieldCondition('id', 5);

        self::assertInstanceOf(ActivityLogConditionInterface::class, $condition);
        self::assertSame('id', $condition->getField());
        self::assertSame('5', $condition->getValue());
        self::assertSame('ana', (new UserFieldCondition('user_name-2', 'ana'))->getValue());
    }

    /**
     * The storages put the field name into a JSON path and into the field path
     * of an Elasticsearch query, so the condition itself checks the name. A
     * storage or an application cannot forget the check.
     *
     * @dataProvider provideInvalidFieldNames
     */
    public function testItRejectsAFieldNameWithOtherCharacters(string $field, string $expectedMessage): void
    {
        $this->expectException(InvalidActivityLogFilterException::class);
        $this->expectExceptionMessage($expectedMessage);

        new UserFieldCondition($field, 'ana');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidFieldNames(): iterable
    {
        yield 'empty' => ['', 'field name'];
        yield 'nested field' => ['company.name', 'Got "company.name".'];
        yield 'quote' => ['user"name', 'Got "user\\"name".'];
        yield 'space' => ['user name', 'Got "user name".'];
        yield 'wildcard' => ['user*', 'Got "user*".'];
        yield 'boost' => ['username^2', 'Got "username^2".'];
        yield 'line break at the end' => ["username\n", 'Got "username\\n".'];
        // PHP changes such a name into an integer array key: one storage then reads an element of a list
        yield 'whole number' => ['5', 'It cannot be a whole number, for example "5": PHP changes such an array key into an integer. Got "5".'];
        yield 'zero' => ['0', 'Got "0".'];
        yield 'negative whole number' => ['-5', 'Got "-5".'];
    }

    /**
     * @dataProvider provideFieldNamesThatPhpKeepsAsText
     */
    public function testAFieldNameWithDigitsThatPhpKeepsAsTextIsValid(string $field): void
    {
        self::assertSame($field, (new UserFieldCondition($field, 'ana'))->getField());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideFieldNamesThatPhpKeepsAsText(): iterable
    {
        yield 'zero at the start' => ['007'];
        yield 'digits and a letter' => ['5a'];
        yield 'two hyphens' => ['--5'];
        yield 'number that is too large for an integer' => ['99999999999999999999'];
    }

    /**
     * @dataProvider provideInvalidValues
     */
    public function testItRejectsAValueThatIsNotTextOrAWholeNumber(mixed $value, string $expectedType): void
    {
        $this->expectException(InvalidActivityLogFilterException::class);
        $this->expectExceptionMessage('The value of the user field "id" must be a string or an integer, got '.$expectedType.'.');

        new UserFieldCondition('id', $value);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideInvalidValues(): iterable
    {
        yield 'decimal number' => [5.5, 'float'];
        yield 'boolean' => [true, 'bool'];
        yield 'no value' => [null, 'null'];
        yield 'list' => [['ana'], 'array'];
    }
}
