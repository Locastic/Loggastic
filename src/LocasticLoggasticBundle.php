<?php

declare(strict_types=1);

namespace Locastic\Loggastic;

use Locastic\Loggastic\Context\ActivityLogContextProviderInterface;
use Locastic\Loggastic\Context\McpContextProvider;
use Locastic\Loggastic\Context\RequestContextProvider;
use Locastic\Loggastic\Metadata\Extractor\XmlLoggableExtractor;
use Locastic\Loggastic\Metadata\Extractor\YamlLoggableExtractor;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Resource\ClassExistenceResource;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class LocasticLoggasticBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/commands.yaml');
        $container->import('../config/activity_log_context.yaml');
        $container->import('../config/identifier.yaml');
        $container->import('../config/listeners.yaml');
        $container->import('../config/logger.yaml');
        $container->import('../config/message_dispatcher.yaml');
        $container->import('../config/message_handlers.yaml');
        $container->import('../config/serializer.yaml');

        $builder->setParameter('locastic_activity_log.identifier_extractor', $config['identifier_extractor'] ?? true);

        $builder->registerForAutoconfiguration(ActivityLogContextProviderInterface::class)
            ->addTag('locastic_loggastic.context_provider');

        $builder->getDefinition(RequestContextProvider::class)
            ->setArgument('$ipAddressEnabled', $config['context']['ip_address'])
            ->setArgument('$userAgentEnabled', $config['context']['user_agent'])
            ->setArgument('$impersonatorEnabled', $config['context']['impersonator']);

        if ($config['context']['mcp']) {
            $this->loadMcpContext($builder);
        }

        $this->loadStorage($config, $container, $builder);

        // load loggable resources
        $loggableClasses = $this->getLoggablePaths($builder, $config);

        $container->import('../config/loggable_context.yaml');
        $builder->setParameter('locastic_activity_log.dir.loggable_classes', $loggableClasses['dir']);

        // A change in the loggable paths rebuilds the container in debug mode, but
        // cache.system survives the rebuild, so a new or changed #[Loggable] class
        // would be ignored until cache:clear. Keep the collection in memory only.
        if ($builder->getParameter('kernel.debug')) {
            $builder->getDefinition('locastic_activity_log.metadata.loggable.context_collection_factory.cached')
                ->replaceArgument(1, new Definition(ArrayAdapter::class, [0, false]));
        }

        $container->import('../config/metadata.yaml');
        $builder->getDefinition(XmlLoggableExtractor::class)->replaceArgument(0, $loggableClasses['xml']);
        $builder->getDefinition(YamlLoggableExtractor::class)->replaceArgument(0, $loggableClasses['yml']);

        if ($config['default_doctrine_subscriber']) {
            $container->import('../config/activity_log_doctrine_subscriber.yaml');
        }
    }

    /**
     * Registers the MCP context provider as a listener for the events of
     * mcp/sdk. The configuration makes sure that mcp/sdk is installed. The
     * events are in Mcp\Server\Event since mcp/sdk 0.10, in Mcp\Event before.
     */
    private function loadMcpContext(ContainerBuilder $builder): void
    {
        $builder->addResource(new ClassExistenceResource('Mcp\Server\Event\RequestEvent'));

        $eventNamespace = class_exists('Mcp\Server\Event\RequestEvent') ? 'Mcp\Server\Event\\' : 'Mcp\Event\\';

        $builder->register(McpContextProvider::class, McpContextProvider::class)
            ->addTag('locastic_loggastic.context_provider')
            ->addTag('kernel.reset', ['method' => 'reset'])
            ->addTag('kernel.event_listener', ['event' => $eventNamespace.'RequestEvent', 'method' => 'onMcpRequest'])
            ->addTag('kernel.event_listener', ['event' => $eventNamespace.'ResponseEvent', 'method' => 'onMcpResponse'])
            ->addTag('kernel.event_listener', ['event' => $eventNamespace.'ErrorEvent', 'method' => 'onMcpResponse']);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    private function loadStorage(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        switch ($config['storage']) {
            case 'doctrine':
                $container->import('../config/storage_doctrine.yaml');

                return;
            case 'in_memory':
                $container->import('../config/storage_in_memory.yaml');

                return;
        }

        $builder->setParameter('locastic_activity_log.elasticsearch_host', $config['elastic_host']);
        $builder->setParameter('locastic_activity_log.elasticsearch_user', $config['elastic_user']);
        $builder->setParameter('locastic_activity_log.elasticsearch_password', $config['elastic_password']);
        $builder->setParameter('locastic_activity_log.elasticsearch_ssl_verification', $config['elastic_ssl_verification']);
        $builder->setParameter('locastic_activity_log.elastic_date_detection', $config['elastic_date_detection']);
        $builder->setParameter('locastic_activity_log.elastic_dynamic_date_formats', $config['elastic_dynamic_date_formats']);

        $builder->setParameter('locastic_activity_log.activity_log.elastic_properties', $config['activity_log']['elastic_properties']);
        $builder->setParameter('locastic_activity_log.current_data_tracker.elastic_properties', $config['current_data_tracker']['elastic_properties']);

        $container->import('../config/elastic.yaml');
    }

    private function getLoggablePaths(ContainerBuilder $builder, array $config): array
    {
        $loggableClasses = ['yml' => [], 'xml' => [], 'dir' => []];

        if (!array_key_exists('loggable_paths', $config)) {
            return $loggableClasses;
        }

        $loggablePaths = $config['loggable_paths'];

        // add default paths
        $kernelRoot = $builder->getParameter('kernel.project_dir');

        if (is_dir($dir = $kernelRoot.'/Resources/config/loggastic')) {
            $loggablePaths[] = $dir;
        }

        if (is_dir($dir = $kernelRoot.'/src/Entity')) {
            $loggablePaths[] = $dir;
        }

        $loggablePaths = array_unique($loggablePaths);

        foreach ($loggablePaths as $path) {
            if (is_dir($path)) {
                foreach (Finder::create()->followLinks()->files()->in($path)->name('/\.(xml|ya?ml)$/')->sortByName() as $file) {
                    $loggableClasses['yaml' === ($extension = $file->getExtension()) ? 'yml' : $extension][] = $file->getRealPath();
                }

                $loggableClasses['dir'][] = $path;
                $builder->addResource(new DirectoryResource($path, '/\.(xml|ya?ml|php)$/'));

                continue;
            }

            if ($builder->fileExists($path, false)) {
                if (!preg_match('/\.(xml|ya?ml)$/', (string) $path, $matches)) {
                    throw new RuntimeException(sprintf('Unsupported mapping type in "%s", supported types are XML & YAML.', $path));
                }

                $loggableClasses['yaml' === $matches[1] ? 'yml' : $matches[1]][] = $path;

                continue;
            }

            throw new RuntimeException(sprintf('Could not open file or directory "%s".', $path));
        }

        $builder->setParameter('locastic_activity_logs.loggable_class_class_directories', $loggableClasses['dir']);

        return $loggableClasses;
    }
}
