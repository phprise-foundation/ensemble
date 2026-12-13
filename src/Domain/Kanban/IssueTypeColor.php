<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

use App\Domain\Exception\ValidationException;

final readonly class IssueTypeColor
{
    public function __construct(private string $value)
    {
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $value) !== 1) {
            throw new ValidationException(
                'color',
                'Issue type color is not a usable color; use a hexadecimal color such as #57d9a3.',
            );
        }
    }

    public function value(): string
    {
        return strtolower($this->value);
    }
}
