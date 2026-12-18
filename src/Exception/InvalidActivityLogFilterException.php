<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Exception;

/**
 * Thrown when a read by filter gets an argument that no storage can apply: an
 * invalid condition of the activity log filter, or a negative limit or offset.
 */
final class InvalidActivityLogFilterException extends LoggasticException
{
    private const MAX_NAME_LENGTH = 50;

    public static function invalidUserField(mixed $field): self
    {
        return new self(sprintf(
            'The user condition needs a field name of the saved user data as key, for example ["username" => "admin"]. A field name can have letters, digits, "_" and "-". It cannot be a whole number, for example "5": PHP changes such an array key into an integer. Got %s.',
            match (true) {
                is_string($field) => self::quote($field),
                is_int($field) => sprintf('the integer key %d', $field),
                default => 'the key '.get_debug_type($field),
            }
        ));
    }

    public static function invalidUserValue(string $field, mixed $value): self
    {
        return new self(sprintf(
            'The value of the user field %s must be a string or an integer, got %s.',
            self::quote($field),
            get_debug_type($value)
        ));
    }

    /**
     * @param string $argument "limit" or "offset"
     */
    public static function negativeNumber(string $argument, int $value): self
    {
        return new self(sprintf('The %s of a read by filter must be 0 or more, got %d.', $argument, $value));
    }

    /**
     * The name can come from the input of a user, so the message shows it as
     * one line of a limited length.
     */
    private static function quote(string $name): string
    {
        $shortName = strlen($name) > self::MAX_NAME_LENGTH ? substr($name, 0, self::MAX_NAME_LENGTH).'...' : $name;

        return json_encode($shortName, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR);
    }
}
