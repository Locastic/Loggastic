<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Filter\Condition;

use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;

/**
 * Only the logs in which one field of the saved user data has the given value,
 * for example the field "username" with the value "admin".
 *
 * The condition compares the complete value. A saved value matches only if it
 * is text or a whole number. A log without a user never matches.
 */
final class UserFieldCondition implements ActivityLogConditionInterface
{
    /**
     * A field name of the saved user data. Three places put the name into a
     * query with no escape, because this pattern permits no character that has
     * a function there: the JSON path of the Doctrine storage ("$.\"name\""),
     * the field path of the Elasticsearch phrase query ("user.name", where "*"
     * and "^" have a function) and the path of its exact check (split at ".").
     * Check the three places before you permit another character.
     */
    private const FIELD_PATTERN = '/^[A-Za-z0-9_-]+$/D';

    private readonly string $value;

    /**
     * @param string     $field field name of the saved user data. It can have letters, digits, "_" and "-". It cannot be a whole number, for example "5"
     * @param string|int $value the value that the field must have
     *
     * @throws InvalidActivityLogFilterException when the field name has another character, or when the value is not a string or an integer
     */
    public function __construct(private readonly string $field, mixed $value)
    {
        // PHP changes an array key such as "5" into an integer. Such a name then reads an element
        // of a list in one storage and a field with that name in another one.
        if (1 !== preg_match(self::FIELD_PATTERN, $field) || is_int(array_key_first([$field => true]))) {
            throw InvalidActivityLogFilterException::invalidUserField($field);
        }

        if (!is_string($value) && !is_int($value)) {
            throw InvalidActivityLogFilterException::invalidUserValue($field, $value);
        }

        $this->value = (string) $value;
    }

    public function getField(): string
    {
        return $this->field;
    }

    public function getValue(): string
    {
        return $this->value;
    }
}
