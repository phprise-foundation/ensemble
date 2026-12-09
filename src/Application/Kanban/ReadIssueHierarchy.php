<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueKey;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;

final readonly class ReadIssueHierarchy
{
    public function __construct(
        private ReadIssue $readIssue,
        private IssueRepository $issues,
    ) {
    }

    public function execute(User $actor, WorkspaceId $workspaceId, IssueKey $key): IssueHierarchy
    {
        $issue = $this->readIssue->execute($actor, $workspaceId, $key);

        return new IssueHierarchy(
            $issue,
            $this->parentOf($workspaceId, $issue),
            $this->issues->forChildren($workspaceId, $key),
        );
    }

    private function parentOf(WorkspaceId $workspaceId, Issue $issue): ?Issue
    {
        $parentKey = $issue->parentKey();

        return $parentKey === null ? null : $this->issues->find($workspaceId, $parentKey);
    }
}
