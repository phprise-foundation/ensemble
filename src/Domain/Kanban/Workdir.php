<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

use App\Domain\Exception\ConflictException;
use App\Domain\Exception\ValidationException;
use App\Domain\Tenancy\WorkspaceId;
use App\Domain\Vcs\BaseBranch;
use App\Domain\Vcs\GitRepositoryId;
use App\Domain\Vcs\PrivacyMode;
use DateTimeImmutable;

final class Workdir
{
    private WorkdirKind $kind;
    private WorkdirState $state;
    private ?GitRepositoryId $repositoryId;
    private ?BaseBranch $branch;
    private ?DateTimeImmutable $updatedAt;
    private WorkdirStorage $storage;
    private ?DateTimeImmutable $lastActivityAt;
    private ?string $snapshotKey;
    private ?PrivacyMode $privacyMode;

    public function __construct(
        private readonly WorkdirId $id,
        private readonly WorkspaceId $workspaceId,
        private readonly IssueId $ownerIssueId,
        WorkdirKind $kind = WorkdirKind::Scratch,
        ?GitRepositoryId $repositoryId = null,
        ?string $branch = null,
        ?WorkdirState $state = null,
        private readonly ?DateTimeImmutable $createdAt = null,
        ?DateTimeImmutable $updatedAt = null,
        ?WorkdirStorage $storage = null,
        ?DateTimeImmutable $lastActivityAt = null,
        ?string $snapshotKey = null,
        ?PrivacyMode $privacyMode = PrivacyMode::Default,
    ) {
        if ($kind === WorkdirKind::Scratch && ($repositoryId !== null || $branch !== null)) {
            throw new ValidationException('workdir', 'A scratch workdir cannot carry a repository or a branch.');
        }
        if ($kind === WorkdirKind::Repository && ($repositoryId === null || $branch === null)) {
            throw new ValidationException('workdir', 'A repository workdir requires a repository and a branch.');
        }
        $this->kind = $kind;
        $this->repositoryId = $repositoryId;
        $this->branch = $branch === null ? null : new BaseBranch($branch);
        $this->state = $state ?? ($kind === WorkdirKind::Scratch ? WorkdirState::Scratch : WorkdirState::Pending);
        if ($this->kind === WorkdirKind::Scratch && $this->state !== WorkdirState::Scratch) {
            throw new ValidationException('workdir', 'A scratch workdir is always in the scratch state.');
        }
        if ($this->kind === WorkdirKind::Repository && $this->state === WorkdirState::Scratch) {
            throw new ValidationException('workdir', 'A repository workdir cannot be in the scratch state.');
        }
        $this->updatedAt = $updatedAt;
        $this->storage = $storage ?? WorkdirStorage::Hot;
        $this->lastActivityAt = $lastActivityAt;
        $this->snapshotKey = $snapshotKey;
        $this->privacyMode = $privacyMode;
    }

    public function id(): WorkdirId
    {
        return $this->id;
    }

    public function workspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    public function ownerIssueId(): IssueId
    {
        return $this->ownerIssueId;
    }

    public function kind(): WorkdirKind
    {
        return $this->kind;
    }

    public function state(): WorkdirState
    {
        return $this->state;
    }

    public function repositoryId(): ?GitRepositoryId
    {
        return $this->repositoryId;
    }

    public function branch(): ?BaseBranch
    {
        return $this->branch;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt ?? new DateTimeImmutable();
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt ?? $this->createdAt();
    }

    public function storage(): WorkdirStorage
    {
        return $this->storage;
    }

    public function lastActivityAt(): DateTimeImmutable
    {
        return $this->lastActivityAt ?? $this->updatedAt();
    }

    public function snapshotKey(): ?string
    {
        return $this->snapshotKey;
    }

    public function privacyMode(): ?PrivacyMode
    {
        return $this->privacyMode;
    }

    public function freezePrivacyMode(PrivacyMode $privacyMode, BaseBranch $branch): void
    {
        if ($this->privacyMode !== null) {
            return;
        }

        $this->privacyMode = $privacyMode;
        $this->branch = $branch;
        $this->touch(new DateTimeImmutable());
    }

    public function markActive(DateTimeImmutable $at): void
    {
        $this->touch($at);
    }

    public function archive(DateTimeImmutable $at, ?string $snapshotKey = null): void
    {
        $this->storage = WorkdirStorage::Archived;
        $this->snapshotKey = $snapshotKey;
        $this->updatedAt = $at;
    }

    public function reactivate(DateTimeImmutable $at): void
    {
        $this->storage = WorkdirStorage::Hot;
        $this->snapshotKey = null;
        $this->touch($at);
    }

    public function bind(GitRepositoryId $repositoryId, BaseBranch $branch): void
    {
        if ($this->kind === WorkdirKind::Repository) {
            throw ConflictException::workdirBound();
        }

        $this->kind = WorkdirKind::Repository;
        $this->repositoryId = $repositoryId;
        $this->branch = $branch;
        $this->state = WorkdirState::Pending;
        $this->touch(new DateTimeImmutable());
    }

    public function markBound(): void
    {
        if ($this->kind !== WorkdirKind::Repository) {
            throw new ValidationException('workdir', 'Only a repository workdir can become bound.');
        }

        if ($this->state !== WorkdirState::Pending && $this->state !== WorkdirState::Conflict) {
            throw new ValidationException('workdir', 'Only a pending or conflicting workdir can become bound.');
        }

        $this->state = WorkdirState::Bound;
        $this->touch(new DateTimeImmutable());
    }

    public function markConflict(): void
    {
        if ($this->kind !== WorkdirKind::Repository) {
            throw new ValidationException('workdir', 'Only a repository workdir can enter conflict.');
        }

        if ($this->state !== WorkdirState::Pending) {
            throw new ValidationException('workdir', 'Only a pending workdir can enter conflict.');
        }

        $this->state = WorkdirState::Conflict;
        $this->touch(new DateTimeImmutable());
    }

    public function touch(DateTimeImmutable $at): void
    {
        $this->updatedAt = $at;
        $this->lastActivityAt = $at;
    }
}
