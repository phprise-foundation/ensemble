<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\StatusType;
use DateTimeImmutable;

final readonly class ArchiveDeliveredTree
{
    public function __construct(
        private IssueRepository $issues,
        private StatusRepository $statuses,
    ) {
    }

    public function canDeliver(Issue $issue): bool
    {
        foreach ($this->issues->forChildren($issue->workspaceId(), $issue->key()) as $child) {
            if ($child->archived()) {
                continue;
            }
            $status = $this->statuses->find($child->workspaceId(), $child->statusId());
            if ($status === null || $status->type() !== StatusType::Final) {
                return false;
            }
            if (! $this->canDeliver($child)) {
                return false;
            }
        }

        return true;
    }

    public function archive(Issue $issue, DateTimeImmutable $at): void
    {
        foreach ($this->issues->forChildren($issue->workspaceId(), $issue->key()) as $child) {
            if (! $child->archived()) {
                $child->archive($at);
                $this->issues->update($child);
            }
            $this->archive($child, $at);
        }
        if (! $issue->archived()) {
            $issue->archive($at);
            $this->issues->update($issue);
        }
    }
}
