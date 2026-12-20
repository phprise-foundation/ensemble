<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'runs')]
#[ORM\Index(name: 'idx_runs_workspace', columns: ['workspace_id'])]
#[ORM\Index(name: 'idx_runs_issue', columns: ['issue_id'])]
#[ORM\Index(name: 'idx_runs_lease', columns: ['lease_expires_at'])]
#[ORM\Index(name: 'idx_runs_quota', columns: ['agent_id', 'issue_id', 'status_id'])]
final class RunRecord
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

    #[ORM\Column(type: 'string', length: 16)]
    private string $state;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reason;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $prompt;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $message;

    #[ORM\Column(type: 'integer')]
    private int $attempt;

    #[ORM\Column(name: 'lease_expires_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $leaseExpiresAt;

    #[ORM\Column(name: 'started_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $startedAt;

    #[ORM\Column(name: 'finished_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $finishedAt;

    #[ORM\Column(name: 'pull_request_url', type: 'string', length: 255, nullable: true)]
    private ?string $pullRequestUrl;

    #[ORM\Column(name: 'budget_micros', type: 'integer', nullable: true)]
    private ?int $budgetMicros;

    #[ORM\Column(name: 'status_id', type: 'string', length: 32, nullable: true)]
    private ?string $statusId;

    #[ORM\Column(name: 'budget_reached', type: 'boolean', options: ['default' => false])]
    private bool $budgetReached = false;

    #[ORM\Column(name: 'quota_epoch', type: 'integer', options: ['default' => 0])]
    private int $quotaEpoch = 0;

    #[ORM\Column(name: 'unblocking', type: 'boolean', options: ['default' => false])]
    private bool $unblocking = false;

    #[ORM\Column(name: 'failure_kind', type: 'string', length: 32, nullable: true)]
    private ?string $failureKind = null;

    #[ORM\Column(name: 'escalation_level', type: 'smallint', options: ['default' => 0])]
    private int $escalationLevel = 0;

    #[ORM\Column(name: 'model_id', type: 'string', length: 80, nullable: true)]
    private ?string $modelId = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $id,
        string $workspaceId,
        string $agentId,
        string $issueId,
        string $state,
        ?string $reason,
        ?string $prompt,
        ?string $message,
        int $attempt,
        ?DateTimeImmutable $leaseExpiresAt,
        ?DateTimeImmutable $startedAt,
        ?DateTimeImmutable $finishedAt,
        DateTimeImmutable $createdAt,
        ?string $pullRequestUrl = null,
        ?int $budgetMicros = null,
        ?string $statusId = null,
        bool $budgetReached = false,
        int $quotaEpoch = 0,
        bool $unblocking = false,
        ?string $failureKind = null,
        int $escalationLevel = 0,
        ?string $modelId = null,
    ) {
        $this->id = $id;
        $this->workspaceId = $workspaceId;
        $this->agentId = $agentId;
        $this->issueId = $issueId;
        $this->state = $state;
        $this->reason = $reason;
        $this->prompt = $prompt;
        $this->message = $message;
        $this->attempt = $attempt;
        $this->leaseExpiresAt = $leaseExpiresAt;
        $this->startedAt = $startedAt;
        $this->finishedAt = $finishedAt;
        $this->createdAt = $createdAt;
        $this->pullRequestUrl = $pullRequestUrl;
        $this->budgetMicros = $budgetMicros;
        $this->statusId = $statusId;
        $this->budgetReached = $budgetReached;
        $this->quotaEpoch = $quotaEpoch;
        $this->unblocking = $unblocking;
        $this->failureKind = $failureKind;
        $this->escalationLevel = $escalationLevel;
        $this->modelId = $modelId;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function workspaceId(): string
    {
        return $this->workspaceId;
    }

    public function agentId(): string
    {
        return $this->agentId;
    }

    public function issueId(): string
    {
        return $this->issueId;
    }

    public function state(): string
    {
        return $this->state;
    }

    public function reason(): ?string
    {
        return $this->reason;
    }

    public function prompt(): ?string
    {
        return $this->prompt;
    }

    public function message(): ?string
    {
        return $this->message;
    }

    public function attempt(): int
    {
        return $this->attempt;
    }

    public function leaseExpiresAt(): ?DateTimeImmutable
    {
        return $this->leaseExpiresAt;
    }

    public function startedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function finishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function sync(
        string $state,
        ?string $reason,
        ?string $prompt,
        ?string $message,
        int $attempt,
        ?DateTimeImmutable $leaseExpiresAt,
        ?DateTimeImmutable $startedAt,
        ?DateTimeImmutable $finishedAt,
        ?string $pullRequestUrl,
        ?int $budgetMicros,
        ?string $statusId = null,
        bool $budgetReached = false,
        int $quotaEpoch = 0,
        bool $unblocking = false,
        ?string $failureKind = null,
        int $escalationLevel = 0,
        ?string $modelId = null,
    ): void {
        $this->state = $state;
        $this->reason = $reason;
        $this->prompt = $prompt;
        $this->message = $message;
        $this->attempt = $attempt;
        $this->leaseExpiresAt = $leaseExpiresAt;
        $this->startedAt = $startedAt;
        $this->finishedAt = $finishedAt;
        $this->pullRequestUrl = $pullRequestUrl;
        $this->budgetMicros = $budgetMicros;
        $this->statusId = $statusId;
        $this->budgetReached = $budgetReached;
        $this->quotaEpoch = $quotaEpoch;
        $this->unblocking = $unblocking;
        $this->failureKind = $failureKind;
        $this->escalationLevel = $escalationLevel;
        $this->modelId = $modelId;
    }

    public function pullRequestUrl(): ?string
    {
        return $this->pullRequestUrl;
    }

    public function budgetMicros(): ?int
    {
        return $this->budgetMicros;
    }

    public function statusId(): ?string
    {
        return $this->statusId;
    }

    public function budgetReached(): bool
    {
        return $this->budgetReached;
    }

    public function quotaEpoch(): int
    {
        return $this->quotaEpoch;
    }

    public function unblocking(): bool
    {
        return $this->unblocking;
    }

    public function failureKind(): ?string
    {
        return $this->failureKind;
    }

    public function escalationLevel(): int
    {
        return $this->escalationLevel;
    }

    public function modelId(): ?string
    {
        return $this->modelId;
    }
}
