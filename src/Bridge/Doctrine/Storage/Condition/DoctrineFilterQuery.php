<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Doctrine\Storage\Condition;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * The part of the read query that a condition can change. A condition can only
 * add a check that each log must pass, and bind values for that check. It has
 * no method that removes the class condition or the check of another
 * condition, and no method that changes a parameter of one.
 *
 * The SQL text of a check is code of the applier, and never input of a caller.
 * It must be one complete expression with balanced parentheses.
 *
 * @internal
 */
final class DoctrineFilterQuery
{
    private int $parameterCount = 0;

    public function __construct(
        private readonly QueryBuilder $queryBuilder,
        private readonly Connection $connection,
    ) {
    }

    /**
     * Adds an SQL expression that must be true for each log of the result. Put
     * each value into the SQL through createParameter().
     *
     * DBAL puts each expression in parentheses and joins them with AND, so an
     * OR inside the expression does not reach the other conditions.
     */
    public function andWhere(string $sql): void
    {
        $this->queryBuilder->andWhere($sql);
    }

    /**
     * Binds a value and returns its placeholder for the SQL text. Each call
     * gives a new name. Use each placeholder one time, so the SQL does not
     * depend on how DBAL or a driver handles a repeated name.
     *
     * @param string|null $type a DBAL type name, for example Types::DATETIME_IMMUTABLE
     */
    public function createParameter(mixed $value, ?string $type = null): string
    {
        $name = 'condition'.$this->parameterCount++;

        if (null === $type) {
            $this->queryBuilder->setParameter($name, $value);
        } else {
            $this->queryBuilder->setParameter($name, $value, $type);
        }

        return ':'.$name;
    }

    public function getPlatform(): AbstractPlatform
    {
        return $this->connection->getDatabasePlatform();
    }
}
