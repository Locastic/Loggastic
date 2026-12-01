<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\FunctionalTests;

use Locastic\Loggastic\DataProvider\ActivityLogProviderInterface;
use Locastic\Loggastic\Logger\ActivityLoggerInterface;
use Locastic\Loggastic\Model\ContextAwareLogInterface;
use Locastic\Loggastic\Tests\Fixtures\App\Model\DummyBlogPost;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Runs the full logging flow with all request context values enabled and a
 * custom context provider registered through autoconfiguration.
 */
final class ActivityLogContextTest extends KernelTestCase
{
    private ActivityLoggerInterface $activityLogger;
    private ActivityLogProviderInterface $activityLogProvider;

    protected function setUp(): void
    {
        $_SERVER['APP_ENV'] = 'activity_log_context';

        self::bootKernel(['environment' => 'activity_log_context']);

        $container = self::getContainer();

        $this->activityLogger = $container->get(ActivityLoggerInterface::class);
        $this->activityLogProvider = $container->get(ActivityLogProviderInterface::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $_SERVER['APP_ENV'] = 'test';
    }

    public function testRequestAndCustomContextIsSavedWithEachLog(): void
    {
        $container = self::getContainer();

        $request = Request::create('/posts/15', 'PUT');
        $request->headers->set('User-Agent', 'Loggastic-Test/1.0');
        $request->server->set('REMOTE_ADDR', '203.0.113.7');
        $container->get('request_stack')->push($request);

        $originalToken = new UsernamePasswordToken(new InMemoryUser('admin', null), 'main');
        $container->get('security.token_storage')->setToken(
            new SwitchUserToken(new InMemoryUser('paula', null), 'main', [], $originalToken)
        );

        $expectedContext = [
            'ipAddress' => '203.0.113.7',
            'userAgent' => 'Loggastic-Test/1.0',
            'impersonator' => 'admin',
            'tenant' => 'acme',
        ];

        $blogPost = $this->createDummyBlogPost();

        $this->activityLogger->logCreatedItem($blogPost);

        $blogPost->setTitle('Activity logs with more context');
        $this->activityLogger->logUpdatedItem($blogPost);

        $this->activityLogger->logDeletedItem($blogPost, $blogPost->getId(), DummyBlogPost::class);

        $activityLogs = $this->activityLogProvider->getActivityLogsByClassAndId(DummyBlogPost::class, 15);

        self::assertCount(3, $activityLogs);

        foreach ($activityLogs as $activityLog) {
            self::assertInstanceOf(ContextAwareLogInterface::class, $activityLog);
            self::assertEquals($expectedContext, $activityLog->getContext());
        }
    }

    public function testOnlyCustomContextIsSavedOutsideOfARequest(): void
    {
        $this->activityLogger->logCreatedItem($this->createDummyBlogPost());

        $activityLogs = $this->activityLogProvider->getActivityLogsByClassAndId(DummyBlogPost::class, 15);

        self::assertCount(1, $activityLogs);
        self::assertInstanceOf(ContextAwareLogInterface::class, $activityLogs[0]);
        self::assertSame(['tenant' => 'acme'], $activityLogs[0]->getContext());
    }

    private function createDummyBlogPost(): DummyBlogPost
    {
        $blogPost = new DummyBlogPost();

        $blogPost->setId(15);
        $blogPost->setEnabled(false);
        $blogPost->setPosition(2);
        $blogPost->setPublishAt(new \DateTime('2022-11-11 15:00:00'));
        $blogPost->setTags(['#php', '#loggastic']);
        $blogPost->setTitle('Activity logs with context');

        return $blogPost;
    }
}
