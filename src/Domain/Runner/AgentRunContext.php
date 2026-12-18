<?php

declare(strict_types=1);

namespace App\Domain\Runner;

final readonly class AgentRunContext
{
    public function __construct(
        private string $outcomePath,
        private string $stage,
        private string $role,
        /** @var list<string> */
        private array $allowedOutcomes,
        private string $commentPath,
        private string $descriptionPath,
        private ?int $remainingBudgetMicros = null,
        private string $profilePath = '',
        private string $childrenPath = '',
        /** @var list<string> */
        private array $childTypes = [],
        private string $modelId = '',
    ) {
    }

    public function outcomePath(): string
    {
        return $this->outcomePath;
    }

    public function stage(): string
    {
        return $this->stage;
    }

    public function role(): string
    {
        return $this->role;
    }

    /** @return list<string> */
    public function allowedOutcomes(): array
    {
        return $this->allowedOutcomes;
    }

    public function commentPath(): string
    {
        return $this->commentPath;
    }

    public function descriptionPath(): string
    {
        return $this->descriptionPath;
    }

    public function remainingBudgetMicros(): ?int
    {
        return $this->remainingBudgetMicros;
    }

    public function profilePath(): string
    {
        return $this->profilePath;
    }

    public function childrenPath(): string
    {
        return $this->childrenPath;
    }

    /** @return list<string> */
    public function childTypes(): array
    {
        return $this->childTypes;
    }

    public function modelId(): string
    {
        return $this->modelId;
    }
}
