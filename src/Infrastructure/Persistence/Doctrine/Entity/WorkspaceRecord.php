<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'workspaces')]
final class WorkspaceRecord
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 32)]
    private string $id;

    #[ORM\Column(type: 'string', length: 60)]
    private string $name;

    #[ORM\Column(type: 'string', length: 10)]
    private string $prefix;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'credit_micros', type: 'integer', nullable: true)]
    private ?int $creditMicros;

    #[ORM\Column(name: 'bonus_micros', type: 'integer', options: ['default' => 0])]
    private int $bonusMicros;

    #[ORM\Column(name: 'bonus_consumed_micros', type: 'integer', options: ['default' => 0])]
    private int $bonusConsumedMicros;

    #[ORM\Column(name: 'bonus_expires_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $bonusExpiresAt;

    #[ORM\Column(type: 'string', length: 8, options: ['default' => 'trial'])]
    private string $plan;

    public function __construct(
        string $id,
        string $name,
        string $prefix,
        DateTimeImmutable $createdAt,
        ?int $creditMicros = null,
        int $bonusMicros = 0,
        int $bonusConsumedMicros = 0,
        ?DateTimeImmutable $bonusExpiresAt = null,
        string $plan = 'trial',
    ) {
        $this->id = $id;
        $this->name = $name;
        $this->prefix = $prefix;
        $this->createdAt = $createdAt;
        $this->creditMicros = $creditMicros;
        $this->bonusMicros = $bonusMicros;
        $this->bonusConsumedMicros = $bonusConsumedMicros;
        $this->bonusExpiresAt = $bonusExpiresAt;
        $this->plan = $plan;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function creditMicros(): ?int
    {
        return $this->creditMicros;
    }

    public function changeCredit(?int $creditMicros): void
    {
        $this->creditMicros = $creditMicros;
    }

    public function bonusMicros(): int
    {
        return $this->bonusMicros;
    }

    public function bonusConsumedMicros(): int
    {
        return $this->bonusConsumedMicros;
    }

    public function bonusExpiresAt(): ?DateTimeImmutable
    {
        return $this->bonusExpiresAt;
    }

    public function changeBonus(int $micros, int $consumed, ?DateTimeImmutable $expiresAt): void
    {
        $this->bonusMicros = $micros;
        $this->bonusConsumedMicros = $consumed;
        $this->bonusExpiresAt = $expiresAt;
    }

    public function plan(): string
    {
        return $this->plan;
    }

    public function changePlan(string $plan): void
    {
        $this->plan = $plan;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    public function changePrefix(string $prefix): void
    {
        $this->prefix = $prefix;
    }
}
