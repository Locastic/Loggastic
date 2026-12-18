<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Filter;

use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;
use Locastic\Loggastic\Filter\Condition\ActionCondition;
use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;
use Locastic\Loggastic\Filter\Condition\LoggedBeforeCondition;
use Locastic\Loggastic\Filter\Condition\LoggedFromCondition;
use Locastic\Loggastic\Filter\Condition\ObjectIdCondition;
use Locastic\Loggastic\Filter\Condition\UserFieldCondition;

/**
 * Conditions for reading the activity logs of one loggable class. A log must
 * match all conditions. A filter without conditions matches every log.
 *
 * The arguments of the constructor are the short form: each one that is not
 * null becomes one condition object, and the user argument gives one condition
 * object for each field. Text conditions compare the complete
 * value: the action "Created" does not match "Created by import". Stored
 * timestamps have a precision of one second.
 *
 * A filter can only get more conditions. No method removes or replaces one,
 * so each condition can only make the result smaller.
 */
final class ActivityLogFilter
{
    /** @var array<int, ActivityLogConditionInterface> */
    private array $conditions = [];

    /**
     * @param string|int|\Stringable|null $objectId     identifier of the logged object, for example an integer, a string or a UUID object
     * @param string|null                 $action       action name, for example ActivityLogAction::EDITED or a custom action name
     * @param array<string, string|int>   $user         fields of the saved user data and the value that each one must have, for example ['username' => 'admin']. A saved value matches only if it is text or a whole number
     * @param \DateTimeInterface|null     $loggedFrom   only logs from this time or later
     * @param \DateTimeInterface|null     $loggedBefore only logs earlier than this time
     *
     * @throws InvalidActivityLogFilterException when the user condition has an invalid field name or value
     */
    public function __construct(
        string|int|\Stringable|null $objectId = null,
        ?string $action = null,
        array $user = [],
        ?\DateTimeInterface $loggedFrom = null,
        ?\DateTimeInterface $loggedBefore = null,
    ) {
        if (null !== $objectId) {
            $this->conditions[] = new ObjectIdCondition($objectId);
        }

        if (null !== $action) {
            $this->conditions[] = new ActionCondition($action);
        }

        foreach ($user as $field => $value) {
            // PHP changes an array key such as "5" into an integer, and a list has integer keys
            if (!is_string($field)) {
                throw InvalidActivityLogFilterException::invalidUserField($field);
            }

            $this->conditions[] = new UserFieldCondition($field, $value);
        }

        if (null !== $loggedFrom) {
            $this->conditions[] = new LoggedFromCondition($loggedFrom);
        }

        if (null !== $loggedBefore) {
            $this->conditions[] = new LoggedBeforeCondition($loggedBefore);
        }
    }

    /**
     * Returns a new filter that has the conditions of this filter and the given
     * conditions. A decorator of the activity log provider uses it to limit a
     * read, for example to the tenant of the user.
     *
     * A condition on a field that already has a condition does not replace it:
     * a log must match both.
     */
    public function with(ActivityLogConditionInterface ...$conditions): self
    {
        $filter = clone $this;
        $filter->conditions = [...$this->conditions, ...array_values($conditions)];

        return $filter;
    }

    /**
     * A storage applies each of these conditions, or it stops the read.
     *
     * @return array<int, ActivityLogConditionInterface>
     */
    public function getConditions(): array
    {
        return $this->conditions;
    }
}
