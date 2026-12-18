<?php

namespace Locastic\Loggastic\Storage\InMemory;

use Locastic\Loggastic\Exception\FilterNotSupportedException;
use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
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
use Locastic\Loggastic\Storage\InMemory\Condition\InMemoryActionConditionApplier;
use Locastic\Loggastic\Storage\InMemory\Condition\InMemoryConditionApplierInterface;
use Locastic\Loggastic\Storage\InMemory\Condition\InMemoryLoggedBeforeConditionApplier;
use Locastic\Loggastic\Storage\InMemory\Condition\InMemoryLoggedFromConditionApplier;
use Locastic\Loggastic\Storage\InMemory\Condition\InMemoryObjectIdConditionApplier;
use Locastic\Loggastic\Storage\InMemory\Condition\InMemoryUserFieldConditionApplier;

/**
 * Keeps activity logs in memory. Intended for test suites that need the full
 * logging flow without a real storage backend; logs do not survive the process.
 */
final class InMemoryActivityLogStorage implements FilterableActivityLogStorageInterface
{
    /**
     * @var array<string, array<int, ActivityLogInterface>>
     */
    private array $logs = [];

    private int $nextId = 1;

    /**
     * One applier for each condition class that this storage can apply.
     *
     * @var array<class-string<ActivityLogConditionInterface>, InMemoryConditionApplierInterface>
     */
    private readonly array $conditionAppliers;

    public function __construct()
    {
        $this->conditionAppliers = [
            ObjectIdCondition::class => new InMemoryObjectIdConditionApplier(),
            ActionCondition::class => new InMemoryActionConditionApplier(),
            UserFieldCondition::class => new InMemoryUserFieldConditionApplier(),
            LoggedFromCondition::class => new InMemoryLoggedFromConditionApplier(),
            LoggedBeforeCondition::class => new InMemoryLoggedBeforeConditionApplier(),
        ];
    }

    public function save(ActivityLogInputInterface $activityLog, string $className): void
    {
        $log = new ActivityLog();
        $log->setId((string) $this->nextId++);
        $log->setAction($activityLog->getAction());
        $log->setLoggedAt(clone $activityLog->getLoggedAt());
        $log->setObjectId($activityLog->getObjectId());
        $log->setObjectClass($className);
        $log->setDataChanges($activityLog->getDataChanges());
        $log->setUser($activityLog->getUser());
        $log->setRequestUrl($activityLog->getRequestUrl());

        if ($activityLog instanceof ContextAwareLogInterface) {
            $log->setContext($activityLog->getContext());
        }

        $this->logs[$className][] = $log;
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
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function findByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        // array_slice() gives a negative number its own meaning: a position from the end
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
        return count($this->filter($className, $filter));
    }

    public function clear(string $className): void
    {
        unset($this->logs[$className]);
    }

    /**
     * The read of findByFilter() and of the two older reads. The older reads keep the
     * limit and the offset of the caller as they are.
     *
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    private function find(string $className, ActivityLogFilter $filter, array $sort, int $limit, int $offset): array
    {
        $logs = $this->filter($className, $filter);
        usort($logs, self::comparator($sort));

        return array_slice($logs, $offset, $limit);
    }

    /**
     * @return array<int, ActivityLogInterface>
     *
     * @throws FilterNotSupportedException when the filter has a condition that this storage cannot apply
     */
    private function filter(string $className, ActivityLogFilter $filter): array
    {
        $conditions = $filter->getConditions();

        // the check of the conditions comes first, so a class with no logs also stops the read
        foreach ($conditions as $condition) {
            if (!isset($this->conditionAppliers[$condition::class])) {
                throw FilterNotSupportedException::forCondition($this, $condition);
            }
        }

        return array_values(array_filter(
            $this->logs[$className] ?? [],
            function (ActivityLogInterface $log) use ($conditions): bool {
                foreach ($conditions as $condition) {
                    if (!$this->conditionAppliers[$condition::class]->matches($condition, $log)) {
                        return false;
                    }
                }

                return true;
            }
        ));
    }

    /**
     * The order is the order of the Doctrine storage: text fields compare as text ("10" comes
     * before "9"), and logs with the same values in the sort fields come in the direction of the
     * first sort field.
     *
     * @param array<string, string> $sort
     */
    private static function comparator(array $sort): callable
    {
        $comparators = [
            'loggedAt' => static fn (ActivityLogInterface $a, ActivityLogInterface $b): int => $a->getLoggedAt()->getTimestamp() <=> $b->getLoggedAt()->getTimestamp(),
            'action' => static fn (ActivityLogInterface $a, ActivityLogInterface $b): int => strcmp((string) $a->getAction(), (string) $b->getAction()),
            'objectId' => static fn (ActivityLogInterface $a, ActivityLogInterface $b): int => strcmp((string) $a->getObjectId(), (string) $b->getObjectId()),
        ];

        return static function (ActivityLogInterface $a, ActivityLogInterface $b) use ($sort, $comparators): int {
            $isFirstDescending = null;

            foreach ($sort as $field => $direction) {
                if (!isset($comparators[$field])) {
                    continue;
                }

                $isDescending = 'desc' === strtolower((string) $direction);
                $isFirstDescending ??= $isDescending;
                $comparison = $comparators[$field]($a, $b);

                if (0 !== $comparison) {
                    return $isDescending ? -$comparison : $comparison;
                }
            }

            // the ID makes the order deterministic
            $comparison = (int) $a->getId() <=> (int) $b->getId();

            return true === $isFirstDescending ? -$comparison : $comparison;
        };
    }
}
