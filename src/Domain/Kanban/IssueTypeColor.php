<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

use App\Domain\Exception\ValidationException;

final class IssueTypeColor
{
    public const PALETTE = ['#4c9aff', '#00b8d9', '#8777d9', '#ff991f', '#e5484d', '#46a758', '#c95dd8', '#8a7249'];
    private const FALLBACK = '#6b7280';

    public function __construct(private readonly string $value)
    {
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $value) !== 1) {
            throw new ValidationException('color', 'Issue type color must be a hexadecimal color such as #4c9aff.');
        }
    }

    public static function fallback(): self
    {
        return new self(self::FALLBACK);
    }

    public static function at(int $index): self
    {
        return new self(self::PALETTE[abs($index) % count(self::PALETTE)]);
    }

    public function value(): string
    {
        return $this->value;
    }
}
