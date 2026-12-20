<?php

declare(strict_types=1);

namespace App\Application\Runner;

use App\Domain\Contract\Kanban\IssueEventRepository;
use App\Domain\Contract\Kanban\IssueRepository;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Application\Kanban\ArchiveDeliveredTree;
use App\Domain\Contract\Kanban\TransitionRepository;
use App\Application\Kanban\WipGuard;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\WipLimitException;
use App\Domain\Kanban\Issue;
use App\Domain\Kanban\IssueEvent;
use App\Domain\Kanban\IssueEventType;
use App\Domain\Kanban\IssueEventId;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\StatusType;
use App\Domain\Kanban\TransitionActor;
use App\Domain\Runner\AgentOutcome;
use App\Domain\Runner\AgentOutcomeType;
use App\Domain\Team\Agent;
use DateTimeImmutable;

final readonly class AdvanceIssue
{
    public function __construct(
        private IssueRepository $issues,
        private StatusRepository $statuses,
        private TransitionRepository $transitions,
        private IssueEventRepository $events,
        private WipGuard $wip,
        private ?ArchiveDeliveredTree $delivery = null,
    ) {
    }

    public function retry(Issue $issue): void
    {
        $pending = $issue->pendingStatusId();
        if ($pending === null) {
            return;
        }
        $target = $this->statuses->find($issue->workspaceId(), $pending);
        if ($target === null) {
            $issue->clearPendingTransition();
            $this->issues->update($issue);

            return;
        }
        try {
            $this->wip->assertCanEnter($issue, $target);
        } catch (WipLimitException) {
            return;
        }
        $this->move($issue, $target, 'runner');
    }

    public function targetFor(Issue $issue, ?AgentOutcome $outcome = null): ?Status
    {
        return $this->nextTarget($issue, $outcome);
    }

    /** Moves the issue through its agent transition once a published run ends. */
    public function afterRun(Agent $agent, Issue $issue, ?AgentOutcome $outcome = null): void
    {
        $target = $this->nextTarget($issue, $outcome);
        if ($target === null) {
            return;
        }

        $this->move($issue, $target, $agent->name());
    }

    /** The subtasks-done trigger: moves a waiting parent since a child reached its final status. */
    public function waiting(Issue $issue): void
    {
        if ($this->hasUndoneSubtasks($issue)) {
            return;
        }
        $target = $this->nextTarget($issue, null);
        if ($target === null) {
            return;
        }

        $children = $this->issues->forChildren($issue->workspaceId(), $issue->key());
        if ($children === [] || ! $this->rearmed($issue, $children)) {
            return;
        }

        $this->move($issue, $target, 'runner');
    }

    /**
     * Re-arms only when a child has activity newer than the parent's last change,
     * so a parent cannot keep crawling forward without fresh subtask completions.
     * @param list<Issue> $children
     */
    private function rearmed(Issue $issue, array $children): bool
    {
        foreach ($children as $child) {
            if ($issue->updatedAt() < $child->updatedAt()) {
                return true;
            }
        }

        return false;
    }

    private function nextTarget(Issue $issue, ?AgentOutcome $outcome): ?Status
    {
        $current = $this->statuses->find($issue->workspaceId(), $issue->statusId());
        if ($current === null) {
            throw NotFoundException::status();
        }

        /** @var array<string, array{status: Status, name: string, outcome: string}> $targets */
        $targets = [];
        foreach ($this->transitions->forWorkflow($issue->workspaceId(), $current->workflowId()) as $transition) {
            $from = $transition->fromStatusId();
            if ($from->isAny()) {
                if ($current->type() === StatusType::Final) {
                    continue;
                }
            } elseif ($from->value() !== $issue->statusId()->value()) {
                continue;
            }

            if (!$this->agentCan($transition->actor())) {
                continue;
            }
            $target = $this->statuses->find($issue->workspaceId(), $transition->toStatusId());
            if ($target === null) {
                throw NotFoundException::status();
            }
            $targets[$target->id()->value()] = [
                'status' => $target,
                'name' => mb_strtolower((string) $transition->name()),
                'outcome' => mb_strtolower($transition->outcome()?->value() ?? ''),
            ];
        }

        if ($targets === []) {
            return null;
        }

        $target = $this->choose($targets, $outcome);
        if (! $current->decomposes() && ! $target->decomposes() && $this->hasUndoneSubtasks($issue)) {
            return null;
        }
        if ($target->archivesOnEntry() && $this->delivery !== null && ! $this->delivery->canDeliver($issue)) {
            return null;
        }

        return $target;
    }

    /**
     * @param array<string, array{status: Status, name: string, outcome: string}> $targets
     */
    private function choose(array $targets, ?AgentOutcome $outcome): Status
    {
        if (count($targets) === 1) {
            return $targets[array_key_first($targets)]['status'];
        }
        if ($outcome !== null) {
            $expected = str_replace('_', '-', $outcome->type()->value);
            $exact = array_values(array_filter(
                $targets,
                static fn(array $candidate): bool => $candidate['outcome'] === $expected,
            ));
            if (count($exact) === 1) {
                return $exact[0]['status'];
            }
        }

        $preferred = $this->preferredByOutcome($targets, $outcome);
        if ($preferred !== null) {
            return $preferred;
        }

        $best = null;
        $bestPosition = -1;
        foreach ($targets as $candidate) {
            $position = $candidate['status']->position()->value();
            if ($position > $bestPosition) {
                $best = $candidate['status'];
                $bestPosition = $position;
            }
        }

        return $best ?? throw NotFoundException::status();
    }

    /**
     * @param array<string, array{status: Status, name: string, outcome: string}> $targets
     */
    private function preferredByOutcome(array $targets, ?AgentOutcome $outcome): ?Status
    {
        $keywords = match ($outcome?->type()) {
            AgentOutcomeType::ReviewApproved => ['approve', 'merge', 'accept', 'close', 'finish', 'pass'],
            AgentOutcomeType::TestPassed => ['pass', 'close', 'implemented', 'deploy', 'finish'],
            AgentOutcomeType::ChangesRequested => ['fix', 'changes', 'rework', 'reject'],
            AgentOutcomeType::TestFailed => ['revert', 'fail', 'reject', 'fix'],
            default => [],
        };
        if ($keywords === []) {
            return null;
        }

        $matches = array_values(array_filter(
            $targets,
            static function (array $target) use ($keywords): bool {
                foreach ($keywords as $keyword) {
                    if (str_contains($target['name'], $keyword) || str_contains($target['outcome'], $keyword)) {
                        return true;
                    }
                }

                return false;
            },
        ));

        return count($matches) === 1 ? $matches[0]['status'] : null;
    }

    private function agentCan(TransitionActor $actor): bool
    {
        return $actor === TransitionActor::Agent || $actor === TransitionActor::Both;
    }

    private function hasUndoneSubtasks(Issue $issue): bool
    {
        $children = $this->issues->forChildren($issue->workspaceId(), $issue->key());
        foreach ($children as $child) {
            if ($child->statusId()->value() === $issue->statusId()->value()) {
                return true;
            }

            $status = $this->statuses->find($issue->workspaceId(), $child->statusId());
            if ($status === null || $status->type() !== StatusType::Final) {
                return true;
            }
        }

        return false;
    }

    private function move(Issue $issue, Status $target, string $actor): void
    {
        try {
            $this->wip->assertCanEnter($issue, $target);
        } catch (WipLimitException) {
            $issue->pendTransition($target->id());
            $this->issues->update($issue);

            return;
        }
        $at = new DateTimeImmutable();
        $previous = $issue->statusId();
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
            $actor,
            null,
            $at,
        ));
        if ($target->archivesOnEntry() && $this->delivery !== null) {
            $this->delivery->archive($issue, $at);
        }
    }
}
