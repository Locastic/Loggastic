<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\Storage;

use Locastic\Loggastic\Filter\Condition\ActivityLogConditionInterface;

/**
 * A condition that an application wrote. No built-in storage knows it.
 */
final class UnknownCondition implements ActivityLogConditionInterface
{
}
