<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Domain\Exception\ValidationException;

final readonly class StrongPassword
{
    private PlainPassword $password;

    public function __construct(string $value)
    {
        $this->password = new PlainPassword($value);
        $this->requireMatch('/[A-Z]/', $value, 'at least one uppercase letter');
        $this->requireMatch('/[a-z]/', $value, 'at least one lowercase letter');
        $this->requireMatch('/[0-9]/', $value, 'at least one number');
        $this->requireMatch('/[^A-Za-z0-9\s]/', $value, 'at least one special character');
    }

    public function plain(): PlainPassword
    {
        return $this->password;
    }

    /** @param non-empty-string $pattern */
    private function requireMatch(string $pattern, string $value, string $requirement): void
    {
        if (preg_match($pattern, $value) !== 1) {
            throw new ValidationException('password', 'Password must contain ' . $requirement . '.');
        }
    }
}
