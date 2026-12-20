<?php

declare(strict_types=1);

namespace App\Domain\Runner;

final readonly class AgentOutcome
{
    /** @param list<string> $findings */
    private function __construct(
        private AgentOutcomeType $type,
        private string $reason,
        private array $findings = [],
    ) {
    }

    public static function none(): self
    {
        return new self(AgentOutcomeType::None, '');
    }

    public static function invalid(string $reason): self
    {
        return new self(AgentOutcomeType::Invalid, $reason);
    }

    /** @param list<string> $findings */
    public static function of(AgentOutcomeType $type, string $reason, array $findings = []): self
    {
        return new self($type, $reason, $findings);
    }

    /** @return list<string> */
    public function findings(): array
    {
        return $this->findings;
    }

    public function type(): AgentOutcomeType
    {
        return $this->type;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function isFailure(): bool
    {
        return in_array($this->type, [
            AgentOutcomeType::TestFailed,
            AgentOutcomeType::ChangesRequested,
            AgentOutcomeType::Blocked,
            AgentOutcomeType::Invalid,
        ], true);
    }
}
