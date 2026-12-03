<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Bridge\Doctrine\Storage;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the two storage tables to the schema that the ORM generates. Without them, doctrine:schema:update,
 * doctrine:migrations:diff and make:migration generate DROP TABLE for the tables, and all activity logs
 * are deleted when the migration runs. Symfony Messenger, Lock, Cache and Session do the same for their tables.
 */
final class DoctrineStorageSchemaListener
{
    public function __construct(
        private readonly DoctrineStorageInitializer $storageInitializer,
    ) {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        $this->storageInitializer->configureSchema($event->getSchema(), $event->getEntityManager()->getConnection());
    }
}
