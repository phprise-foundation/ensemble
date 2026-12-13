<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Exception\ValidationException;
use DateTimeImmutable;

final class CreditAdjustment
{
    public function __construct(
        private readonly CreditAdjustmentId $id,
        private readonly WorkspaceId $workspaceId,
        private readonly UserId $actorId,
        private readonly CreditAdjustmentKind $kind,
        private readonly int $amountMicros,
        private readonly string $reason,
        private readonly int $bonusMicrosAfter,
        private readonly int $bonusConsumedMicrosAfter,
        private readonly ?DateTimeImmutable $bonusExpiresAtAfter,
        private readonly ?DateTimeImmutable $createdAt = null,
    ) {
        if ($this->amountMicros <= 0) {
            throw new ValidationException('amountMicros', 'The amount must be greater than zero.');
        }
        if (mb_strlen($this->reason) > 200) {
            throw new ValidationException('reason', 'The reason must have at most 200 characters.');
        }
    }

    public function id(): CreditAdjustmentId
    {
        return $this->id;
    }

    public function workspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    public function actorId(): UserId
    {
        return $this->actorId;
    }

    public function kind(): CreditAdjustmentKind
    {
        return $this->kind;
    }

    public function amountMicros(): int
    {
        return $this->amountMicros;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function bonusMicrosAfter(): int
    {
        return $this->bonusMicrosAfter;
    }

    public function bonusConsumedMicrosAfter(): int
    {
        return $this->bonusConsumedMicrosAfter;
    }

    public function bonusExpiresAtAfter(): ?DateTimeImmutable
    {
        return $this->bonusExpiresAtAfter;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt ?? new DateTimeImmutable();
    }
}
