<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Context;

use Mcp\Schema\Request\CallToolRequest;
use Mcp\Server\Session\SessionInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Collects the name of the MCP tool and the name and version of the MCP client
 * (the AI agent app) when an MCP tool call makes the change.
 *
 * Listens to the request, response and error events of mcp/sdk 0.9 or later,
 * which symfony/mcp-bundle sends to the Symfony event dispatcher. This covers
 * API Platform MCP tools and symfony/mcp-bundle tools, over HTTP and stdio.
 * Each value is left out when it is not available. All values are left out
 * when the change does not come from an MCP tool call.
 */
final class McpContextProvider implements ActivityLogContextProviderInterface, ResetInterface
{
    public const MCP_TOOL = 'mcpTool';
    public const MCP_CLIENT_NAME = 'mcpClientName';
    public const MCP_CLIENT_VERSION = 'mcpClientVersion';

    /**
     * Since MCP 2026-07-28, each request carries the client info in "_meta".
     */
    private const CLIENT_INFO_META_KEY = 'io.modelcontextprotocol/clientInfo';

    /**
     * Up to MCP 2025-11-25, only the "initialize" request carries the client
     * info, and mcp/sdk keeps it in the session under this key.
     */
    private const CLIENT_INFO_SESSION_KEY = 'client_info';

    /**
     * @var array<string, string>
     */
    private array $context = [];

    /**
     * Listener for the request event of mcp/sdk: Mcp\Server\Event\RequestEvent
     * since 0.10, Mcp\Event\RequestEvent before.
     */
    public function onMcpRequest(object $event): void
    {
        $this->context = [];

        if (!method_exists($event, 'getRequest') || !method_exists($event, 'getSession')) {
            return;
        }

        $request = $event->getRequest();

        if (!$request instanceof CallToolRequest) {
            return;
        }

        $this->context[self::MCP_TOOL] = $request->name;

        $clientInfo = $request->getMeta()[self::CLIENT_INFO_META_KEY] ?? null;

        if (!\is_array($clientInfo)) {
            $session = $event->getSession();
            $clientInfo = $session instanceof SessionInterface ? $session->get(self::CLIENT_INFO_SESSION_KEY) : null;
        }

        if (!\is_array($clientInfo)) {
            return;
        }

        foreach ([self::MCP_CLIENT_NAME => 'name', self::MCP_CLIENT_VERSION => 'version'] as $contextKey => $clientInfoKey) {
            $value = $clientInfo[$clientInfoKey] ?? null;

            if (\is_string($value) && '' !== $value) {
                $this->context[$contextKey] = $value;
            }
        }
    }

    /**
     * Listener for the response and error events of mcp/sdk: the tool call is
     * over, so later changes in the same process get no MCP values.
     */
    public function onMcpResponse(): void
    {
        $this->reset();
    }

    public function reset(): void
    {
        $this->context = [];
    }

    public function getContext(): array
    {
        return $this->context;
    }
}
