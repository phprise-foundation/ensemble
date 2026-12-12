<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Kanban\IssueEventRepository;
use App\Domain\Contract\Kanban\IssueTypeRepository;
use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Domain\Contract\Kanban\TransitionRepository;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueEvent;
use App\Domain\Kanban\IssueEventType;
use App\Domain\Kanban\IssueEventId;
use App\Domain\Kanban\IssueKey;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\StatusIds;
use App\Domain\Kanban\StatusType;
use App\Domain\Kanban\TransitionActor;
use App\Domain\Kanban\WorkflowId;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;

final readonly class MoveIssue
{
    public function __construct(
        private IssueRepository $issues,
        private IssueTypeRepository $issueTypes,
        private StatusRepository $statuses,
        private TransitionRepository $transitions,
        private IssueEventRepository $events,
        private WorkspaceGuard $guard,
        private WipGuard $wip,
        private ?ArchiveDeliveredTree $delivery = null,
    ) {
    }

    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        IssueKey $key,
        StatusId $targetId,
        ?int $position = null,
    ): Issue {
        $this->guard->assertMember($actor, $workspaceId);
        $issue = $this->issues->find($workspaceId, $key) ?? throw NotFoundException::issue();
        $target = $this->statuses->find($workspaceId, $targetId) ?? throw NotFoundException::status();
        $issueType = $this->issueTypes->find($workspaceId, $issue->issueTypeId()) ?? throw NotFoundException::issueType();
        if ($target->workflowId()->value() !== $issueType->workflowId()->value()) {
            throw new ValidationException('statusId', 'Status does not belong to the issue type workflow.');
        }
        $sameStatus = $target->id()->value() === $issue->statusId()->value();
        if ($sameStatus && $position === null) {
            return $issue;
        }
        if (!$sameStatus) {
            return $this->applyStatus($issue, $target, $actor, true);
        }
        $this->reorderStatus($workspaceId, $target->id(), $issueType->workflowId(), $issue, $position);

        return $issue;
    }

    public function complete(User $actor, WorkspaceId $workspaceId, IssueKey $key, StatusId $targetId): Issue
    {
        $this->guard->assertManager($actor, $workspaceId);
        $issue = $this->issues->find($workspaceId, $key) ?? throw NotFoundException::issue();
        $target = $this->statuses->find($workspaceId, $targetId) ?? throw NotFoundException::status();
        $issueType = $this->issueTypes->find($workspaceId, $issue->issueTypeId()) ?? throw NotFoundException::issueType();
        if ($target->workflowId()->value() !== $issueType->workflowId()->value()) {
            throw new ValidationException('statusId', 'Status does not belong to the issue type workflow.');
        }
        if ($target->id()->value() === $issue->statusId()->value()) {
            return $issue;
        }

        return $this->applyStatus($issue, $target, $actor, false);
    }

    private function applyStatus(Issue $issue, Status $target, User $actor, bool $enforceTransition): Issue
    {
        if ($target->archivesOnEntry() && $this->delivery !== null && ! $this->delivery->canDeliver($issue)) {
            throw new ValidationException('statusId', 'Every child issue must be final before delivery.');
        }
        if ($enforceTransition) {
            $this->guardTransition($issue, $target->workflowId(), $target);
            $this->wip->assertCanEnter($issue, $target);
        }
        $previous = $issue->statusId();
        $at = new DateTimeImmutable();
        $issue->clearReadyToMerge();
        $issue->clearPendingTransition();
        $issue->moveTo($target->id(), $at);
        $this->issues->update($issue);
        $this->events->add(new IssueEvent(
            IssueEventId::generate(),
            $issue->workspaceId(),
            $issue->id(),
            IssueEventType::Status,
            $previous,
            $target->id(),
            $actor->login()->value(),
            null,
            $at,
        ));
        if ($target->archivesOnEntry() && $this->delivery !== null) {
            $this->delivery->archive($issue, $at);
        }

        return $issue;
    }

    private function reorderStatus(
        WorkspaceId $workspaceId,
        StatusId $statusId,
        WorkflowId $workflowId,
        Issue $issue,
        int $index,
    ): void {
        $current = $this->issues->forStatuses($workspaceId, new StatusIds([$statusId]));
        $ranks = array_map(static fn(Issue $candidate): int => $candidate->rank(), $current);
        sort($ranks);
        $offset = $this->issues->maxRank($workspaceId, $workflowId) + count($current) + 1;
        foreach ($current as $candidate) {
            $candidate->changeRank($candidate->rank() + $offset);
            $this->issues->update($candidate);
        }
        $ordered = array_values(array_filter(
            $current,
            static fn(Issue $candidate): bool => $candidate->id()->value() !== $issue->id()->value(),
        ));
        array_splice($ordered, max(0, min($index, count($ordered))), 0, [$issue]);
        foreach ($ordered as $position => $candidate) {
            $candidate->changeRank($ranks[$position]);
            $this->issues->update($candidate);
        }
    }

    private function guardTransition(Issue $issue, WorkflowId $workflowId, Status $target): void
    {
        foreach ($this->transitions->forWorkflow($issue->workspaceId(), $workflowId) as $transition) {
            $from = $transition->fromStatusId();
            if (! $from->isAny() && $from->value() !== $issue->statusId()->value()) {
                continue;
            }
            if ($from->isAny()) {
                $current = $this->statuses->find($issue->workspaceId(), $issue->statusId());
                if ($current === null || $current->type() === StatusType::Final) {
                    continue;
                }
            }
            if ($transition->toStatusId()->value() !== $target->id()->value()) {
                continue;
            }
            if ($transition->actor() === TransitionActor::User || $transition->actor() === TransitionActor::Both) {
                return;
            }
        }

        throw ConflictException::transitionNotAllowed();
    }
}
