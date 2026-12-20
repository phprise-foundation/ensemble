<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Domain\Contract\Kanban\TransitionRepository;
use App\Domain\Contract\Kanban\WorkflowRepository;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\Slug;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\Transition;
use App\Domain\Kanban\TransitionEndpoint;
use App\Domain\Kanban\TransitionActor;
use App\Domain\Kanban\TransitionId;
use App\Domain\Kanban\WorkflowId;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Exception\LimitReachedException;
use App\Domain\Tenancy\PlanLimits;

final readonly class CreateTransition
{
    public function __construct(
        private WorkflowRepository $workflows,
        private StatusRepository $statuses,
        private TransitionRepository $transitions,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        WorkflowId $workflowId,
        TransitionEndpoint $fromStatusId,
        StatusId $toStatusId,
        TransitionActor $transitionActor,
        ?Slug $outcome,
        ?string $name = null,
        bool $collectsBudget = false,
    ): Transition {
        $this->guard->assertManager($actor, $workspaceId);
        $this->workflows->find($workspaceId, $workflowId) ?? throw NotFoundException::workflow();
        if (count($this->transitions->forWorkflow($workspaceId, $workflowId)) >= PlanLimits::TRANSITIONS_PER_WORKFLOW) {
            throw LimitReachedException::for('transitions per workflow', PlanLimits::TRANSITIONS_PER_WORKFLOW);
        }
        $to = $this->statuses->find($workspaceId, $toStatusId) ?? throw NotFoundException::status();
        if ($to->workflowId()->value() !== $workflowId->value()) {
            throw NotFoundException::status();
        }
        if (! $fromStatusId->isAny()) {
            $from = $this->statuses->find($workspaceId, $fromStatusId->statusId() ?? throw NotFoundException::status())
                ?? throw NotFoundException::status();
            if ($from->workflowId()->value() !== $workflowId->value()) {
                throw NotFoundException::status();
            }
            if ($from->id()->value() === $to->id()->value()) {
                throw new ValidationException('toStatusId', 'A transition must target another status.');
            }
        }
        if ($this->transitions->findExisting($workflowId, $fromStatusId, $toStatusId, $transitionActor, $outcome) !== null) {
            throw ConflictException::transitionExists();
        }

        $transition = new Transition(
            TransitionId::generate(),
            $workspaceId,
            $workflowId,
            $fromStatusId,
            $toStatusId,
            $transitionActor,
            $outcome,
            name: $name,
            collectsBudget: $collectsBudget,
        );
        $this->transitions->add($transition);

        return $transition;
    }
}
