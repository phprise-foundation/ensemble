<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'workspace_chat_messages')]
#[ORM\Index(name: 'idx_workspace_chat_messages_workspace_sequence', columns: ['workspace_id', 'sequence'])]
final class WorkspaceChatMessageRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'sequence', type: 'bigint')]
    private ?string $sequence = null;

    #[ORM\Column(type: 'string', length: 32, unique: true)]
    private string $id;

    #[ORM\Column(name: 'workspace_id', type: 'string', length: 32)]
    private string $workspaceId;

    #[ORM\Column(name: 'author_name', type: 'string', length: 255)]
    private string $authorName;

    #[ORM\Column(type: 'text')]
    private string $body;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $id,
        string $workspaceId,
        string $authorName,
        string $body,
        DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->workspaceId = $workspaceId;
        $this->authorName = $authorName;
        $this->body = $body;
        $this->createdAt = $createdAt;
    }

    public function sequence(): ?string
    {
        return $this->sequence;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function workspaceId(): string
    {
        return $this->workspaceId;
    }

    public function authorName(): string
    {
        return $this->authorName;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
