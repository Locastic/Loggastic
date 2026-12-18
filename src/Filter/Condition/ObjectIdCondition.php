<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Filter\Condition;

/**
 * Only the logs of one object. The condition compares the complete identifier:
 * "15" does not match "15-b".
 */
final class ObjectIdCondition implements ActivityLogConditionInterface
{
    private readonly string $objectId;

    /**
     * @param string|int|\Stringable $objectId identifier of the logged object, for example an integer, a string or a UUID object
     */
    public function __construct(string|int|\Stringable $objectId)
    {
        $this->objectId = (string) $objectId;
    }

    public function getObjectId(): string
    {
        return $this->objectId;
    }
}
