<?php

declare(strict_types=1);

namespace App\Domain\WorkspaceChat;

use App\Domain\Exception\ValidationException;

final readonly class WorkspaceChatBody
{
    private const MAX_CODE_POINTS = 1023;

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (self::isBlank($value) || mb_strlen($value, 'UTF-8') > self::MAX_CODE_POINTS) {
            throw new ValidationException('body', 'Message body must have 1 to 1023 non-whitespace characters.');
        }

        return new self($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    private static function isBlank(string $value): bool
    {
        return preg_match('/^[\s\p{Z}\x{0085}\x{180E}\x{200B}\x{FEFF}]*$/u', $value) !== 0;
    }
}
