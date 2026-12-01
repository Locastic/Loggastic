<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\Fixtures\App\Context;

use Locastic\Loggastic\Context\ActivityLogContextProviderInterface;

final class TenantContextProvider implements ActivityLogContextProviderInterface
{
    public function getContext(): array
    {
        return ['tenant' => 'acme'];
    }
}
