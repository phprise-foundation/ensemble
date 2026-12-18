<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Security\SecretName;
use App\Domain\Security\SecretValue;

final readonly class CredentialInput
{
    public function __construct(
        private string $name,
        private string $value,
    ) {
    }

    public function name(): SecretName
    {
        return new SecretName($this->name);
    }

    public function value(): SecretValue
    {
        return new SecretValue($this->value);
    }
}
