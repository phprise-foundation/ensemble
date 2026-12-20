<?php

declare(strict_types=1);

namespace App\Domain\Runner;

use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\StatusId;
use App\Domain\Team\AgentId;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;
use RuntimeException;

final class Run
{
    private RunState $state;

    private ?string $reason;

    private ?DateTimeImmutable $startedAt;

    private bool $budgetReached = false;

    private int $quotaEpoch = 0;

    private bool $unblocking = false;

    private ?string $failureKind = null;

    private int $escalationLevel = 0;

    private ?string $modelId = null;

    public function __construct(
        private readonly RunId $id,
        private readonly WorkspaceId $workspaceId,
        private readonly AgentId $agentId,
        private readonly IssueId $issueId,
        RunState $state = RunState::Claimed,
        ?string $reason = null,
        private int $attempt = 1,
        private ?DateTimeImmutable $leaseExpiresAt = null,
        ?DateTimeImmutable $startedAt = null,
        private ?string $prompt = null,
        private readonly ?DateTimeImmutable $createdAt = null,
        private ?string $message = null,
        private ?DateTimeImmutable $finishedAt = null,
        private ?string $pullRequestUrl = null,
        private ?int $budgetMicros = null,
        private ?StatusId $statusId = null,
        bool $budgetReached = false,
        int $quotaEpoch = 0,
        bool $unblocking = false,
        ?string $failureKind = null,
        int $escalationLevel = 0,
        ?string $modelId = null,
    ) {
        if ($state === RunState::Running && ($startedAt === null || $leaseExpiresAt === null)) {
            throw new RuntimeException('A running run requires its start time and lease.');
        }
        $this->state = $state;
        $this->reason = $reason;
        $this->message = $message;
        $this->finishedAt = $finishedAt;
        $this->startedAt = $startedAt;
        $this->budgetReached = $budgetReached;
        $this->quotaEpoch = $quotaEpoch;
        $this->unblocking = $unblocking;
        $this->failureKind = $failureKind;
        $this->escalationLevel = $escalationLevel;
        $this->modelId = $modelId;
    }

    public function id(): RunId
    {
        return $this->id;
    }

    public function workspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    public function agentId(): AgentId
    {
        return $this->agentId;
    }

    public function issueId(): IssueId
    {
        return $this->issueId;
    }

    public function statusId(): ?StatusId
    {
        return $this->statusId;
    }

    public function attachStatus(StatusId $statusId): void
    {
        $this->statusId = $statusId;
    }

    public function state(): RunState
    {
        return $this->state;
    }

    public function reason(): ?string
    {
        return $this->reason;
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

    public function prompt(): ?string
    {
        return $this->prompt;
    }

    public function message(): ?string
    {
        return $this->message;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt ?? new DateTimeImmutable();
    }

    public function finishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function pullRequestUrl(): ?string
    {
        return $this->pullRequestUrl;
    }

    public function attachPullRequest(string $url): void
    {
        $this->pullRequestUrl = $url;
    }

    public function budgetMicros(): ?int
    {
        return $this->budgetMicros;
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

    public function attachModel(int $escalationLevel, string $modelId): void
    {
        $this->escalationLevel = $escalationLevel;
        $this->modelId = $modelId;
    }

    public function markFailureKind(string $failureKind): void
    {
        $this->failureKind = $failureKind;
    }

    public function attachQuotaEpoch(int $quotaEpoch): void
    {
        $this->quotaEpoch = $quotaEpoch;
    }

    public function reserve(?int $budgetMicros): void
    {
        if ($budgetMicros !== null && $budgetMicros < 0) {
            throw new RuntimeException('A run budget must not be negative.');
        }
        $this->budgetMicros = $budgetMicros;
    }

    public function lease(DateTimeImmutable $now, int $seconds): void
    {
        $this->leaseExpiresAt = $now->modify('+' . $seconds . ' seconds');
    }

    public function start(string $prompt, DateTimeImmutable $now, int $leaseSeconds): void
    {
        if ($this->state === RunState::Skipped) {
            throw new RuntimeException('A skipped run cannot start.');
        }

        $this->state = RunState::Running;
        $this->startedAt = $now;
        $this->prompt = $prompt;
        $this->lease($now, $leaseSeconds);
    }

    public function complete(Outcome $outcome, DateTimeImmutable $now, ?bool $budgetReached = null): void
    {
        if ($outcome->ok) {
            $this->state = RunState::Succeeded;
        } else {
            $this->state = RunState::Failed;
            $this->reason = $outcome->message;
        }

        $this->message = $outcome->message;
        $this->finishedAt = $now;
        $this->leaseExpiresAt = null;
        $this->budgetReached = $budgetReached ?? $outcome->budgetReached;
    }

    public function skip(string $reason, DateTimeImmutable $now): void
    {
        if ($this->state !== RunState::Claimed) {
            throw new RuntimeException('Only a claimed run can be skipped.');
        }

        $this->state = RunState::Skipped;
        $this->reason = $reason;
        $this->finishedAt = $now;
        $this->leaseExpiresAt = null;
    }

    public function reclaim(DateTimeImmutable $now): void
    {
        if (! $this->isLeaseExpired($now)) {
            return;
        }

        $this->state = RunState::Failed;
        $this->reason = 'the run lost its lease';
        $this->finishedAt = $now;
        $this->leaseExpiresAt = null;
    }

    public function isLeaseExpired(DateTimeImmutable $now): bool
    {
        return $this->leaseExpiresAt !== null && $this->leaseExpiresAt <= $now;
    }
}
