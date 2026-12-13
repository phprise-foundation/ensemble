<?php

declare(strict_types=1);

namespace App\Application\Kanban;

use App\Application\Tenancy\WorkspaceGuard;
use App\Domain\Contract\Kanban\StatusRepository;
use App\Domain\Contract\Team\RoleRepository;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Kanban\Position;
use App\Domain\Kanban\Status;
use App\Domain\Kanban\StatusId;
use App\Domain\Kanban\StatusType;
use App\Domain\Team\RoleIds;
use App\Domain\Tenancy\User;
use App\Domain\Tenancy\WorkspaceId;
use DateTimeImmutable;

final readonly class UpdateStatus
{
    public function __construct(
        private StatusRepository $statuses,
        private RoleRepository $roles,
        private WorkspaceGuard $guard,
    ) {
    }

    public function execute(
        User $actor,
        WorkspaceId $workspaceId,
        StatusId $id,
        ?string $name,
        ?StatusType $type,
        ?string $color,
        ?Position $position,
        ?RoleIds $roleIds,
        ?bool $decomposes = null,
        ?bool $archivesOnEntry = null,
        ?int $wipLimit = null,
        bool $wipLimitProvided = false,
    ): Status {
        $this->guard->assertManager($actor, $workspaceId);
        $status = $this->statuses->find($workspaceId, $id) ?? throw NotFoundException::status();
        if ($type !== null) {
            $this->guardType($workspaceId, $status, $type);
            $status->changeType($type);
        }
        if ($name !== null) {
            $status->rename($name);
        }
        if ($color !== null) {
            $status->recolor($color);
        }
        if ($position !== null) {
            $status->placeAt($position);
        }
        if ($roleIds !== null) {
            $this->guardRoles($workspaceId, $roleIds);
            $status->assignRoles($roleIds);
        }
        $this->guardFlags($status, $decomposes, $archivesOnEntry);
        $status->changeFlags($decomposes, $archivesOnEntry);
        if ($wipLimitProvided) {
            $status->changeWipLimit($wipLimit);
        }
        $status->touch(new DateTimeImmutable());
        $this->statuses->update($status);

        return $status;
    }

    private function guardFlags(Status $status, ?bool $decomposes, ?bool $archivesOnEntry): void
    {
        $effectiveDecomposes = $decomposes ?? $status->decomposes();
        $effectiveArchives = $archivesOnEntry ?? $status->archivesOnEntry();
        if ($effectiveDecomposes && $status->type() === StatusType::Final) {
            throw new ValidationException('decomposes', 'A final status cannot decompose into children.');
        }
        if ($effectiveArchives && $status->type() !== StatusType::Final) {
            throw new ValidationException('archivesOnEntry', 'Only a final status can archive on entry.');
        }
    }

    private function guardRoles(WorkspaceId $workspaceId, RoleIds $roleIds): void
    {
        if ($this->roles->findMany($workspaceId, $roleIds)->count() !== $roleIds->count()) {
            throw new ValidationException('roleIds', 'Every role must belong to this workspace.');
        }
    }

    private function guardType(WorkspaceId $workspaceId, Status $status, StatusType $type): void
    {
        if ($status->type() === $type) {
            return;
        }
        if ($type === StatusType::Initial && $this->statuses->countByType($workspaceId, $status->workflowId(), StatusType::Initial) > 0) {
            throw ConflictException::initialStatus();
        }
        if ($status->isInitial() && $this->statuses->countByType($workspaceId, $status->workflowId(), StatusType::Initial) <= 1) {
            throw ConflictException::initialStatus();
        }
    }
}
