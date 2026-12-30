<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Security\CredentialReference;
use App\Domain\Security\SecretValue;

final readonly class CredentialChange
{
    public function __construct(
        private CredentialReference $reference,
        private string $value,
    ) {
    }

    public function reference(): CredentialReference
    {
        return $this->reference;
    }

    public function value(): SecretValue
    {
        return new SecretValue($this->value);
    }
}
