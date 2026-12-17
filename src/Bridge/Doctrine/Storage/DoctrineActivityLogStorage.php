<?php

namespace Locastic\Loggastic\Bridge\Doctrine\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Types\Types;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Exception\OutdatedStorageSchemaException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\ContextAwareLogInterface;
use Locastic\Loggastic\Model\Input\ActivityLogInputInterface;
use Locastic\Loggastic\Model\Output\ActivityLog;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;

/**
 * Stores activity logs in a relational database using Doctrine DBAL.
 * All loggable classes share a single table, discriminated by the object_class column.
 * Timestamps are normalized to UTC before writing.
 */
final class DoctrineActivityLogStorage implements FilterableActivityLogStorageInterface
{
    public const DEFAULT_TABLE = 'loggastic_activity_log';
    public const CONTEXT_COLUMN = 'context_data';

    private const SORTABLE_FIELDS = ['loggedAt' => 'logged_at', 'action' => 'action', 'objectId' => 'object_id'];

    public function __construct(
        private readonly Connection $connection,
        private readonly string $table = self::DEFAULT_TABLE,
    ) {
    }

    public function save(ActivityLogInputInterface $activityLog, string $className): void
    {
        $row = [
            'object_id' => $activityLog->getObjectId(),
            'object_class' => $className,
            'action' => $activityLog->getAction(),
            'logged_at' => \DateTimeImmutable::createFromMutable($activityLog->getLoggedAt())->setTimezone(new \DateTimeZone('UTC')),
            'data_changes' => $activityLog->getDataChanges(),
            'request_url' => $activityLog->getRequestUrl(),
            'user_data' => null !== $activityLog->getUser() ? json_encode($activityLog->getUser(), JSON_THROW_ON_ERROR) : null,
        ];

        // the context column is only written when there is context to save, so
        // tables created before the column existed keep working until context is enabled
        $context = $activityLog instanceof ContextAwareLogInterface ? $activityLog->getContext() : null;
        if (null !== $context) {
            $row[self::CONTEXT_COLUMN] = json_encode($context, JSON_THROW_ON_ERROR);
        }

        try {
            $this->connection->insert($this->table, $row, ['logged_at' => Types::DATETIME_IMMUTABLE]);
        } catch (InvalidFieldNameException $e) {
            if (null === $context) {
                throw $e;
            }

            throw OutdatedStorageSchemaException::missingColumn($this->table, self::CONTEXT_COLUMN, $e);
        }
    }

    /**
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function findByClass(string $className, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        return $this->findByFilter($className, new ActivityLogFilter(), $sort, $limit, $offset);
    }

    /**
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function findByClassAndObjectId(string $className, mixed $objectId, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        return $this->findByFilter($className, new ActivityLogFilter(objectId: null === $objectId ? null : (string) $objectId), $sort, $limit, $offset);
    }

    /**
     * Text conditions use the collation of the database column. With a case-insensitive
     * collation, the default of MySQL and MariaDB, "created" also matches "Created".
     *
     * Logs with the same values in the sort fields come in the direction of the first
     * sort field: a newest-first list shows the log that was saved later first.
     *
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function findByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        $queryBuilder = $this->createFilterQueryBuilder($className, $filter)
            ->select('*')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        $idDirection = null;
        foreach ($sort as $field => $direction) {
            if (isset(self::SORTABLE_FIELDS[$field])) {
                $fieldDirection = 'desc' === strtolower((string) $direction) ? 'DESC' : 'ASC';
                $queryBuilder->addOrderBy(self::SORTABLE_FIELDS[$field], $fieldDirection);
                $idDirection ??= $fieldDirection;
            }
        }

        // The ID makes the order deterministic. It has the direction of the first sort field, so
        // the database can read the rows in the order of an index. With a different direction,
        // MySQL and MariaDB sort all logs of the class for each read.
        $queryBuilder->addOrderBy('id', $idDirection ?? 'ASC');

        return array_map($this->hydrate(...), $queryBuilder->executeQuery()->fetchAllAssociative());
    }

    public function countByFilter(string $className, ActivityLogFilter $filter): int
    {
        return (int) $this->createFilterQueryBuilder($className, $filter)
            ->select('COUNT(*)')
            ->executeQuery()
            ->fetchOne();
    }

    private function createFilterQueryBuilder(string $className, ActivityLogFilter $filter): QueryBuilder
    {
        $queryBuilder = $this->connection->createQueryBuilder()
            ->from($this->table)
            ->where('object_class = :objectClass')
            ->setParameter('objectClass', $className);

        if (null !== $filter->getObjectId()) {
            $queryBuilder->andWhere('object_id = :objectId')->setParameter('objectId', $filter->getObjectId());
        }

        if (null !== $filter->getAction()) {
            $queryBuilder->andWhere('action = :action')->setParameter('action', $filter->getAction());
        }

        $userCondition = 0;
        foreach ($filter->getUser() as $field => $value) {
            // each named parameter is used one time, so the SQL does not depend on how DBAL or a driver handles a repeated name
            $fieldParameter = 'userField'.$userCondition;
            $typeFieldParameter = 'userTypeField'.$userCondition;
            $valueParameter = 'userValue'.$userCondition++;

            $queryBuilder
                ->andWhere($this->getUserConditionSql(':'.$fieldParameter, ':'.$typeFieldParameter, ':'.$valueParameter, $value))
                ->setParameter($fieldParameter, $this->getUserFieldReference($field))
                ->setParameter($typeFieldParameter, $this->getUserFieldReference($field))
                ->setParameter($valueParameter, $value);
        }

        // logged_at holds UTC times with a precision of one second
        if (null !== $filter->getLoggedFrom()) {
            $queryBuilder
                ->andWhere('logged_at >= :loggedFrom')
                ->setParameter('loggedFrom', $filter->getLoggedFrom()->setTimezone(new \DateTimeZone('UTC')), Types::DATETIME_IMMUTABLE);
        }

        if (null !== $filter->getLoggedBefore()) {
            $queryBuilder
                ->andWhere('logged_at < :loggedBefore')
                ->setParameter('loggedBefore', $filter->getLoggedBefore()->setTimezone(new \DateTimeZone('UTC')), Types::DATETIME_IMMUTABLE);
        }

        return $queryBuilder;
    }

    /**
     * SQL that is true when one field of the user_data JSON column has the value, saved as
     * text or as a whole number. The other storages compare the same two types.
     *
     * The first part compares the text form of the saved value. Each database platform has
     * its own JSON functions, and SQL has no common syntax for them. The second part checks
     * the JSON type, because the text form alone also matches other types: "true" matches
     * the boolean true, "null" matches a JSON null, and "5.5" matches a decimal number.
     *
     * The two parts are one CASE expression, and not two conditions, for two reasons. The
     * type check runs only for the rows that have the value. And the query planner sees one
     * condition: with two conditions, PostgreSQL expects fewer rows and then reads and sorts
     * all logs of the class for each page.
     */
    private function getUserConditionSql(string $fieldPlaceholder, string $typeFieldPlaceholder, string $valuePlaceholder, string $value): string
    {
        $platform = $this->connection->getDatabasePlatform();

        [$textSql, $typeSql, $false] = match (true) {
            $platform instanceof SQLitePlatform => [
                sprintf('CAST(json_extract(user_data, %s) AS TEXT)', $fieldPlaceholder),
                sprintf("json_type(user_data, %s) IN ('text', 'integer')", $typeFieldPlaceholder),
                '0',
            ],
            $platform instanceof AbstractMySQLPlatform => [
                sprintf('JSON_UNQUOTE(JSON_EXTRACT(user_data, %s))', $fieldPlaceholder),
                sprintf("JSON_TYPE(JSON_EXTRACT(user_data, %s)) IN ('STRING', 'INTEGER', 'UNSIGNED INTEGER')", $typeFieldPlaceholder),
                '0',
            ],
            $platform instanceof PostgreSQLPlatform => [
                sprintf('json_extract_path_text(CAST(user_data AS JSON), %s)', $fieldPlaceholder),
                // PostgreSQL has one type for all numbers. A number that has the text of a whole number is a whole number.
                sprintf(
                    1 === preg_match('/^-?[0-9]+$/D', $value) ? "json_typeof(json_extract_path(CAST(user_data AS JSON), %s)) IN ('string', 'number')" : "json_typeof(json_extract_path(CAST(user_data AS JSON), %s)) = 'string'",
                    $typeFieldPlaceholder
                ),
                'false',
            ],
            default => throw new FilterNotSupportedException(sprintf('The Doctrine storage cannot filter activity logs by user on the database platform "%s". The user filter works on SQLite, MySQL, MariaDB and PostgreSQL.', get_debug_type($platform))),
        };

        return sprintf('CASE WHEN %s = %s THEN %s ELSE %s END', $textSql, $valuePlaceholder, $typeSql, $false);
    }

    /**
     * The value for the field placeholders of getUserConditionSql(): a JSON path on SQLite, MySQL
     * and MariaDB, the field name on PostgreSQL. The filter allows only letters, digits,
     * "_" and "-" in a field name, so the quoted path needs no escaping.
     */
    private function getUserFieldReference(string $field): string
    {
        if ($this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return $field;
        }

        return '$."'.$field.'"';
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ActivityLog
    {
        $activityLog = new ActivityLog();
        $activityLog->setId((string) $row['id']);
        $activityLog->setAction($row['action']);
        $activityLog->setLoggedAt(new \DateTime($row['logged_at'], new \DateTimeZone('UTC')));
        $activityLog->setObjectId($row['object_id']);
        $activityLog->setObjectClass($row['object_class']);
        $activityLog->setDataChanges($row['data_changes']);
        $activityLog->setUser(null !== $row['user_data'] ? json_decode($row['user_data'], true, 512, JSON_THROW_ON_ERROR) : null);
        $activityLog->setRequestUrl($row['request_url']);
        $activityLog->setContext(isset($row[self::CONTEXT_COLUMN]) ? json_decode($row[self::CONTEXT_COLUMN], true, 512, JSON_THROW_ON_ERROR) : null);

        return $activityLog;
    }
}
