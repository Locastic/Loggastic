<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\IntegrationTest\Context;

use Locastic\Loggastic\DataProvider\ActivityLogProviderInterface;
use Locastic\Loggastic\Logger\ActivityLoggerInterface;
use Locastic\Loggastic\Model\ContextAwareLogInterface;
use Locastic\Loggastic\Tests\Fixtures\App\Model\DummyBlogPost;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Session\InMemorySessionStore;
use Mcp\Server\Session\Session;
use Mcp\Server\Session\SessionInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Checks the wiring of the context.mcp option: the MCP SDK events reach the
 * provider through the Symfony event dispatcher, and the values end up in the
 * context of each activity log of a tool call.
 */
final class McpContextConfigurationTest extends KernelTestCase
{
    private CallToolRequest $toolCall;
    private SessionInterface $session;

    protected function setUp(): void
    {
        $this->toolCall = (new CallToolRequest('update_blog_post', []))
            ->withId(1)
            ->withMeta(['io.modelcontextprotocol/clientInfo' => ['name' => 'claude-code', 'version' => '2.1.0']]);
        $this->session = new Session(new InMemorySessionStore());
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $_SERVER['APP_ENV'] = 'test';
    }

    public function testTheOptionIsOffByDefault(): void
    {
        $this->bootKernelInEnvironment('in_memory_storage');

        $this->dispatch($this->createEvent('RequestEvent', $this->toolCall, $this->session));
        $this->logCreatedBlogPost();

        self::assertNull($this->getSavedContext());
    }

    public function testTheOptionSavesTheToolAndTheClientOfAToolCall(): void
    {
        $this->bootKernelInEnvironment('mcp_context');

        $this->dispatch($this->createEvent('RequestEvent', $this->toolCall, $this->session));
        $this->logCreatedBlogPost();

        self::assertSame([
            'mcpTool' => 'update_blog_post',
            'mcpClientName' => 'claude-code',
            'mcpClientVersion' => '2.1.0',
        ], $this->getSavedContext());
    }

    /**
     * @dataProvider endOfToolCallProvider
     */
    public function testChangesAfterTheEndOfTheToolCallGetNoMcpValues(string $event): void
    {
        $this->bootKernelInEnvironment('mcp_context');

        $this->dispatch($this->createEvent('RequestEvent', $this->toolCall, $this->session));
        $this->dispatch('ResponseEvent' === $event
            ? $this->createEvent($event, new Response(1, CallToolResult::success([])), $this->toolCall, $this->session)
            : $this->createEvent($event, Error::forInternalError('The tool failed.', 1), $this->toolCall, $this->session, null));
        $this->logCreatedBlogPost();

        self::assertNull($this->getSavedContext());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endOfToolCallProvider(): iterable
    {
        yield 'response' => ['ResponseEvent'];
        yield 'error' => ['ErrorEvent'];
    }

    public function testAKernelResetRemovesTheValues(): void
    {
        $this->bootKernelInEnvironment('mcp_context');

        $this->dispatch($this->createEvent('RequestEvent', $this->toolCall, $this->session));
        self::getContainer()->get('services_resetter')->reset();
        $this->logCreatedBlogPost();

        self::assertNull($this->getSavedContext());
    }

    private function bootKernelInEnvironment(string $environment): void
    {
        $_SERVER['APP_ENV'] = $environment;

        self::bootKernel(['environment' => $environment]);
    }

    private function dispatch(object $event): void
    {
        self::getContainer()->get('event_dispatcher')->dispatch($event);
    }

    /**
     * Creates an event of the installed mcp/sdk version: Mcp\Server\Event since
     * 0.10, Mcp\Event before.
     */
    private function createEvent(string $name, mixed ...$arguments): object
    {
        $class = class_exists('Mcp\Server\Event\\'.$name) ? 'Mcp\Server\Event\\'.$name : 'Mcp\Event\\'.$name;

        return new $class(...$arguments);
    }

    private function logCreatedBlogPost(): void
    {
        $blogPost = new DummyBlogPost();
        $blogPost->setId(15);
        $blogPost->setTitle('Activity logs for AI agents');
        $blogPost->setTags([]);

        self::getContainer()->get(ActivityLoggerInterface::class)->logCreatedItem($blogPost);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getSavedContext(): ?array
    {
        $activityLogs = self::getContainer()->get(ActivityLogProviderInterface::class)->getActivityLogsByClassAndId(DummyBlogPost::class, 15);

        self::assertCount(1, $activityLogs);
        self::assertInstanceOf(ContextAwareLogInterface::class, $activityLogs[0]);

        return $activityLogs[0]->getContext();
    }
}
