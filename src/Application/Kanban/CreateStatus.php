<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Domain\Contract\Kanban\WorkflowRepository;
use App\Domain\Contract\Team\RoleRepository;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\CanceledStatus;
use App\Domain\Kanban\Position;
use App\Domain\Kanban\Slug;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\StatusType;
use App\Domain\Kanban\WorkflowId;
use App\Domain\Team\RoleIds;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Exception\LimitReachedException;
use App\Domain\Tenancy\PlanLimits;

final readonly class CreateStatus
{
    public function __construct(
        private WorkflowRepository $workflows,
        private StatusRepository $statuses,
        private RoleRepository $roles,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        WorkflowId $workflowId,
        Slug $key,
        string $name,
        StatusType $type,
        ?string $color,
        Position $position,
        RoleIds $roleIds,
        bool $decomposes = false,
        bool $archivesOnEntry = false,
        ?int $wipLimit = null,
    ): Status {
        $this->guard->assertManager($actor, $workspaceId);
        $this->workflows->find($workspaceId, $workflowId) ?? throw NotFoundException::workflow();
        if ($this->statuses->countForWorkflow($workspaceId, $workflowId) >= PlanLimits::STATUSES_PER_WORKFLOW) {
            throw LimitReachedException::for('statuses per workflow', PlanLimits::STATUSES_PER_WORKFLOW);
        }
        if ($this->statuses->findByKey($workspaceId, $workflowId, $key) !== null) {
            throw ConflictException::duplicateKey();
        }
        $this->guardInitial($workspaceId, $workflowId, $type);
        $this->guardFlags($type, $decomposes, $archivesOnEntry);
        $this->guardRoles($workspaceId, $roleIds);

        $color = $color ?? $this->defaultColor($key);
        $status = new Status(
            StatusId::generate(),
            $workspaceId,
            $workflowId,
            $key,
            $name,
            $type,
            $color,
            $position,
            roleIds: $roleIds,
            decomposes: $decomposes,
            archivesOnEntry: $archivesOnEntry,
            wipLimit: $wipLimit,
        );
        $this->statuses->add($status);

        return $status;
    }

    private function defaultColor(Slug $key): string
    {
        return $key->value() === CanceledStatus::KEY ? CanceledStatus::COLOR : '#6b7280';
    }

    private function guardFlags(StatusType $type, bool $decomposes, bool $archivesOnEntry): void
    {
        if ($decomposes && $type === StatusType::Final) {
            throw new ValidationException('decomposes', 'A final status cannot decompose into children.');
        }
        if ($archivesOnEntry && $type !== StatusType::Final) {
            throw new ValidationException('archivesOnEntry', 'Only a final status can archive on entry.');
        }
    }

    private function guardRoles(WorkspaceId $workspaceId, RoleIds $roleIds): void
    {
        if ($this->roles->findMany($workspaceId, $roleIds)->count() !== $roleIds->count()) {
            throw new ValidationException('roleIds', 'Every role must belong to this workspace.');
        }
    }

    private function guardInitial(WorkspaceId $workspaceId, WorkflowId $workflowId, StatusType $type): void
    {
        $count = $this->statuses->countForWorkflow($workspaceId, $workflowId);
        if ($count === 0 && $type !== StatusType::Initial) {
            throw new ValidationException('type', 'The first status of a workflow must be initial.');
        }
        if ($type === StatusType::Initial && $this->statuses->countByType($workspaceId, $workflowId, StatusType::Initial) > 0) {
            throw ConflictException::initialStatus();
        }
    }
}
