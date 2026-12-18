<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Filter\Condition;

use Locastic\Loggastic\Filter\ActivityLogFilter;

/**
 * One condition of an activity log filter, for example "the action is Edited".
 * A log must match each condition of the filter.
 *
 * A condition is a value. It checks its own input when it is created, so no
 * storage gets a value that it cannot put into a query. A condition does not
 * know how a storage applies it.
 *
 * The built-in storages apply the conditions of this namespace. For another
 * condition class they stop the read with FilterNotSupportedException.
 *
 * @see ActivityLogFilter
 */
interface ActivityLogConditionInterface
{
}
