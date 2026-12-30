<?php

declare(strict_types=1);

namespace App\Domain\Kanban;

use App\Domain\Exception\ValidationException;

final readonly class CommentCursor
{
    private const MAXIMUM = '9223372036854775807';

    private function __construct(private string $value)
    {
    }

    public static function zero(): self
    {
        return new self('0');
    }

    public static function fromString(string $value): self
    {
        if (!ctype_digit($value)) {
            throw new ValidationException('after', 'Invalid cursor.');
        }

        $normalized = ltrim($value, '0');
        $normalized = $normalized === '' ? '0' : $normalized;
        if (strlen($normalized) > 19 || (strlen($normalized) === 19 && strcmp($normalized, self::MAXIMUM) > 0)) {
            throw new ValidationException('after', 'Invalid cursor.');
        }

        return new self($normalized);
    }

    public function value(): string
    {
        return $this->value;
    }
}
