<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Doctrine\Storage\Condition;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\UserFieldCondition;

/**
 * True when one field of the user_data JSON column has the value, saved as
 * text or as a whole number. The other storages compare the same two types.
 *
 * The first part of the SQL compares the text form of the saved value. Each
 * database platform has its own JSON functions, and SQL has no common syntax
 * for them. The second part checks the JSON type, because the text form alone
 * also matches other types: "true" matches the boolean true, "null" matches a
 * JSON null, and "5.5" matches a decimal number.
 *
 * The two parts are one CASE expression, and not two conditions, for two
 * reasons. The type check runs only for the rows that have the value. And the
 * query planner sees one condition: with two conditions, PostgreSQL expects
 * fewer rows and then reads and sorts all logs of the class for each page.
 *
 * @internal
 */
final class DoctrineUserFieldConditionApplier implements DoctrineConditionApplierInterface
{
    public function apply(ActivityLogConditionInterface $condition, DoctrineFilterQuery $query): void
    {
        \assert($condition instanceof UserFieldCondition);

        $platform = $query->getPlatform();
        $value = $condition->getValue();

        // the check of the platform comes first, so an unknown platform binds no parameter
        $sqlParts = match (true) {
            $platform instanceof SQLitePlatform => [
                'CAST(json_extract(user_data, %s) AS TEXT)',
                "json_type(user_data, %s) IN ('text', 'integer')",
                '0',
            ],
            $platform instanceof AbstractMySQLPlatform => [
                'JSON_UNQUOTE(JSON_EXTRACT(user_data, %s))',
                "JSON_TYPE(JSON_EXTRACT(user_data, %s)) IN ('STRING', 'INTEGER', 'UNSIGNED INTEGER')",
                '0',
            ],
            $platform instanceof PostgreSQLPlatform => [
                'json_extract_path_text(CAST(user_data AS JSON), %s)',
                // PostgreSQL has one type for all numbers. A number that has the text of a whole number is a whole number.
                1 === preg_match('/^-?[0-9]+$/D', $value)
                    ? "json_typeof(json_extract_path(CAST(user_data AS JSON), %s)) IN ('string', 'number')"
                    : "json_typeof(json_extract_path(CAST(user_data AS JSON), %s)) = 'string'",
                'false',
            ],
            default => throw new FilterNotSupportedException(sprintf('The Doctrine storage cannot filter activity logs by user on the database platform "%s". The user filter works on SQLite, MySQL, MariaDB and PostgreSQL.', get_debug_type($platform))),
        };

        [$textSql, $typeSql, $false] = $sqlParts;
        $fieldReference = self::getFieldReference($platform, $condition->getField());

        $query->andWhere(sprintf(
            'CASE WHEN %s = %s THEN %s ELSE %s END',
            sprintf($textSql, $query->createParameter($fieldReference)),
            $query->createParameter($value),
            sprintf($typeSql, $query->createParameter($fieldReference)),
            $false
        ));
    }

    /**
     * A JSON path on SQLite, MySQL and MariaDB, the field name on PostgreSQL.
     * UserFieldCondition permits only letters, digits, "_" and "-" in a field
     * name, so the quoted path needs no escaping.
     */
    private static function getFieldReference(AbstractPlatform $platform, string $field): string
    {
        if ($platform instanceof PostgreSQLPlatform) {
            return $field;
        }

        return '$."'.$field.'"';
    }
}
