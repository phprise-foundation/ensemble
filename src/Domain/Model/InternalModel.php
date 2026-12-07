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
        private float $budgetFactor = 0.2,
    ) {
        if (trim($model) === '') {
            throw new ValidationException('internal', 'The internal model reference is required.');
        }
        if ($budgetFactor <= 0.0 || $budgetFactor > 1.0) {
            throw new ValidationException('internal', 'The internal budget factor must be between 0 and 1.');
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

    public function budgetFactor(): float
    {
        return $this->budgetFactor;
    }
}
