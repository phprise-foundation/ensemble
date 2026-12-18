<?php

declare(strict_types=1);

namespace App\Domain\Security;

use InvalidArgumentException;

enum CredentialScopeType: string
{
    case Workspace = 'workspace';
    case Source = 'source';
    case Issue = 'issue';

    public static function fromString(string $value): self
    {
        return self::tryFrom($value) ?? throw new InvalidArgumentException('Credential scope type must be workspace, source or issue.');
    }

    public function equals(self $other): bool
    {
        return $this === $other;
    }
}
