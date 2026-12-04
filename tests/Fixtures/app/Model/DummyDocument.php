<?php

namespace Locastic\Loggastic\Tests\Fixtures\App\Model;

use Locastic\Loggastic\Annotation\Loggable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * A loggable class with a string identifier, for example a UUID.
 */
#[Loggable(groups: ['dummy_document_log'])]
class DummyDocument
{
    private string $id;

    #[Groups(['dummy_document_log'])]
    private ?string $title = null;

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): void
    {
        $this->title = $title;
    }
}
