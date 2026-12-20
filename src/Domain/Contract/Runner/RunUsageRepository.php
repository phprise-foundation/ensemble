<?php

declare(strict_types=1);

namespace App\Domain\Contract\Runner;

use App\Domain\Runner\AgentUsage;
use App\Domain\Runner\RunUsage;
use App\Domain\Runner\WorkspaceUsage;
use App\Domain\Kanban\IssueId;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\StatusId;
use App\Domain\Model\ModelId;
use App\Domain\Team\AgentId;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;

interface RunUsageRepository
{
    public function record(RunUsage $usage): void;

    public function chargedSince(AgentId $agentId, DateTimeImmutable $since): int;

    public function actualCostFor(
        AgentId $agentId,
        IssueId $issueId,
        StatusId $statusId,
        ModelId $modelId,
        int $quotaEpoch,
        DateTimeImmutable $since,
    ): int;

    public function usageSince(AgentId $agentId, DateTimeImmutable $since): AgentUsage;

    public function chargedForWorkspace(WorkspaceId $workspaceId): int;

    public function summaryForWorkspace(WorkspaceId $workspaceId, ?DateTimeImmutable $since = null): WorkspaceUsage;

    public function chargedForIssueTree(
        WorkspaceId $workspaceId,
        IssueKey $issueKey,
        ?DateTimeImmutable $since = null,
        ?DateTimeImmutable $before = null,
    ): int;
}
