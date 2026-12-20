<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'stage_failures')]
#[ORM\UniqueConstraint(name: 'uniq_stage_failures_scope', columns: ['workspace_id', 'agent_id', 'issue_id', 'status_id', 'failure_day'])]
#[ORM\Index(name: 'idx_stage_failures_issue', columns: ['issue_id'])]
final class StageFailureRecord
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 32)]
    private string $id;

    #[ORM\Column(name: 'workspace_id', type: 'string', length: 32)]
    private string $workspaceId;

    #[ORM\Column(name: 'agent_id', type: 'string', length: 32)]
    private string $agentId;

    #[ORM\Column(name: 'issue_id', type: 'string', length: 32)]
    private string $issueId;

    #[ORM\Column(name: 'status_id', type: 'string', length: 32)]
    private string $statusId;

    #[ORM\Column(name: 'failure_day', type: 'string', length: 10)]
    private string $failureDay;

    #[ORM\Column(name: 'failure_count', type: 'integer')]
    private int $failureCount;

    #[ORM\Column(name: 'last_failure_kind', type: 'string', length: 32)]
    private string $lastFailureKind;

    #[ORM\Column(name: 'last_failure_reason', type: 'text')]
    private string $lastFailureReason;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    public function __construct(
        string $id,
        string $workspaceId,
        string $agentId,
        string $issueId,
        string $statusId,
        string $failureDay,
        int $failureCount,
        string $lastFailureKind,
        string $lastFailureReason,
        DateTimeImmutable $updatedAt,
    ) {
        $this->id = $id;
        $this->workspaceId = $workspaceId;
        $this->agentId = $agentId;
        $this->issueId = $issueId;
        $this->statusId = $statusId;
        $this->failureDay = $failureDay;
        $this->failureCount = $failureCount;
        $this->lastFailureKind = $lastFailureKind;
        $this->lastFailureReason = $lastFailureReason;
        $this->updatedAt = $updatedAt;
    }

    public function id(): string { return $this->id; }
    public function workspaceId(): string { return $this->workspaceId; }
    public function agentId(): string { return $this->agentId; }
    public function issueId(): string { return $this->issueId; }
    public function statusId(): string { return $this->statusId; }
    public function failureDay(): string { return $this->failureDay; }
    public function failureCount(): int { return $this->failureCount; }
    public function lastFailureKind(): string { return $this->lastFailureKind; }
    public function lastFailureReason(): string { return $this->lastFailureReason; }
    public function updatedAt(): DateTimeImmutable { return $this->updatedAt; }

    public function bump(string $kind, string $reason, DateTimeImmutable $updatedAt): void
    {
        $this->failureCount++;
        $this->lastFailureKind = $kind;
        $this->lastFailureReason = $reason;
        $this->updatedAt = $updatedAt;
    }
}
