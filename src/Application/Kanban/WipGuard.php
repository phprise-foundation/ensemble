<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Domain\Contract\Kanban\WorkflowRepository;
use App\Domain\Exception\WipLimitException;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\StatusType;
use App\Domain\Kanban\WorkflowId;
use App\Domain\Tenancy\WorkspaceId;

final readonly class WipGuard
{
    public function __construct(
        private IssueRepository $issues,
        private StatusRepository $statuses,
        private WorkflowRepository $workflows,
    ) {
    }

    public function assertCanEnter(Issue $issue, Status $target): void
    {
        if ($target->id()->value() === $issue->statusId()->value()) {
            return;
        }
        $parentKey = $issue->parentKey()?->value();
        $statusLimit = $target->wipLimit();
        if ($statusLimit !== null
            && $this->issues->countInStatus($issue->workspaceId(), $target->id(), $parentKey) >= $statusLimit
        ) {
            throw WipLimitException::status($target->name());
        }
        $current = $this->statuses->find($issue->workspaceId(), $issue->statusId());
        if ($current !== null && $current->type() === StatusType::Transitional) {
            return;
        }
        if ($target->type() !== StatusType::Transitional) {
            return;
        }
        $workflow = $this->workflows->find($issue->workspaceId(), $target->workflowId());
        if ($workflow === null) {
            return;
        }
        $workflowLimit = $workflow->wipLimit();
        if ($workflowLimit !== null
            && $this->issues->countTransitional($issue->workspaceId(), $workflow->id(), $parentKey) >= $workflowLimit
        ) {
            throw WipLimitException::workflow($workflow->name());
        }
    }

    public function blocksEntry(WorkspaceId $workspaceId, WorkflowId $workflowId, ?string $parentKey = null): bool
    {
        $workflow = $this->workflows->find($workspaceId, $workflowId);
        if ($workflow === null || $workflow->wipLimit() === null) {
            return false;
        }

        return $this->issues->countTransitional($workspaceId, $workflowId, $parentKey) >= $workflow->wipLimit();
    }
}
