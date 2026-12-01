<?php

declare(strict_types=1);

namespace Locastic\Loggastic\EventListener;

use Locastic\Loggastic\Context\ActivityLogContextProviderInterface;
use Locastic\Loggastic\Event\PreDispatchActivityLogMessageEvent;
use Locastic\Loggastic\Message\ContextAwareActivityLogMessageInterface;

/**
 * Adds the data of all context providers to the activity log message before
 * it is dispatched. Data already set on the message wins over provider data.
 */
final class ActivityLogContextListener
{
    /**
     * @param iterable<ActivityLogContextProviderInterface> $contextProviders
     */
    public function __construct(private readonly iterable $contextProviders)
    {
    }

    public function __invoke(PreDispatchActivityLogMessageEvent $event): void
    {
        $message = $event->getActivityLogMessage();

        if (!$message instanceof ContextAwareActivityLogMessageInterface) {
            return;
        }

        $context = [];
        foreach ($this->contextProviders as $contextProvider) {
            $context = array_merge($context, $contextProvider->getContext());
        }

        $context = array_merge($context, $message->getContext() ?? []);

        if ([] !== $context) {
            $message->setContext($context);
        }
    }
}
