<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Exception\InvitationUnavailableException;
use App\Domain\Exception\ValidationException;
use DateTimeImmutable;

final class Invitation
{
    public function __construct(
        private readonly InvitationId $id,
        private readonly InvitationTokenHash $tokenHash,
        private readonly int $creditMicros,
        private readonly DateTimeImmutable $expiresAt,
        private readonly ?DateTimeImmutable $createdAt = null,
        private ?DateTimeImmutable $consumedAt = null,
        private ?WorkspaceId $workspaceId = null,
        private ?UserId $userId = null,
    ) {
        if ($this->creditMicros < 0) {
            throw new ValidationException('creditMicros', 'The credit must not be negative.');
        }
    }

    public function id(): InvitationId
    {
        return $this->id;
    }

    public function tokenHash(): InvitationTokenHash
    {
        return $this->tokenHash;
    }

    public function creditMicros(): int
    {
        return $this->creditMicros;
    }

    public function expiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt ?? new DateTimeImmutable();
    }

    public function consumedAt(): ?DateTimeImmutable
    {
        return $this->consumedAt;
    }

    public function workspaceId(): ?WorkspaceId
    {
        return $this->workspaceId;
    }

    public function userId(): ?UserId
    {
        return $this->userId;
    }

    public function isUsed(): bool
    {
        return $this->consumedAt !== null;
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }

    public function assertUsable(DateTimeImmutable $now): void
    {
        if ($this->isUsed()) {
            throw InvitationUnavailableException::used();
        }
        if ($this->isExpired($now)) {
            throw InvitationUnavailableException::expired();
        }
    }

    public function consume(UserId $userId, WorkspaceId $workspaceId, DateTimeImmutable $at): void
    {
        if ($this->consumedAt !== null) {
            throw InvitationUnavailableException::used();
        }
        $this->consumedAt = $at;
        $this->userId = $userId;
        $this->workspaceId = $workspaceId;
    }
}
