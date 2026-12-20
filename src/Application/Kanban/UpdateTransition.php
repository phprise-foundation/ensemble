<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Domain\Contract\Kanban\TransitionRepository;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\Slug;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\Transition;
use App\Domain\Kanban\TransitionActor;
use App\Domain\Kanban\TransitionEndpoint;
use App\Domain\Kanban\TransitionId;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;

final readonly class UpdateTransition
{
    public function __construct(
        private TransitionRepository $transitions,
        private StatusRepository $statuses,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        TransitionId $id,
        ?TransitionEndpoint $fromStatusId,
        ?StatusId $toStatusId,
        ?TransitionActor $transitionActor,
        bool $outcomeProvided,
        ?Slug $outcome,
        bool $nameProvided,
        ?string $name,
        bool $collectsBudgetProvided = false,
        ?bool $collectsBudget = null,
    ): Transition {
        $this->guard->assertManager($actor, $workspaceId);
        $transition = $this->transitions->find($workspaceId, $id) ?? throw NotFoundException::transition();
        $nextFrom = $fromStatusId ?? $transition->fromStatusId();
        $nextTo = $toStatusId ?? $transition->toStatusId();
        $nextActor = $transitionActor ?? $transition->actor();
        $nextOutcome = $outcomeProvided ? $outcome : $transition->outcome();

        $this->guardEndpoint($workspaceId, $transition, $nextFrom, $nextTo);
        $this->guardExisting($transition, $nextFrom, $nextTo, $nextActor, $nextOutcome);

        $transition->changeFrom($nextFrom);
        $transition->changeTo($nextTo);
        $transition->changeActor($nextActor);
        $transition->changeOutcome($nextOutcome);
        if ($nameProvided) {
            $transition->rename($name);
        }
        if ($collectsBudgetProvided) {
            $transition->changeCollectsBudget($collectsBudget ?? false);
        }
        $transition->touch(new DateTimeImmutable());
        $this->transitions->update($transition);

        return $transition;
    }

    private function guardEndpoint(
        WorkspaceId $workspaceId,
        Transition $transition,
        TransitionEndpoint $from,
        StatusId $to,
    ): void {
        $target = $this->statuses->find($workspaceId, $to) ?? throw NotFoundException::status();
        if ($target->workflowId()->value() !== $transition->workflowId()->value()) {
            throw new ValidationException('toStatusId', 'The target status must belong to the transition workflow.');
        }
        if ($from->isAny()) {
            return;
        }
        $source = $this->statuses->find(
            $workspaceId,
            $from->statusId() ?? throw new ValidationException('fromStatusId', 'Invalid source status.'),
        ) ?? throw NotFoundException::status();
        if ($source->workflowId()->value() !== $transition->workflowId()->value()) {
            throw new ValidationException('fromStatusId', 'The source status must belong to the transition workflow.');
        }
        if ($source->id()->value() === $to->value()) {
            throw new ValidationException('toStatusId', 'A transition must target another status.');
        }
    }

    private function guardExisting(
        Transition $transition,
        TransitionEndpoint $from,
        StatusId $to,
        TransitionActor $actor,
        ?Slug $outcome,
    ): void {
        $existing = $this->transitions->findExisting($transition->workflowId(), $from, $to, $actor, $outcome);
        if ($existing !== null && $existing->id()->value() !== $transition->id()->value()) {
            throw ConflictException::transitionExists();
        }
    }
}
