<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\EventSubscriber;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Locastic\Loggastic\EventSubscriber\ActivityLogDoctrineSubscriber;
use Locastic\Loggastic\Logger\ActivityLoggerInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Locastic\Loggastic\EventSubscriber\ActivityLogDoctrineSubscriber
 */
final class ActivityLogDoctrineSubscriberTest extends TestCase
{
    public function testItLogsTheIdentifierThatTheEntityHadBeforeTheDelete(): void
    {
        $entity = $this->createEntity(15);
        $entityManager = $this->createMock(EntityManagerInterface::class);

        $logger = $this->createMock(ActivityLoggerInterface::class);
        $logger->expects(self::once())
            ->method('logDeletedItem')
            ->with($entity, 15, $entity::class);

        $subscriber = new ActivityLogDoctrineSubscriber($logger);
        $subscriber->preRemove(new PreRemoveEventArgs($entity, $entityManager));
        // Doctrine clears a generated identifier when it deletes the row
        $entity->clearId();
        $subscriber->postRemove(new PostRemoveEventArgs($entity, $entityManager));
    }

    public function testItDoesNotAddAPropertyToTheDeletedEntity(): void
    {
        $entity = $this->createEntity(15);
        $entityManager = $this->createMock(EntityManagerInterface::class);

        $subscriber = new ActivityLogDoctrineSubscriber($this->createMock(ActivityLoggerInterface::class));
        $subscriber->preRemove(new PreRemoveEventArgs($entity, $entityManager));
        $subscriber->postRemove(new PostRemoveEventArgs($entity, $entityManager));

        // PHP 8.2 and later report a deprecation for each dynamic property
        self::assertFalse(property_exists($entity, 'objectId'));
    }

    private function createEntity(int $id): object
    {
        return new class($id) {
            public function __construct(private ?int $id)
            {
            }

            public function getId(): ?int
            {
                return $this->id;
            }

            public function clearId(): void
            {
                $this->id = null;
            }
        };
    }
}
