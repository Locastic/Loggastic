<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Context;

use Locastic\Loggastic\Context\RequestContextProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * @covers \Locastic\Loggastic\Context\RequestContextProvider
 */
final class RequestContextProviderTest extends TestCase
{
    public function testItCollectsNothingByDefault(): void
    {
        $provider = new RequestContextProvider($this->createRequestStack(), $this->createSecurity($this->createSwitchUserToken()));

        self::assertSame([], $provider->getContext());
    }

    public function testItCollectsAllEnabledValues(): void
    {
        $provider = new RequestContextProvider($this->createRequestStack(), $this->createSecurity($this->createSwitchUserToken()), true, true, true);

        self::assertSame([
            'ipAddress' => '203.0.113.7',
            'userAgent' => 'Loggastic-Test/1.0',
            'impersonator' => 'admin',
        ], $provider->getContext());
    }

    /**
     * @dataProvider singleValueProvider
     *
     * @param array<string, string> $expected
     */
    public function testItCollectsOnlyTheEnabledValue(bool $ipAddress, bool $userAgent, bool $impersonator, array $expected): void
    {
        $provider = new RequestContextProvider($this->createRequestStack(), $this->createSecurity($this->createSwitchUserToken()), $ipAddress, $userAgent, $impersonator);

        self::assertSame($expected, $provider->getContext());
    }

    /**
     * @return iterable<string, array{bool, bool, bool, array<string, string>}>
     */
    public static function singleValueProvider(): iterable
    {
        yield 'ip address only' => [true, false, false, ['ipAddress' => '203.0.113.7']];
        yield 'user agent only' => [false, true, false, ['userAgent' => 'Loggastic-Test/1.0']];
        yield 'impersonator only' => [false, false, true, ['impersonator' => 'admin']];
    }

    public function testItLeavesOutRequestValuesWhenThereIsNoRequest(): void
    {
        $provider = new RequestContextProvider(new RequestStack(), $this->createSecurity(null), true, true, true);

        self::assertSame([], $provider->getContext());
    }

    public function testItLeavesOutTheUserAgentWhenTheHeaderIsMissing(): void
    {
        $request = Request::create('/posts/15');
        $request->headers->remove('User-Agent');

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $provider = new RequestContextProvider($requestStack, $this->createSecurity(null), false, true, false);

        self::assertSame([], $provider->getContext());
    }

    public function testItLeavesOutTheImpersonatorWhenTheUserIsNotImpersonated(): void
    {
        $token = new UsernamePasswordToken(new InMemoryUser('paula', null), 'main');
        $provider = new RequestContextProvider(new RequestStack(), $this->createSecurity($token), false, false, true);

        self::assertSame([], $provider->getContext());
    }

    private function createRequestStack(): RequestStack
    {
        $request = Request::create('/posts/15', 'PUT');
        $request->headers->set('User-Agent', 'Loggastic-Test/1.0');
        $request->server->set('REMOTE_ADDR', '203.0.113.7');

        $requestStack = new RequestStack();
        $requestStack->push($request);

        return $requestStack;
    }

    private function createSwitchUserToken(): SwitchUserToken
    {
        $originalToken = new UsernamePasswordToken(new InMemoryUser('admin', null), 'main');

        return new SwitchUserToken(new InMemoryUser('paula', null), 'main', [], $originalToken);
    }

    private function createSecurity(?TokenInterface $token): Security
    {
        $security = $this->createMock(Security::class);
        $security->method('getToken')->willReturn($token);

        return $security;
    }
}
