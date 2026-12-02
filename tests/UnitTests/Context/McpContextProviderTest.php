<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Context;

use Locastic\Loggastic\Context\McpContextProvider;
use Mcp\Schema\JsonRpc\Request;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Request\ListToolsRequest;
use Mcp\Server\Session\InMemorySessionStore;
use Mcp\Server\Session\Session;
use Mcp\Server\Session\SessionInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\Context\McpContextProvider
 */
final class McpContextProviderTest extends TestCase
{
    public function testItCollectsNothingWithoutAnMcpToolCall(): void
    {
        self::assertSame([], (new McpContextProvider())->getContext());
    }

    public function testItTakesTheClientFromTheRequestMeta(): void
    {
        // MCP 2026-07-28: each request carries the client info in "_meta".
        $request = $this->createToolCall('update_product_price', ['name' => 'claude-code', 'version' => '2.1.0']);

        $provider = new McpContextProvider();
        $provider->onMcpRequest($this->createRequestEvent($request, $this->createSession()));

        self::assertSame([
            'mcpTool' => 'update_product_price',
            'mcpClientName' => 'claude-code',
            'mcpClientVersion' => '2.1.0',
        ], $provider->getContext());
    }

    public function testItTakesTheClientFromTheSessionForEarlierMcpVersions(): void
    {
        // MCP 2025-11-25 and earlier: only the "initialize" request carries the
        // client info, and the SDK keeps it in the session.
        $session = $this->createSession(['name' => 'cursor-vscode', 'version' => '1.0.0']);

        $provider = new McpContextProvider();
        $provider->onMcpRequest($this->createRequestEvent($this->createToolCall('rename_product'), $session));

        self::assertSame([
            'mcpTool' => 'rename_product',
            'mcpClientName' => 'cursor-vscode',
            'mcpClientVersion' => '1.0.0',
        ], $provider->getContext());
    }

    public function testTheRequestMetaWinsOverTheSession(): void
    {
        $request = $this->createToolCall('rename_product', ['name' => 'claude-code', 'version' => '2.1.0']);
        $session = $this->createSession(['name' => 'cursor-vscode', 'version' => '1.0.0']);

        $provider = new McpContextProvider();
        $provider->onMcpRequest($this->createRequestEvent($request, $session));

        self::assertSame([
            'mcpTool' => 'rename_product',
            'mcpClientName' => 'claude-code',
            'mcpClientVersion' => '2.1.0',
        ], $provider->getContext());
    }

    /**
     * @dataProvider incompleteClientInfoProvider
     *
     * @param array<string, string> $expected
     */
    public function testItLeavesOutClientValuesThatAreMissingOrInvalid(mixed $clientInfo, array $expected): void
    {
        $session = $this->createSession($clientInfo);

        $provider = new McpContextProvider();
        $provider->onMcpRequest($this->createRequestEvent($this->createToolCall('rename_product'), $session));

        self::assertSame(['mcpTool' => 'rename_product'] + $expected, $provider->getContext());
    }

    /**
     * @return iterable<string, array{mixed, array<string, string>}>
     */
    public static function incompleteClientInfoProvider(): iterable
    {
        yield 'no client info' => [null, []];
        yield 'client info is not an object' => ['claude-code', []];
        yield 'name only' => [['name' => 'claude-code'], ['mcpClientName' => 'claude-code']];
        yield 'version only' => [['version' => '2.1.0'], ['mcpClientVersion' => '2.1.0']];
        yield 'values are not strings' => [['name' => 42, 'version' => ['2.1.0']], []];
        yield 'values are empty' => [['name' => '', 'version' => ''], []];
    }

    public function testAnInvalidRequestMetaFallsBackToTheSession(): void
    {
        $request = (new CallToolRequest('rename_product', []))->withMeta(['io.modelcontextprotocol/clientInfo' => 'claude-code']);
        $session = $this->createSession(['name' => 'cursor-vscode', 'version' => '1.0.0']);

        $provider = new McpContextProvider();
        $provider->onMcpRequest($this->createRequestEvent($request, $session));

        self::assertSame([
            'mcpTool' => 'rename_product',
            'mcpClientName' => 'cursor-vscode',
            'mcpClientVersion' => '1.0.0',
        ], $provider->getContext());
    }

    public function testItIgnoresMcpRequestsThatAreNoToolCall(): void
    {
        $provider = new McpContextProvider();
        $provider->onMcpRequest($this->createRequestEvent(new ListToolsRequest(), $this->createSession(['name' => 'claude-code', 'version' => '2.1.0'])));

        self::assertSame([], $provider->getContext());
    }

    public function testANewMcpRequestReplacesTheValuesOfThePreviousToolCall(): void
    {
        $session = $this->createSession(['name' => 'claude-code', 'version' => '2.1.0']);

        $provider = new McpContextProvider();
        $provider->onMcpRequest($this->createRequestEvent($this->createToolCall('create_product'), $session));
        $provider->onMcpRequest($this->createRequestEvent($this->createToolCall('rename_product'), $session));

        self::assertSame('rename_product', $provider->getContext()['mcpTool']);

        $provider->onMcpRequest($this->createRequestEvent(new ListToolsRequest(), $session));

        self::assertSame([], $provider->getContext());
    }

    public function testTheResponseEndsTheToolCall(): void
    {
        $provider = new McpContextProvider();
        $provider->onMcpRequest($this->createRequestEvent($this->createToolCall('rename_product'), $this->createSession()));
        $provider->onMcpResponse();

        self::assertSame([], $provider->getContext());
    }

    public function testResetRemovesTheValues(): void
    {
        $provider = new McpContextProvider();
        $provider->onMcpRequest($this->createRequestEvent($this->createToolCall('rename_product'), $this->createSession()));
        $provider->reset();

        self::assertSame([], $provider->getContext());
    }

    public function testItIgnoresAnEventWithoutAnMcpRequest(): void
    {
        $provider = new McpContextProvider();
        $provider->onMcpRequest(new \stdClass());

        self::assertSame([], $provider->getContext());
    }

    private function createToolCall(string $name, mixed $clientInfo = null): CallToolRequest
    {
        $request = new CallToolRequest($name, []);

        return null === $clientInfo ? $request : $request->withMeta(['io.modelcontextprotocol/clientInfo' => $clientInfo]);
    }

    private function createSession(mixed $clientInfo = null): SessionInterface
    {
        $session = new Session(new InMemorySessionStore());

        if (null !== $clientInfo) {
            $session->set('client_info', $clientInfo);
        }

        return $session;
    }

    /**
     * Creates the request event of the installed mcp/sdk version: Mcp\Server\Event
     * since 0.10, Mcp\Event before.
     */
    private function createRequestEvent(Request $request, SessionInterface $session): object
    {
        $class = class_exists('Mcp\Server\Event\RequestEvent') ? 'Mcp\Server\Event\RequestEvent' : 'Mcp\Event\RequestEvent';

        return new $class($request, $session);
    }
}
