<?php

declare(strict_types=1);

namespace App\Domain\Security;

use InvalidArgumentException;

enum CredentialAction: string
{
    case Create = 'create';
    case Rotate = 'rotate';
    case Delete = 'delete';

    public static function fromString(string $value): self
    {
        return self::tryFrom($value) ?? throw new InvalidArgumentException('Credential action must be create, rotate or delete.');
    }
}
