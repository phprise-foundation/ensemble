<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\ValidationException;

final readonly class InternalModel
{
    public function __construct(
        private string $model,
        private string $fallback,
        private string $subagent,
        private string $fallbackSubagent,
        private int $runBudgetMicros,
        private float $budgetFactor = 0.2,
        private string $economy = 'balanced',
        private int $contextWindow = 0,
        private int $maxOutputTokens = 0,
    ) {
        if (trim($model) === '') {
            throw new ValidationException('internal', 'The internal model reference is required.');
        }
        if ($runBudgetMicros <= 0) {
            throw new ValidationException('internal', 'The internal run budget must be positive.');
        }
        if ($budgetFactor <= 0.0 || $budgetFactor > 1.0) {
            throw new ValidationException('internal', 'The internal budget factor must be between 0 and 1.');
        }
        if (! in_array($economy, ['off', 'balanced', 'aggressive', 'relaxed', 'generous'], true)) {
            throw new ValidationException('internal', 'The internal economy must be off, balanced, aggressive, relaxed or generous.');
        }
        if ($contextWindow < 0) {
            throw new ValidationException('internal', 'The internal context window must not be negative.');
        }
        if ($maxOutputTokens < 0) {
            throw new ValidationException('internal', 'The internal max output tokens must not be negative.');
        }
    }

    public function model(): string
    {
        return $this->model;
    }

    public function fallback(): string
    {
        return $this->fallback;
    }

    public function subagent(): string
    {
        return $this->subagent;
    }

    public function fallbackSubagent(): string
    {
        return $this->fallbackSubagent;
    }

    public function runBudgetMicros(): int
    {
        return $this->runBudgetMicros;
    }

    public function budgetFactor(): float
    {
        return $this->budgetFactor;
    }

    public function economy(): string
    {
        return $this->economy;
    }

    public function contextWindow(): int
    {
        return $this->contextWindow;
    }

    public function maxOutputTokens(): int
    {
        return $this->maxOutputTokens;
    }
}
