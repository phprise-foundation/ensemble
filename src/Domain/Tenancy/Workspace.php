<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Exception\ConflictException;
use App\Domain\Exception\ValidationException;
use DateTimeImmutable;
use Phprise\Common\ValueObject\StringObject;

final class Workspace
{
    private StringObject $name;
    private WorkspacePrefix $prefix;
    private ?int $creditMicros;

    public function __construct(
        private readonly WorkspaceId $id,
        string $name,
        WorkspacePrefix $prefix,
        private readonly ?DateTimeImmutable $createdAt = null,
        ?int $creditMicros = null,
        private int $bonusMicros = 0,
        private int $bonusConsumedMicros = 0,
        private ?DateTimeImmutable $bonusExpiresAt = null,
        private WorkspacePlan $plan = WorkspacePlan::Trial,
    ) {
        $this->name = new StringObject($this->validName($name));
        $this->prefix = $prefix;
        $this->creditMicros = $this->validCredit($creditMicros);
        $this->validBonus($bonusMicros, $bonusConsumedMicros);
    }

    public function id(): WorkspaceId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name->getValue();
    }

    public function prefix(): WorkspacePrefix
    {
        return $this->prefix;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt ?? new DateTimeImmutable();
    }

    public function creditMicros(): ?int
    {
        return $this->creditMicros;
    }

    public function changeCredit(?int $creditMicros): void
    {
        $this->creditMicros = $this->validCredit($creditMicros);
    }

    public function plan(): WorkspacePlan
    {
        return $this->plan;
    }

    public function markPaid(): void
    {
        $this->plan = WorkspacePlan::Paid;
    }

    public function storageLimitBytes(): int
    {
        return $this->plan->storageBytes();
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

    public function grantBonus(int $micros, DateTimeImmutable $expiresAt): void
    {
        if ($micros < 0) {
            throw new ValidationException('bonusMicros', 'The bonus must not be negative.');
        }
        $this->bonusMicros = $micros;
        $this->bonusConsumedMicros = 0;
        $this->bonusExpiresAt = $expiresAt;
    }

    public function consumeBonus(int $chargedMicros, DateTimeImmutable $now): void
    {
        $used = min(max(0, $chargedMicros), $this->bonusRemainingMicros($now));
        $this->bonusConsumedMicros += $used;
    }

    public function addTrialCredit(int $micros, DateTimeImmutable $now): void
    {
        $this->assertPositiveAmount($micros);
        $this->assertTrialActive($now);
        $this->bonusMicros += $micros;
    }

    public function removeTrialCredit(int $micros, DateTimeImmutable $now): void
    {
        $this->assertPositiveAmount($micros);
        $this->assertTrialActive($now);
        if ($micros > $this->bonusRemainingMicros($now)) {
            throw ConflictException::trialCreditExceeded();
        }
        $this->bonusMicros -= $micros;
    }

    public function bonusRemainingMicros(DateTimeImmutable $now): int
    {
        if ($this->bonusExpiresAt === null || $this->bonusExpiresAt <= $now) {
            return 0;
        }

        return max(0, $this->bonusMicros - $this->bonusConsumedMicros);
    }

    public function availableMicros(int $chargedMicros, DateTimeImmutable $now): ?int
    {
        if ($this->creditMicros === null) {
            return null;
        }
        $paidUsed = max(0, $chargedMicros - $this->bonusConsumedMicros);
        $paidRemaining = max(0, $this->creditMicros - $paidUsed);

        return $this->bonusRemainingMicros($now) + $paidRemaining;
    }

    public function rename(string $name): void
    {
        $this->name = new StringObject($this->validName($name));
    }

    public function changePrefix(WorkspacePrefix $prefix): void
    {
        $this->prefix = $prefix;
    }

    private function validCredit(?int $creditMicros): ?int
    {
        if ($creditMicros !== null && $creditMicros < 0) {
            throw new ValidationException('creditMicros', 'Workspace credit must not be negative.');
        }

        return $creditMicros;
    }

    private function validBonus(int $micros, int $consumed): void
    {
        if ($micros < 0 || $consumed < 0 || $consumed > $micros) {
            throw new ValidationException('bonusMicros', 'The bonus counters are invalid.');
        }
    }

    private function validName(string $name): string
    {
        $normalized = trim($name);
        if ($normalized === '' || mb_strlen($normalized) > 60) {
            throw new ValidationException('name', 'Workspace name must have 1 to 60 characters.');
        }

        return $normalized;
    }

    private function assertPositiveAmount(int $micros): void
    {
        if ($micros <= 0) {
            throw new ValidationException('amountMicros', 'The amount must be greater than zero.');
        }
    }

    private function assertTrialActive(DateTimeImmutable $now): void
    {
        if ($this->bonusExpiresAt === null || $this->bonusExpiresAt <= $now) {
            throw ConflictException::trialExpired();
        }
    }
}
