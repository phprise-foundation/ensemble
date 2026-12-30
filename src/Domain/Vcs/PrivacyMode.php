<?php

declare(strict_types=1);

namespace App\Domain\Vcs;

use App\Domain\Exception\ValidationException;

enum PrivacyMode: string
{
    case Default = 'default';
    case Anonymous = 'anonymous';

    public static function fromString(string $value): self
    {
        return self::tryFrom($value) ?? throw new ValidationException('privacyMode', 'Privacy mode must be default or anonymous.');
    }
}
