<?php

declare(strict_types=1);

namespace App\Domain\Security;

final readonly class CredentialReference
{
    public function __construct(
        private CredentialAddress $address,
        private CredentialId $id,
    ) {
    }

    public function address(): CredentialAddress
    {
        return $this->address;
    }

    public function id(): CredentialId
    {
        return $this->id;
    }
}
