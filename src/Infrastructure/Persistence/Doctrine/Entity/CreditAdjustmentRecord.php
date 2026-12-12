<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'credit_adjustments')]
#[ORM\Index(name: 'idx_credit_adjustments_workspace', columns: ['workspace_id'])]
final class CreditAdjustmentRecord
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 32)]
    private string $id;

    #[ORM\Column(name: 'workspace_id', type: 'string', length: 32)]
    private string $workspaceId;

    #[ORM\Column(name: 'actor_id', type: 'string', length: 32)]
    private string $actorId;

    #[ORM\Column(type: 'string', length: 16)]
    private string $kind;

    #[ORM\Column(name: 'amount_micros', type: 'integer')]
    private int $amountMicros;

    #[ORM\Column(type: 'string', length: 200)]
    private string $reason;

    #[ORM\Column(name: 'bonus_micros_after', type: 'integer')]
    private int $bonusMicrosAfter;

    #[ORM\Column(name: 'bonus_consumed_micros_after', type: 'integer')]
    private int $bonusConsumedMicrosAfter;

    #[ORM\Column(name: 'bonus_expires_at_after', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $bonusExpiresAtAfter;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $id,
        string $workspaceId,
        string $actorId,
        string $kind,
        int $amountMicros,
        string $reason,
        int $bonusMicrosAfter,
        int $bonusConsumedMicrosAfter,
        ?DateTimeImmutable $bonusExpiresAtAfter,
        DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->workspaceId = $workspaceId;
        $this->actorId = $actorId;
        $this->kind = $kind;
        $this->amountMicros = $amountMicros;
        $this->reason = $reason;
        $this->bonusMicrosAfter = $bonusMicrosAfter;
        $this->bonusConsumedMicrosAfter = $bonusConsumedMicrosAfter;
        $this->bonusExpiresAtAfter = $bonusExpiresAtAfter;
        $this->createdAt = $createdAt;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function workspaceId(): string
    {
        return $this->workspaceId;
    }

    public function actorId(): string
    {
        return $this->actorId;
    }

    public function kind(): string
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
        return $this->createdAt;
    }
}
