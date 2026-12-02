<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\IntegrationTest\Metadata;

use Locastic\Loggastic\Metadata\LoggableContext\Factory\CachedLoggableContextCollectionFactory;
use Locastic\Loggastic\Metadata\LoggableContext\Factory\LoggableContextCollectionFactoryInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\AdapterInterface;

/**
 * The cache.system pool survives a container rebuild. In debug mode the list of
 * loggable classes must not be kept there, otherwise a new or changed #[Loggable]
 * class is ignored until cache:clear.
 *
 * @covers \Locastic\Loggastic\LocasticLoggasticBundle
 */
final class LoggableContextCacheTest extends KernelTestCase
{
    public function testDebugModeDoesNotKeepTheLoggableClassesInTheSystemCache(): void
    {
        $systemCache = $this->bootWithEmptySystemCache(true);

        self::getContainer()->get(LoggableContextCollectionFactoryInterface::class)->create();

        self::assertFalse($systemCache->hasItem(CachedLoggableContextCollectionFactory::CACHE_KEY));
    }

    public function testWithoutDebugModeTheLoggableClassesAreKeptInTheSystemCache(): void
    {
        $systemCache = $this->bootWithEmptySystemCache(false);

        self::getContainer()->get(LoggableContextCollectionFactoryInterface::class)->create();

        self::assertTrue($systemCache->hasItem(CachedLoggableContextCollectionFactory::CACHE_KEY));
    }

    public function testDebugModeStillFindsTheLoggableClasses(): void
    {
        $this->bootWithEmptySystemCache(true);

        $collection = self::getContainer()->get(LoggableContextCollectionFactoryInterface::class)->create();

        self::assertSame(['groups' => ['dummy_blog_post_log']], $collection->getByClass('Locastic\Loggastic\Tests\Fixtures\App\Model\DummyBlogPost'));
    }

    private function bootWithEmptySystemCache(bool $debug): AdapterInterface
    {
        self::bootKernel(['debug' => $debug]);

        $systemCache = self::getContainer()->get('cache.system');
        $systemCache->deleteItem(CachedLoggableContextCollectionFactory::CACHE_KEY);

        return $systemCache;
    }
}
