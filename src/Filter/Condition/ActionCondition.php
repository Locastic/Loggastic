<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Filter\Condition;

/**
 * Only the logs with one action. The condition compares the complete action
 * name: "Created" does not match "Created by import".
 */
final class ActionCondition implements ActivityLogConditionInterface
{
    /**
     * @param string $action action name, for example ActivityLogAction::EDITED or a custom action name
     */
    public function __construct(private readonly string $action)
    {
    }

    public function getAction(): string
    {
        return $this->action;
    }
}
