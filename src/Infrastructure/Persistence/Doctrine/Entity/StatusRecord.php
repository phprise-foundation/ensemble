<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'statuses')]
#[ORM\UniqueConstraint(name: 'uniq_statuses_workflow_key', columns: ['workflow_id', 'key'])]
#[ORM\Index(name: 'idx_statuses_workflow', columns: ['workflow_id'])]
#[ORM\Index(name: 'idx_statuses_workspace', columns: ['workspace_id'])]
final class StatusRecord
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 32)]
    private string $id;

    #[ORM\Column(name: 'workspace_id', type: 'string', length: 32)]
    private string $workspaceId;

    #[ORM\Column(name: 'workflow_id', type: 'string', length: 32)]
    private string $workflowId;

    #[ORM\Column(type: 'string', length: 64)]
    private string $key;

    #[ORM\Column(type: 'string', length: 80)]
    private string $name;

    #[ORM\Column(type: 'string', length: 16)]
    private string $type;

    #[ORM\Column(type: 'string', length: 7)]
    private string $color;

    #[ORM\Column(type: 'integer')]
    private int $position;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $decomposes;

    #[ORM\Column(name: 'archives_on_entry', type: 'boolean', options: ['default' => false])]
    private bool $archivesOnEntry;

    #[ORM\Column(name: 'child_issue_type_id', type: 'string', length: 32, nullable: true)]
    private ?string $childIssueTypeId;

    #[ORM\Column(name: 'wip_limit', type: 'integer', nullable: true)]
    private ?int $wipLimit;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    public function __construct(
        string $id,
        string $workspaceId,
        string $workflowId,
        string $key,
        string $name,
        string $type,
        string $color,
        int $position,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        bool $decomposes = false,
        bool $archivesOnEntry = false,
        ?int $wipLimit = null,
        ?string $childIssueTypeId = null,
    ) {
        $this->id = $id;
        $this->workspaceId = $workspaceId;
        $this->workflowId = $workflowId;
        $this->key = $key;
        $this->name = $name;
        $this->type = $type;
        $this->color = $color;
        $this->position = $position;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
        $this->decomposes = $decomposes;
        $this->archivesOnEntry = $archivesOnEntry;
        $this->wipLimit = $wipLimit;
        $this->childIssueTypeId = $childIssueTypeId;
    }

    public function id(): string { return $this->id; }
    public function workspaceId(): string { return $this->workspaceId; }
    public function workflowId(): string { return $this->workflowId; }
    public function key(): string { return $this->key; }
    public function name(): string { return $this->name; }
    public function type(): string { return $this->type; }
    public function color(): string { return $this->color; }
    public function position(): int { return $this->position; }
    public function createdAt(): DateTimeImmutable { return $this->createdAt; }
    public function updatedAt(): DateTimeImmutable { return $this->updatedAt; }

    public function decomposes(): bool { return $this->decomposes; }
    public function childIssueTypeId(): ?string { return $this->childIssueTypeId; }
    public function archivesOnEntry(): bool { return $this->archivesOnEntry; }

    public function wipLimit(): ?int { return $this->wipLimit; }

    public function sync(string $name, string $type, string $color, int $position, DateTimeImmutable $updatedAt, bool $decomposes, bool $archivesOnEntry, ?int $wipLimit, ?string $childIssueTypeId = null): void
    {
        $this->name = $name;
        $this->type = $type;
        $this->color = $color;
        $this->position = $position;
        $this->updatedAt = $updatedAt;
        $this->decomposes = $decomposes;
        $this->archivesOnEntry = $archivesOnEntry;
        $this->wipLimit = $wipLimit;
        $this->childIssueTypeId = $childIssueTypeId;
    }
}
