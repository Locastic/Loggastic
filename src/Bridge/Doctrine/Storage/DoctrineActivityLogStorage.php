<?php

namespace Locastic\Loggastic\Bridge\Doctrine\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Types\Types;
use Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineActionConditionApplier;
use Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineConditionApplierInterface;
use Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineFilterQuery;
use Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineLoggedBeforeConditionApplier;
use Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineLoggedFromConditionApplier;
use Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineObjectIdConditionApplier;
use Locastic\Loggastic\Bridge\Doctrine\Storage\Condition\DoctrineUserFieldConditionApplier;
use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Exception\OutdatedStorageSchemaException;
use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Filter\Condition\ActionCondition;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\LoggedBeforeCondition;
use Locastic\Loggastic\Filter\Condition\LoggedFromCondition;
use Locastic\Loggastic\Filter\Condition\ObjectIdCondition;
use Locastic\Loggastic\Filter\Condition\UserFieldCondition;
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

    /**
     * One applier for each condition class that this storage can apply.
     *
     * @var array<class-string<ActivityLogConditionInterface>, DoctrineConditionApplierInterface>
     */
    private readonly array $conditionAppliers;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $table = self::DEFAULT_TABLE,
    ) {
        $this->conditionAppliers = [
            ObjectIdCondition::class => new DoctrineObjectIdConditionApplier(),
            ActionCondition::class => new DoctrineActionConditionApplier(),
            UserFieldCondition::class => new DoctrineUserFieldConditionApplier(),
            LoggedFromCondition::class => new DoctrineLoggedFromConditionApplier(),
            LoggedBeforeCondition::class => new DoctrineLoggedBeforeConditionApplier(),
        ];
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
        return $this->find($className, new ActivityLogFilter(), $sort, $limit, $offset);
    }

    /**
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function findByClassAndObjectId(string $className, mixed $objectId, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        return $this->find($className, new ActivityLogFilter(objectId: null === $objectId ? null : (string) $objectId), $sort, $limit, $offset);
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
        // each database platform treats a negative number in its own way: an error, or all logs
        if ($limit < 0) {
            throw InvalidActivityLogFilterException::negativeNumber('limit', $limit);
        }

        if ($offset < 0) {
            throw InvalidActivityLogFilterException::negativeNumber('offset', $offset);
        }

        return $this->find($className, $filter, $sort, $limit, $offset);
    }

    public function countByFilter(string $className, ActivityLogFilter $filter): int
    {
        return (int) $this->createFilterQueryBuilder($className, $filter)
            ->select('COUNT(*)')
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * The read of findByFilter() and of the two older reads. The older reads keep the limit
     * and the offset of the caller as they are.
     *
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    private function find(string $className, ActivityLogFilter $filter, array $sort, int $limit, int $offset): array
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

    /**
     * The class condition comes first. Each condition of the filter then adds one check
     * through DoctrineFilterQuery, which can only make the result smaller.
     *
     * @throws FilterNotSupportedException when the filter has a condition that this storage cannot apply
     */
    private function createFilterQueryBuilder(string $className, ActivityLogFilter $filter): QueryBuilder
    {
        $queryBuilder = $this->connection->createQueryBuilder()
            ->from($this->table)
            ->where('object_class = :objectClass')
            ->setParameter('objectClass', $className);

        $query = new DoctrineFilterQuery($queryBuilder, $this->connection);

        foreach ($filter->getConditions() as $condition) {
            $applier = $this->conditionAppliers[$condition::class] ?? throw FilterNotSupportedException::forCondition($this, $condition);
            $applier->apply($condition, $query);
        }

        return $queryBuilder;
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
