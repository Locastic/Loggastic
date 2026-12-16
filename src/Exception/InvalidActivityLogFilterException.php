<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Exception;

/**
 * Thrown when an activity log filter gets a condition that no storage can apply.
 */
final class InvalidActivityLogFilterException extends LoggasticException
{
    public static function invalidUserField(mixed $field): self
    {
        return new self(sprintf(
            'The user condition needs a field name of the saved user data as key, for example ["username" => "admin"]. A field name can have letters, digits, "_" and "-". Got %s.',
            is_string($field) ? '"'.$field.'"' : get_debug_type($field)
        ));
    }

    public static function invalidUserValue(string $field, mixed $value): self
    {
        return new self(sprintf(
            'The value of the user field "%s" must be a string or an integer, got %s.',
            $field,
            get_debug_type($value)
        ));
    }
}
