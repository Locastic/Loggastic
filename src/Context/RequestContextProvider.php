<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Context;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;

/**
 * Collects the client IP address, the user agent and the impersonator of the
 * current request. Each value is opt-in and is left out when it is not available
 * (for example in a console command).
 */
final class RequestContextProvider implements ActivityLogContextProviderInterface
{
    public const IP_ADDRESS = 'ipAddress';
    public const USER_AGENT = 'userAgent';
    public const IMPERSONATOR = 'impersonator';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly Security $security,
        private readonly bool $ipAddressEnabled = false,
        private readonly bool $userAgentEnabled = false,
        private readonly bool $impersonatorEnabled = false,
    ) {
    }

    public function getContext(): array
    {
        $context = [];

        $request = $this->ipAddressEnabled || $this->userAgentEnabled ? $this->requestStack->getCurrentRequest() : null;

        if ($this->ipAddressEnabled && null !== $ipAddress = $request?->getClientIp()) {
            $context[self::IP_ADDRESS] = $ipAddress;
        }

        if ($this->userAgentEnabled && null !== $userAgent = $request?->headers->get('User-Agent')) {
            $context[self::USER_AGENT] = $userAgent;
        }

        if ($this->impersonatorEnabled) {
            $token = $this->security->getToken();

            if ($token instanceof SwitchUserToken) {
                $context[self::IMPERSONATOR] = $token->getOriginalToken()->getUserIdentifier();
            }
        }

        return $context;
    }
}
