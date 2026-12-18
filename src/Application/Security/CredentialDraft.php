<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Security\CredentialAddress;
use App\Domain\Security\SecretName;
use App\Domain\Security\SecretValue;

final readonly class CredentialDraft
{
    public function __construct(
        private CredentialAddress $address,
        private CredentialInput $input,
    ) {
    }

    public function address(): CredentialAddress
    {
        return $this->address;
    }

    public function name(): SecretName
    {
        return $this->input->name();
    }

    public function value(): SecretValue
    {
        return $this->input->value();
    }
}
