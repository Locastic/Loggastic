<?php

namespace Locastic\Loggastic\Storage\InMemory;

use Locastic\Loggastic\Filter\ActivityLogFilter;
use Locastic\Loggastic\Model\ContextAwareLogInterface;
use Locastic\Loggastic\Model\Input\ActivityLogInputInterface;
use Locastic\Loggastic\Model\Output\ActivityLog;
use Locastic\Loggastic\Model\Output\ActivityLogInterface;
use Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface;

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
     * @param array<string, string> $sort
     *
     * @return array<int, ActivityLogInterface>
     */
    public function findByFilter(string $className, ActivityLogFilter $filter, array $sort = [], int $limit = 20, int $offset = 0): array
    {
        $logs = $this->filter($className, $filter);
        usort($logs, self::comparator($sort));

        return array_slice($logs, $offset, $limit);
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
     * @return array<int, ActivityLogInterface>
     */
    private function filter(string $className, ActivityLogFilter $filter): array
    {
        return array_values(array_filter(
            $this->logs[$className] ?? [],
            static fn (ActivityLogInterface $log): bool => self::matches($log, $filter)
        ));
    }

    private static function matches(ActivityLogInterface $log, ActivityLogFilter $filter): bool
    {
        if (null !== $filter->getObjectId() && $log->getObjectId() !== $filter->getObjectId()) {
            return false;
        }

        if (null !== $filter->getAction() && $log->getAction() !== $filter->getAction()) {
            return false;
        }

        foreach ($filter->getUser() as $field => $expectedValue) {
            $value = $log->getUser()[$field] ?? null;

            if ((!is_string($value) && !is_int($value)) || (string) $value !== $expectedValue) {
                return false;
            }
        }

        // the other storages keep timestamps to the second
        $loggedAt = $log->getLoggedAt()->getTimestamp();

        if (null !== $filter->getLoggedFrom() && $loggedAt < $filter->getLoggedFrom()->getTimestamp()) {
            return false;
        }

        return null === $filter->getLoggedBefore() || $loggedAt < $filter->getLoggedBefore()->getTimestamp();
    }

    /**
     * @param array<string, string> $sort
     */
    private static function comparator(array $sort): callable
    {
        $extractors = [
            'loggedAt' => static fn (ActivityLogInterface $log) => $log->getLoggedAt()->getTimestamp(),
            'action' => static fn (ActivityLogInterface $log) => $log->getAction(),
            'objectId' => static fn (ActivityLogInterface $log) => $log->getObjectId(),
        ];

        return static function (ActivityLogInterface $a, ActivityLogInterface $b) use ($sort, $extractors): int {
            foreach ($sort as $field => $direction) {
                if (!isset($extractors[$field])) {
                    continue;
                }

                $comparison = $extractors[$field]($a) <=> $extractors[$field]($b);

                if (0 !== $comparison) {
                    return 'desc' === strtolower((string) $direction) ? -$comparison : $comparison;
                }
            }

            // deterministic order and tiebreak, insertion order matches ES behavior
            return (int) $a->getId() <=> (int) $b->getId();
        };
    }
}
