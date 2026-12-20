<?php

declare(strict_types=1);

namespace App\Domain\Runner;

use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\StatusId;
use App\Domain\Team\AgentId;
use App\Domain\Tenancy\WorkspaceId;

final readonly class StageFailure
{
    public function __construct(
        private WorkspaceId $workspaceId,
        private AgentId $agentId,
        private IssueId $issueId,
        private StatusId $statusId,
        private string $day,
        private int $count,
        private ExecutionFailureKind $lastKind,
        private string $lastReason,
    ) {
    }

    public function workspaceId(): WorkspaceId { return $this->workspaceId; }
    public function agentId(): AgentId { return $this->agentId; }
    public function issueId(): IssueId { return $this->issueId; }
    public function statusId(): StatusId { return $this->statusId; }
    public function day(): string { return $this->day; }
    public function count(): int { return $this->count; }
    public function lastKind(): ExecutionFailureKind { return $this->lastKind; }
    public function lastReason(): string { return $this->lastReason; }
}
