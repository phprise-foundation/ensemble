<?php

declare(strict_types=1);

namespace App\Domain\Contract\Runner;

use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\StatusId;
use App\Domain\Runner\ExecutionFailureKind;
use App\Domain\Runner\StageFailure;
use App\Domain\Team\AgentId;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;

interface StageFailureRepository
{
    public function record(
        WorkspaceId $workspaceId,
        AgentId $agentId,
        IssueId $issueId,
        StatusId $statusId,
        DateTimeImmutable $now,
        ExecutionFailureKind $kind,
        string $reason,
    ): int;

    public function count(
        WorkspaceId $workspaceId,
        AgentId $agentId,
        IssueId $issueId,
        StatusId $statusId,
        DateTimeImmutable $now,
    ): int;

    /** @return list<StageFailure> */
    public function forIssue(WorkspaceId $workspaceId, IssueId $issueId, DateTimeImmutable $now): array;
}
